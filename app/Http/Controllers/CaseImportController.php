<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadCaseImportRequest;
use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseDeadlineService;
use App\Services\CaseImportService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CaseImportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:create,App\Models\CaseModel');
        $this->middleware('submission:create')->only('store');
    }

    public function create(Request $request)
    {
        return view('cases.import.create', [
            'investigators' => $request->user()->isSupervisor()
                ? User::whereRelation('role', 'role_name', Role::INVESTIGATOR)->approved()
                    ->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get()
                : collect(),
        ]);
    }

    public function preview(UploadCaseImportRequest $request, CaseImportService $importer)
    {
        $upload = $request->file('file');
        if ($this->ownsStagedFile($request)) {
            Storage::disk('local')->delete(session('case_import.path'));
        }
        session()->forget('case_import');
        $fallback = $request->filled('investigator_id') ? $request->integer('investigator_id') : null;
        $previewId = (string) Str::uuid();
        $extension = strtolower($upload->getClientOriginalExtension());
        $path = "imports/user-{$request->user()->id}-{$previewId}.{$extension}.enc";
        $rawContents = file_get_contents($upload->getRealPath());

        if ($rawContents === false) {
            return back()->withErrors(['file' => __('The uploaded file could not be read.')])
                ->withInput($request->only('investigator_id'));
        }

        Storage::disk('local')->put($path, Crypt::encryptString($rawContents));

        try {
            $result = $importer->validate($this->parseStagedFile($importer, $path, $extension), $request->user(), $fallback);
        } catch (\RuntimeException $e) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['file' => $e->getMessage()])
                ->withInput($request->only('investigator_id'));
        }

        session([
            'case_import.path' => $path,
            'case_import.id' => $previewId,
            'case_import.extension' => $extension,
            'case_import.original_name' => $upload->getClientOriginalName(),
            'case_import.user_id' => $request->user()->id,
            'case_import.investigator_id' => $fallback,
        ]);

        $investigatorNames = User::whereIn('id', collect($result['ready'])->pluck('investigator_id'))
            ->get()
            ->pluck('full_name', 'id');

        return view('cases.import.preview', [
            'result' => $result,
            'fileName' => $upload->getClientOriginalName(),
            'investigatorNames' => $investigatorNames,
        ]);
    }

    public function store(Request $request, CaseImportService $importer)
    {
        $path = session('case_import.path');

        if ($path) {
            abort_unless($this->ownsStagedFile($request), 403);
        }

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return redirect()->route('cases.import.create')
                ->withErrors(['file' => __('Nothing to import — upload a file first.')]);
        }

        abort_unless($request->input('_import_id') === session('case_import.id'), 409,
            __('This import preview has been replaced. Upload and review the file again.'));

        $fallback = session('case_import.investigator_id');
        abort_if($fallback !== null && ! $request->user()->isSupervisor(), 403);

        try {
            // Re-validate on commit so docket or assignee changes since preview cannot slip through.
            $extension = $this->stagedExtension($path);
            $result = $importer->validate($this->parseStagedFile($importer, $path, $extension), $request->user(), $fallback);
        } catch (\RuntimeException $e) {
            Storage::disk('local')->delete($path);
            session()->forget('case_import');

            return redirect()->route('cases.import.create')->withErrors(['file' => $e->getMessage()]);
        }

        if ($result['ready'] === []) {
            return redirect()->route('cases.import.create')->withErrors([
                'file' => __('No cases are ready to import. Review the file and assignee eligibility before retrying.'),
            ]);
        }

        $created = DB::transaction(function () use ($result, $request) {
            $cases = [];

            foreach ($result['ready'] as $row) {
                $case = new CaseModel([
                    'docket_no' => $row['docket_no'],
                    'case_title' => $row['case_title'],
                    'case_type' => $row['case_type'] ?? null,
                    'incident_details' => $row['incident_details'],
                    'action_taken' => $row['action_taken'] ?? null,
                    'source_info' => $row['source_info'],
                    'investigator_id' => $row['investigator_id'],
                    'complexity_weight' => $row['complexity_weight'],
                    'status' => $row['status'],
                ]);
                $case->complexity_defaulted_on_import = (bool) ($row['complexity_defaulted_on_import'] ?? false);
                $case->save();

                $case->complainants()->createMany($row['complainants']);
                $case->victims()->createMany($row['victims']);
                $case->respondents()->createMany($row['respondents']);

                $defaultMilestones = CaseDeadlineService::defaultMilestonesFor($row['date_of_docket'], null);
                $timeline = $case->timeline()->make([
                    'date_of_docket' => $row['date_of_docket'],
                    'date_submission_rop' => $row['date_submission_rop'],
                    'extension_30_days' => $row['extension_30_days'] ?? $defaultMilestones['extension_30_days'],
                    'submission_120th_day' => $row['submission_120th_day'] ?? $defaultMilestones['submission_120th_day'],
                    'date_fir_submitted' => $row['date_fir_submitted'],
                    'date_submitted_to' => $row['date_submitted_to'],
                    'date_extension_30_days_requested' => $row['date_extension_30_days_requested'],
                    'date_submission_120th_day_rop' => $row['date_submission_120th_day_rop'],
                    'date_submission_60th_day_rorp' => $row['date_submission_60th_day_rorp'],
                    'target_date_fir' => $row['target_date_fir'] ?? $defaultMilestones['target_date_fir'],
                ]);
                if ($row['date_fir_submitted'] !== null) {
                    $timeline->fir_snapshot_complexity = (int) $row['complexity_weight'];
                    $timeline->fir_snapshot_victims_count = count($row['victims']);
                    $timeline->fir_snapshot_respondents_count = count($row['respondents']);
                    $timeline->fir_snapshot_complainants_count = count($row['complainants']);
                }
                $timeline->save();

                AuditLog::record($request->user(), $case, AuditLog::ACTION_CREATE);

                $cases[] = $case;
            }

            AuditLog::record($request->user(), null, AuditLog::ACTION_IMPORTED);

            return $cases;
        });

        DB::afterCommit(function () use ($path) {
            Storage::disk('local')->delete($path);
            session()->forget('case_import');
        });

        $status = trans_choice(':count case imported.|:count cases imported.', count($created), ['count' => count($created)]);

        if ($result['errors'] !== []) {
            $status .= ' '.trans_choice(
                ':count row rejected — see the preview to retry.|:count rows rejected — see the preview to retry.',
                count($result['errors']),
                ['count' => count($result['errors'])]
            );
        }

        return redirect()->route('cases.index')->with('status', $status);
    }

    private function ownsStagedFile(Request $request): bool
    {
        $id = session('case_import.id');

        return is_string($id) && Str::isUuid($id)
            && session('case_import.user_id') === $request->user()->id
            && in_array(session('case_import.path'), array_map(
                fn ($extension) => "imports/user-{$request->user()->id}-{$id}.{$extension}.enc",
                ['csv', 'txt', 'xlsx']
            ), true);
    }

    /** @return list<array<string, mixed>> */
    private function parseStagedFile(CaseImportService $importer, string $path, string $extension): array
    {
        $ciphertext = Storage::disk('local')->get($path);

        if (! is_string($ciphertext) || $ciphertext === '') {
            throw new \RuntimeException(__('The staged import file could not be read. Upload the file again.'));
        }

        try {
            $plaintext = Crypt::decryptString($ciphertext);
        } catch (DecryptException $e) {
            throw new \RuntimeException(__('The staged import file could not be decrypted. Upload the file again.'), previous: $e);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'ct-import-');

        if ($tempPath === false) {
            throw new \RuntimeException(__('Temporary import storage is unavailable.'));
        }

        try {
            @chmod($tempPath, 0600);
            if (file_put_contents($tempPath, $plaintext) === false) {
                throw new \RuntimeException(__('The staged import file could not be prepared for parsing.'));
            }

            return $importer->parse($tempPath, $extension);
        } finally {
            @unlink($tempPath);
        }
    }

    private function stagedExtension(string $path): string
    {
        $withoutEnc = str_ends_with($path, '.enc') ? substr($path, 0, -4) : $path;

        return strtolower(pathinfo($withoutEnc, PATHINFO_EXTENSION));
    }
}
