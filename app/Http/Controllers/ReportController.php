<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseDeadlineService;
use App\Services\ChrMonitoringExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends Controller
{
    public function index(ReportFilterRequest $request, CaseDeadlineService $deadlines, ChrMonitoringExportService $worksheet)
    {
        $filters = $request->filters();

        $cases = $this->casesQuery($request)
            ->with(['timeline', 'investigator', 'victims', 'respondents', 'complainants'])
            ->latest('docket_no')
            ->paginate(15)
            ->withQueryString();

        return view('reports.index', [
            'rows' => $cases->through(fn (CaseModel $case) => [
                'case' => $case,
                'fields' => $this->row($case, $deadlines),
                'worksheetRows' => $worksheet->rows($case),
            ]),
            'filters' => $filters,

            'caseCount' => $cases->total(),
            'weightTotal' => $this->casesQuery($request)->sum('complexity_weight'),
            'byStatus' => $this->casesQuery($request)
                ->toBase()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->orderBy('status')
                ->pluck('total', 'status'),

            'excludedCount' => $this->excludedByDateFilter($request),

            // Includes deactivated investigators so supervisors can still filter their historical cases.
            'investigators' => $request->user()->isSupervisor()
                ? User::query()
                    ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
                    ->approved()
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->get()
                : collect(),
        ]);
    }

    public function show(CaseModel $case, CaseDeadlineService $deadlines)
    {
        $this->authorize('view', $case);

        $case->load(['timeline', 'investigator', 'victims', 'respondents', 'complainants']);

        return view('reports.show', [
            'case' => $case,
            'columns' => array_map(fn (array $column) => $column['label'], $this->columns()),
            'fields' => $this->row($case, $deadlines),
            'milestones' => $deadlines->statusesFor($case->timeline),
        ]);
    }

    private function excludedByDateFilter(ReportFilterRequest $request): int
    {
        if (! $request->hasDateFilter()) {
            return 0;
        }

        return CaseModel::query()
            ->visibleTo($request->user())
            ->filteredBy(Arr::except($request->filters(), ['from', 'to']))
            ->doesntHave('timeline')
            ->count();
    }

    public function export(ReportFilterRequest $request, CaseDeadlineService $deadlines)
    {
        $cases = $this->casesQuery($request)
            ->with(['timeline', 'investigator'])
            ->latest('docket_no')
            ->get();

        // Record before streamDownload so the audit entry commits before output starts; no transaction needed for a single insert.
        AuditLog::record($request->user(), null, AuditLog::ACTION_EXPORTED);

        return response()->streamDownload(function () use ($cases, $deadlines) {
            $handle = fopen('php://output', 'w');

            // Standard RFC 4180 CSV dialect; PHP's default backslash escape is deprecated in 8.4.
            fputcsv($handle, array_column($this->columns(), 'label'), escape: '');

            foreach ($cases as $case) {
                fputcsv(
                    $handle,
                    array_map($this->neutralize(...), array_values($this->row($case, $deadlines))),
                    escape: ''
                );
            }

            fclose($handle);
        }, 'casetrack-cases-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /** @return Builder<CaseModel> */
    private function casesQuery(ReportFilterRequest $request): Builder
    {
        return CaseModel::query()
            ->visibleTo($request->user())
            ->filteredBy($request->filters());
    }

    public function exportExcel(ReportFilterRequest $request, ChrMonitoringExportService $worksheet)
    {
        $cases = $this->casesQuery($request)
            ->with(['timeline', 'investigator', 'victims', 'respondents', 'complainants'])
            ->orderBy('investigator_id')->orderBy('docket_no')->get();
        $book = $worksheet->workbook($cases);
        AuditLog::record($request->user(), null, AuditLog::ACTION_EXPORTED);

        return response()->streamDownload(function () use ($book) {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'chr-monitoring-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string, array{label: string, value: callable(CaseModel, array<int, array<string, mixed>>): (string|int|null)}>
     */
    private function columns(): array
    {
        return [
            'docket_no' => [
                'label' => __('Docket No.'),
                'value' => fn (CaseModel $case) => $case->docket_no,
            ],
            'case_title' => [
                'label' => __('Title'),
                'value' => fn (CaseModel $case) => $case->case_title,
            ],
            'case_type' => [
                'label' => __('Case Type'),
                'value' => fn (CaseModel $case) => $case->case_type,
            ],
            'status' => [
                'label' => __('Status'),
                'value' => fn (CaseModel $case) => $case->status,
            ],
            'action_taken' => [
                'label' => __('Specific Action Taken'),
                'value' => fn (CaseModel $case) => $case->action_taken,
            ],
            'investigator' => [
                'label' => __('Investigator'),
                'value' => fn (CaseModel $case) => $case->investigator?->full_name,
            ],
            'office_region' => [
                'label' => __('Office Region'),
                'value' => fn (CaseModel $case) => $case->investigator?->office_region,
            ],
            'complexity_weight' => [
                'label' => __('Complexity Weight'),
                'value' => fn (CaseModel $case) => $case->complexity_weight,
            ],
            'date_of_docket' => [
                'label' => __('Date of Docket'),
                'value' => fn (CaseModel $case) => $this->asDate($case->timeline?->date_of_docket),
            ],
            'thirty_day_deadline' => [
                'label' => __('30-day Deadline'),
                'value' => fn (CaseModel $case, array $milestones) => $this->asDate(
                    $milestones[CaseDeadlineService::EXTENSION_DAYS]['deadline'] ?? null
                ),
            ],
            'rop_submitted' => [
                'label' => __('ROP Submitted'),
                'value' => fn (CaseModel $case) => $this->asDate($case->timeline?->date_submission_rop),
            ],
            'hundred_twentieth_day_deadline' => [
                'label' => __('120-day Deadline'),
                'value' => fn (CaseModel $case, array $milestones) => $this->asDate(
                    $milestones[CaseDeadlineService::HUNDRED_TWENTIETH_DAY]['deadline'] ?? null
                ),
            ],
            'fir_submitted' => [
                'label' => __('FIR Submitted'),
                'value' => fn (CaseModel $case) => $this->asDate($case->timeline?->date_fir_submitted),
            ],
        ];
    }

    /**
     * @return array<string, string|int|null>
     */
    private function row(CaseModel $case, CaseDeadlineService $deadlines): array
    {
        $case->timeline?->setRelation('case', $case);
        $milestones = $deadlines->statusesFor($case->timeline);

        return array_map(
            fn (array $column) => ($column['value'])($case, $milestones),
            $this->columns()
        );
    }

    private function asDate(mixed $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    // Prefix leading spreadsheet formula characters (including tab/CR/LF and whitespace-prefixed triggers).
    private function neutralize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^(?:[\t\r\n]|[\s\x00-\x1F]*[=+\-@])/', $value) === 1
            ? "'".$value
            : $value;
    }
}
