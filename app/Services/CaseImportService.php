<?php

namespace App\Services;

use App\Http\Requests\StoreCaseRequest;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class CaseImportService
{
    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 50;

    /** @var array<string, string> */
    private const CASE_COLUMNS = [
        'Docket No.' => 'docket_no',
        'Title' => 'case_title',
        'Case Type' => 'case_type',
        'Status' => 'status',
        'Specific Action Taken' => 'action_taken',
        'Investigator' => 'investigator',
        'Complexity Weight' => 'complexity_weight',
        'Date of Docket' => 'date_of_docket',
        '30-day Deadline' => 'extension_30_days',
        'ROP Submitted' => 'date_submission_rop',
        '120-day Deadline' => 'submission_120th_day',
        'FIR Submitted' => 'date_fir_submitted',
    ];

    /** @var array<string, string> */
    private const IMPORT_ONLY_COLUMNS = [
        'Incident Details' => 'incident_details',
        'Action Taken' => 'action_taken',
        'Source of Information' => 'source_info',
        'Date Submitted To' => 'date_submitted_to',
        'Victim Name' => 'victim_name',
        'Victim Age' => 'victim_age',
        'Victim Status' => 'victim_status',
        'Victim Sector' => 'victim_sector',
        'Respondent Name' => 'respondent_name',
        'Respondent Age' => 'respondent_age',
        'Respondent Status' => 'respondent_status',
        'Respondent Sector' => 'respondent_sector',
        'Complainant Name' => 'complainant_name',
        '30-day Extension Requested' => 'date_extension_30_days_requested',
        '120th-day ROP Submitted' => 'date_submission_120th_day_rop',
        '60th-day RORP Submitted' => 'date_submission_60th_day_rorp',
        'Target Date of FIR' => 'target_date_fir',
    ];

    private const REQUIRED_KEYS = ['docket_no', 'case_title', 'date_of_docket'];

    /** @return list<string> */
    public static function caseColumnLabels(): array
    {
        return array_keys(self::CASE_COLUMNS);
    }

    /** @var list<string> */
    private const CASE_LEVEL_KEYS = [
        'docket_no', 'case_title', 'case_type', 'status', 'investigator', 'complexity_weight',
        'date_of_docket', 'extension_30_days', 'date_submission_rop',
        'submission_120th_day', 'date_fir_submitted', 'incident_details', 'action_taken',
        'source_info', 'date_submitted_to',
        'date_extension_30_days_requested', 'date_submission_120th_day_rop',
        'date_submission_60th_day_rorp', 'target_date_fir',
    ];

    /** @var list<string> */
    private const DATE_KEYS = [
        'date_of_docket', 'date_submission_rop', 'extension_30_days',
        'submission_120th_day', 'date_fir_submitted',
        'date_extension_30_days_requested', 'date_submission_120th_day_rop',
        'date_submission_60th_day_rorp', 'target_date_fir',
    ];

    private const DEFAULT_COMPLEXITY_WEIGHT = 3;

    /** @var array<string, string> */
    private const ATTRIBUTES = [
        'docket_no' => 'Docket No.',
        'case_title' => 'Title',
        'case_type' => 'Case Type',
        'incident_details' => 'Incident Details',
        'action_taken' => 'Specific Action Taken',
        'source_info' => 'Source of Information',
        'complexity_weight' => 'Complexity Weight',
        'date_of_docket' => 'Date of Docket',
        'investigator_id' => 'Investigator',
        'status' => 'Status',
        'date_submission_rop' => 'ROP Submitted',
        'extension_30_days' => '30-day Deadline',
        'submission_120th_day' => '120-day Deadline',
        'date_fir_submitted' => 'FIR Submitted',
        'date_submitted_to' => 'Date Submitted To',
        'complainants.*.name' => 'Complainant Name',
        'victims.*.name' => 'Victim Name',
        'victims.*.age' => 'Victim Age',
        'victims.*.status' => 'Victim Status',
        'victims.*.sector' => 'Victim Sector',
        'respondents.*.name' => 'Respondent Name',
        'respondents.*.age' => 'Respondent Age',
        'respondents.*.status' => 'Respondent Status',
        'respondents.*.sector' => 'Respondent Sector',
    ];

    /** @return list<array<string, mixed>> */
    public function parse(string $path, ?string $extension = null): array
    {
        $format = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $reader = $this->createExplicitReader($path, $format);
        $exceeded = false;
        $filter = $this->boundedReadFilter($exceeded);

        try {
            // XLSX's data-only mode discards the merges that define CHR's headers.
            $reader->setReadDataOnly(false);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter($filter);
            $book = $reader->load($path);
            $sheet = $book->getActiveSheet();

            if ($exceeded) {
                $book->disconnectWorksheets();

                throw new \RuntimeException(__(
                    'The file exceeds the maximum supported size of :rows rows and :columns columns.',
                    ['rows' => self::MAX_ROWS, 'columns' => self::MAX_COLUMNS]
                ));
            }

            $maxRow = min($sheet->getHighestDataRow(), self::MAX_ROWS);
            $maxColIndex = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), self::MAX_COLUMNS);
            $maxCol = Coordinate::stringFromColumnIndex(max($maxColIndex, 1));
            $merges = array_map(fn ($range) => Coordinate::rangeBoundaries($range), array_values($sheet->getMergeCells()));

            // Bound merged-cell ranges before expansion so a crafted merge like A1:XFD1048576 cannot exhaust memory.
            foreach ($merges as [[$left, $top], [$right, $bottom]]) {
                if ($right > self::MAX_COLUMNS || $bottom > self::MAX_ROWS) {
                    $book->disconnectWorksheets();

                    throw new \RuntimeException(__(
                        'The file exceeds the maximum supported size of :rows rows and :columns columns.',
                        ['rows' => self::MAX_ROWS, 'columns' => self::MAX_COLUMNS]
                    ));
                }
            }

            $grid = $sheet->rangeToArray("A1:{$maxCol}{$maxRow}", null, true, false, false);
            $book->disconnectWorksheets();
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new \RuntimeException(__('The file could not be read. Confirm it is a valid CSV or XLSX export.'), previous: $e);
        }

        if ($grid === []) {
            throw new \RuntimeException(__('The file has no rows.'));
        }

        $labelMap = self::CASE_COLUMNS + self::IMPORT_ONLY_COLUMNS;
        $keyByNormalizedLabel = [];
        foreach ($labelMap as $label => $key) {
            $keyByNormalizedLabel[$this->normalizeLabel($label)] = $key;
        }

        $headerIndex = 0;
        $headerEnd = 0;
        $investigator = null;
        $chr = false;
        foreach (array_slice($grid, 0, 50, true) as $i => $cells) {
            $labels = array_map(fn ($cell) => $this->normalizeLabel((string) $cell), $cells);
            if (in_array('docket no.', $labels, true) && in_array('case title', $labels, true)
                && in_array('victim/s', $labels, true) && in_array('respondent/s', $labels, true)) {
                $headerIndex = $i;
                $headerEnd = $i;
                $chr = true;
                break;
            }
        }

        if ($chr) {
            // Only explicit header merges are expanded; data blanks are not filled down.
            foreach ($merges as [[$left, $top], [$right, $bottom]]) {
                if ($top < $headerIndex + 1 || $top > $headerIndex + 4) {
                    continue;
                }
                $headerEnd = max($headerEnd, $bottom - 1);
                $value = $grid[$top - 1][$left - 1] ?? null;
                for ($r = $top - 1; $r < $bottom; $r++) {
                    for ($c = $left - 1; $c < $right; $c++) {
                        $grid[$r][$c] = $value;
                    }
                }
            }
            $aliases = [
                'case title' => 'case_title', 'complainant' => 'complainant_name',
                'date/place of incident' => 'incident_details',
                'date of submission of initial report (rop)' => 'date_submission_rop',
                'request for 30-days extension (initial report) (rop)' => 'date_extension_30_days_requested',
                'date of submission 60th day (rorp) (torture cases)' => 'date_submission_60th_day_rorp',
                'date of submission 120th day (rop)' => 'date_submission_120th_day_rop',
                'target date of fir' => 'target_date_fir', 'date of fir submitted' => 'date_fir_submitted',
            ];
            $keyByNormalizedLabel += $aliases;
            foreach (array_slice($grid, 0, $headerIndex) as $cells) {
                foreach ($cells as $c => $value) {
                    if (preg_match('/^NAME OF INVESTIGATOR\s*:\s*(.*)$/i', trim((string) $value), $match)) {
                        $investigator = trim($match[1], " _\t\n\r");
                        if ($investigator === '') {
                            $investigator = trim((string) ($cells[$c + 1] ?? ''), " _\t\n\r");
                        }
                    }
                }
            }
        }

        $header = $grid[$headerIndex];
        $keyByColumn = array_map(
            fn ($label) => $keyByNormalizedLabel[$this->normalizeLabel((string) $label)] ?? null,
            $header
        );

        if ($chr) {
            foreach ($header as $c => $label) {
                $group = $this->normalizeLabel((string) $label);
                for ($r = $headerIndex; $r <= $headerEnd; $r++) {
                    $label = $this->normalizeLabel((string) ($grid[$r][$c] ?? ''));
                    if (in_array($group, ['victim/s', 'respondent/s'], true) && in_array($label, ['name', 'age', 'status', 'sector'], true)) {
                        $keyByColumn[$c] = ($group === 'victim/s' ? 'victim_' : 'respondent_').$label;
                    } elseif (isset($keyByNormalizedLabel[$label])) {
                        $keyByColumn[$c] = $keyByNormalizedLabel[$label];
                    }
                }
            }
        }

        $missing = array_diff(self::REQUIRED_KEYS, array_filter($keyByColumn));
        if ($missing !== []) {
            $keyToLabel = array_flip($labelMap);
            throw new \RuntimeException(__('The file is missing required column(s): :labels', [
                'labels' => implode(', ', array_intersect_key($keyToLabel, array_flip($missing))),
            ]));
        }

        $rows = [];
        foreach (array_slice($grid, $headerEnd + 1, null, true) as $i => $cells) {
            $row = ['_line' => $i + 1];
            foreach ($keyByColumn as $column => $key) {
                if ($key !== null) {
                    $row[$key] = $this->cleanCell($cells[$column] ?? null, $key);
                }
            }

            if ($this->isBlankRow($row)) {
                continue;
            }

            if ($chr && blank($row['docket_no'] ?? null)) {
                $column = array_search('docket_no', $keyByColumn, true) + 1;
                foreach ($merges as [[$left, $top], [$right, $bottom]]) {
                    if ($left === $column && $right === $column && $top > $headerEnd + 1 && $i + 1 > $top && $i + 1 <= $bottom) {
                        $row['docket_no'] = $this->cleanCell($grid[$top - 1][$column - 1] ?? null, 'docket_no');
                    }
                }
            }
            if ($chr && filled($investigator)) {
                $row['investigator'] = $investigator;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{ready: list<array<string, mixed>>, errors: list<array{docket_no: ?string, lines: list<int>, messages: list<string>}>, defaulted_weight: int}
     */
    public function validate(array $rows, User $actor, ?int $fallbackInvestigatorId = null): array
    {
        abort_unless($actor->can('create', CaseModel::class), 403);

        $groups = [];
        $errors = [];

        foreach ($rows as $row) {
            $docket = trim((string) ($row['docket_no'] ?? ''));

            if ($docket === '') {
                $errors[] = ['docket_no' => null, 'lines' => [$row['_line']], 'messages' => [__('Docket No. is required.')]];

                continue;
            }

            $groups[$docket][] = $row;
        }

        $usersByUsername = User::pluck('id', 'username');
        $usersByFullName = User::all(['id', 'first_name', 'last_name'])
            ->groupBy(fn ($u) => Str::lower(trim("{$u->first_name} {$u->last_name}")));

        $ready = [];
        $defaultedWeight = 0;

        foreach ($groups as $docket => $groupRows) {
            $docket = (string) $docket;
            $lines = array_column($groupRows, '_line');
            [$fields, $conflicts] = $this->collapseCaseFields($groupRows);

            if ($conflicts !== []) {
                $errors[] = ['docket_no' => $docket, 'lines' => $lines, 'messages' => $conflicts];

                continue;
            }

            if ($actor->isSupervisor() && blank($fields['investigator'] ?? null) && $fallbackInvestigatorId !== null) {
                $investigatorId = $fallbackInvestigatorId;
                $investigatorError = null;
            } elseif ($actor->isInvestigator() && blank($fields['investigator'] ?? null)) {
                $investigatorId = $actor->id;
                $investigatorError = null;
            } else {
                [$investigatorId, $investigatorError] = $this->resolveInvestigator(
                    $fields['investigator'] ?? null, $usersByUsername, $usersByFullName
                );
            }

            if ($actor->isInvestigator() && $investigatorId !== null && $investigatorId !== $actor->id) {
                $investigatorError = __('You can only import cases assigned to you. Use your username or leave Investigator blank.');
            }

            $complexityWeight = $fields['complexity_weight'] ?? null;
            $defaulted = ! is_numeric($complexityWeight) || (int) $complexityWeight < 1 || (int) $complexityWeight > 5;
            $complexityWeight = $defaulted ? self::DEFAULT_COMPLEXITY_WEIGHT : (int) $complexityWeight;

            [$victims, $respondents, $complainants] = $this->collapsePeople($groupRows);

            $data = [
                'docket_no' => $docket,
                'case_title' => $fields['case_title'] ?? null,
                'case_type' => $fields['case_type'] ?? null,
                'incident_details' => $fields['incident_details'] ?? null,
                'action_taken' => $fields['action_taken'] ?? null,
                'source_info' => $fields['source_info'] ?? null,
                'complexity_weight' => $complexityWeight,
                'complexity_defaulted_on_import' => $defaulted,
                'date_of_docket' => $fields['date_of_docket'] ?? null,
                'investigator_id' => $investigatorId,
                'status' => $fields['status'] ?? CaseModel::STATUS_DOCKETED,
                'date_submission_rop' => $fields['date_submission_rop'] ?? null,
                'extension_30_days' => $fields['extension_30_days'] ?? null,
                'submission_120th_day' => $fields['submission_120th_day'] ?? null,
                'date_fir_submitted' => $fields['date_fir_submitted'] ?? null,
                'date_submitted_to' => $fields['date_submitted_to'] ?? null,
                'date_extension_30_days_requested' => $fields['date_extension_30_days_requested'] ?? null,
                'date_submission_120th_day_rop' => $fields['date_submission_120th_day_rop'] ?? null,
                'date_submission_60th_day_rorp' => $fields['date_submission_60th_day_rorp'] ?? null,
                'target_date_fir' => $fields['target_date_fir'] ?? null,
                'complainants' => $complainants,
                'victims' => $victims,
                'respondents' => $respondents,
            ];

            $rules = StoreCaseRequest::intakeRules();
            unset($rules['investigator_id']);
            // Legacy import files omit torture classification; is_torture_case stays nullable.
            unset($rules['is_torture_case']);
            if ($investigatorId !== null) {
                $rules['investigator_id'] = ['integer', Role::assignableInvestigatorRule()];
            }
            $rules['status'] = CaseModel::statusRulesFor(new CaseModel);
            foreach (array_diff(self::DATE_KEYS, ['date_of_docket']) as $dateKey) {
                $rules[$dateKey] = array_merge(['nullable', 'date'], CaseTimeline::chronologyRules()[$dateKey]);
            }
            $rules['date_submitted_to'] = ['nullable', 'string', 'max:255'];

            $messages = ValidatorFacade::make($data, $rules, [], self::ATTRIBUTES + array_flip(self::IMPORT_ONLY_COLUMNS))->errors()->all();

            if ($investigatorError !== null) {
                array_unshift($messages, $investigatorError);
            }

            if ($messages !== []) {
                $errors[] = ['docket_no' => $docket, 'lines' => $lines, 'messages' => $messages];

                continue;
            }

            if ($defaulted) {
                $defaultedWeight++;
            }

            $ready[] = $data;
        }

        return ['ready' => $ready, 'errors' => $errors, 'defaulted_weight' => $defaultedWeight];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function collapseCaseFields(array $rows): array
    {
        $fields = [];
        $sourceLine = [];
        $conflicts = [];

        foreach ($rows as $row) {
            foreach (self::CASE_LEVEL_KEYS as $key) {
                $value = $row[$key] ?? null;
                $value = is_string($value) ? trim($value) : $value;

                if ($value === null || $value === '') {
                    continue;
                }

                if (! array_key_exists($key, $fields)) {
                    $fields[$key] = $value;
                    $sourceLine[$key] = $row['_line'];
                } elseif ((string) $fields[$key] !== (string) $value) {
                    $conflicts[] = __('Line :line disagrees with line :first on ":field" ("":value"" vs "":existing"").', [
                        'line' => $row['_line'],
                        'first' => $sourceLine[$key],
                        'field' => self::ATTRIBUTES[$key] ?? $key,
                        'value' => $value,
                        'existing' => $fields[$key],
                    ]);
                }
            }
        }

        return [$fields, $conflicts];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function collapsePeople(array $rows): array
    {
        $victims = [];
        $respondents = [];
        $complainants = [];

        foreach ($rows as $row) {
            if (($row['victim_name'] ?? '') !== '') {
                $victims[] = [
                    'name' => $row['victim_name'],
                    'age' => $row['victim_age'] ?? null,
                    'status' => $row['victim_status'] ?? null,
                    'sector' => $row['victim_sector'] ?? null,
                ];
            }

            if (($row['respondent_name'] ?? '') !== '') {
                $respondents[] = [
                    'name' => $row['respondent_name'],
                    'age' => $row['respondent_age'] ?? null,
                    'status' => $row['respondent_status'] ?? null,
                    'sector' => $row['respondent_sector'] ?? null,
                ];
            }

            if (($row['complainant_name'] ?? '') !== '') {
                $complainants[] = ['name' => $row['complainant_name']];
            }
        }

        $dedupe = static function (array $items): array {
            $encoded = array_unique(array_map(
                static fn (array $item): string => json_encode($item, JSON_THROW_ON_ERROR),
                $items
            ));

            return array_values(array_map(
                static fn (string $item): array => json_decode($item, true, 512, JSON_THROW_ON_ERROR),
                $encoded
            ));
        };

        return [$dedupe($victims), $dedupe($respondents), $dedupe($complainants)];
    }

    private function createExplicitReader(string $path, string $format): CsvReader|XlsxReader
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException(__('The file could not be read. Confirm it is a valid CSV or XLSX export.'));
        }

        $handle = fopen($path, 'rb');
        $head = $handle !== false ? (string) fread($handle, 4096) : '';
        if ($handle !== false) {
            fclose($handle);
        }

        if ($format === 'xlsx') {
            if (! str_starts_with($head, "PK\x03\x04")) {
                throw new \RuntimeException(__('The file does not match the expected XLSX format.'));
            }

            return new XlsxReader;
        }

        if (in_array($format, ['csv', 'txt'], true)) {
            $trimmedHead = ltrim($head, "\xEF\xBB\xBF \t\r\n");

            if (str_starts_with($head, "PK\x03\x04")
                || str_contains($head, "\0")
                || preg_match('/^(?:<\?xml|<!doctype|<html\b)/i', $trimmedHead) === 1) {
                throw new \RuntimeException(__('The file does not match the expected CSV text format.'));
            }

            return new CsvReader;
        }

        throw new \RuntimeException(__('Only CSV, TXT, and XLSX import files are supported.'));
    }

    private function boundedReadFilter(bool &$exceeded): IReadFilter
    {
        return new class(self::MAX_ROWS, self::MAX_COLUMNS, $exceeded) implements IReadFilter
        {
            private bool $exceeded;

            public function __construct(
                private readonly int $maxRows,
                private readonly int $maxColumns,
                bool &$exceeded,
            ) {
                $this->exceeded = &$exceeded;
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                if ($row > $this->maxRows || Coordinate::columnIndexFromString($columnAddress) > $this->maxColumns) {
                    $this->exceeded = true;

                    return false;
                }

                return true;
            }
        };
    }

    /**
     * @param  Collection<string, int>  $usersByUsername
     * @param  Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, User>>  $usersByFullName
     * @return array{0: ?int, 1: ?string}
     */
    private function resolveInvestigator(?string $text, $usersByUsername, $usersByFullName): array
    {
        $text = trim((string) $text);

        if ($text === '') {
            return [null, __('Investigator is required.')];
        }

        if ($id = $usersByUsername->get($text)) {
            return [$id, null];
        }

        $matches = $usersByFullName->get(Str::lower($text)) ?? collect();

        return match ($matches->count()) {
            0 => [null, __('No account matches investigator ":name".', ['name' => $text])],
            1 => [$matches->first()->id, null],
            default => [null, __('":name" matches more than one account — use the username instead.', ['name' => $text])],
        };
    }

    private function cleanCell(mixed $value, string $key): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return null;
            }

            if (preg_match("/^'[\s\x00-\x1F]*[=+\-@]/", $value) === 1) {
                $value = substr($value, 1);
            }
        }

        return in_array($key, self::DATE_KEYS, true) ? $this->normalizeDate($value) : (string) $value;
    }

    private function normalizeDate(mixed $value): string
    {
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        $string = trim((string) $value);

        try {
            return (new \DateTime($string))->format('Y-m-d');
        } catch (\Throwable) {
            return $string;
        }
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $key => $value) {
            if ($key !== '_line' && $value !== null && $value !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeLabel(string $label): string
    {
        return Str::of($label)->squish()->lower()->toString();
    }
}
