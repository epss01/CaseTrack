<?php

namespace Database\Seeders;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\Complainant;
use App\Models\Respondent;
use App\Models\Role;
use App\Models\User;
use App\Models\Victim;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    private const DOCKET_PREFIX = 'DEMO-VIII-';

    /** @var list<array{username: string, first: string, last: string}> */
    private const SUPERVISORS = [
        ['username' => 'talonzo', 'first' => 'Teresita', 'last' => 'Alonzo'],
        ['username' => 'epadilla', 'first' => 'Ernesto', 'last' => 'Padilla'],
    ];

    /** @var list<array{username: string, first: string, last: string, rating: float}> */
    private const INVESTIGATORS = [
        ['username' => 'abautista', 'first' => 'Ana Marie', 'last' => 'Bautista', 'rating' => 1.0],
        ['username' => 'rtan', 'first' => 'Rogelio', 'last' => 'Tan', 'rating' => 0.5],
        ['username' => 'clim', 'first' => 'Cristina', 'last' => 'Lim', 'rating' => 0.9],
        ['username' => 'focampo', 'first' => 'Ferdinand', 'last' => 'Ocampo', 'rating' => 0.4],
        ['username' => 'mserrano', 'first' => 'Maribel', 'last' => 'Serrano', 'rating' => 0.7],
    ];

    /** @var list<array<string, mixed>> */
    private const CASES = [
        [
            'bucket' => 'OVERDUE', 'caseload' => 0, 'docketed' => 210,
            'title' => 'Alleged unlawful arrest of farmers in Burauen',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 4,
            'rop' => 12, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'OVERDUE', 'caseload' => 0, 'docketed' => 165,
            'title' => 'Reported maltreatment of detainees, Ormoc City Jail',
            'source' => 'Referral', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 5,
            'rop' => 20, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 3, 'respondents' => 2,
        ],
        [
            'bucket' => 'OVERDUE', 'caseload' => 1, 'docketed' => 140,
            'title' => 'Complaint on demolition without notice, Tacloban City',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 3,
            'rop' => 9, 'fir' => null, 'recipient' => null,
            'complainants' => 2, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'OVERDUE', 'caseload' => 2, 'docketed' => 128,
            'title' => 'Alleged harassment of fisherfolk, Guiuan',
            'source' => 'Media report', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 2,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 1,
        ],
        [
            'bucket' => 'DUE SOON', 'caseload' => 0, 'docketed' => 118,
            'title' => 'Alleged excessive force during checkpoint, Palo',
            'source' => 'Referral', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 3,
            'rop' => 10, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 2,
        ],
        [
            'bucket' => 'DUE SOON', 'caseload' => 1, 'docketed' => 113,
            'title' => 'Reported enforced disappearance, Catbalogan',
            'source' => 'Media report', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 5,
            'rop' => 15, 'fir' => null, 'recipient' => null,
            'complainants' => 0, 'victims' => 1, 'respondents' => 2,
        ],
        [
            'bucket' => 'DUE SOON', 'caseload' => 2, 'docketed' => 110,
            'title' => 'Complaint on custodial abuse, Calbayog',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 4,
            'rop' => 12, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'DUE SOON', 'caseload' => 3, 'docketed' => 24,
            'title' => 'Alleged illegal eviction of IP families, Samar',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 3,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 2, 'victims' => 3, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 0, 'docketed' => 52,
            'title' => 'Reported red-tagging of student leaders, Tacloban City',
            'source' => 'Referral', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 2,
            'rop' => 14, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 1, 'docketed' => 14,
            'title' => 'Complaint on denial of medical attention in detention, Baybay',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 3,
            'rop' => 9, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 2, 'docketed' => 6,
            'title' => 'Alleged verbal abuse by barangay officials, Basey',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 1,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 0, 'victims' => 1, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 3, 'docketed' => 2,
            'title' => 'Reported labour rights violation, Isabel',
            'source' => 'Referral', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 2,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'docketed' => 150,
            'title' => 'Alleged torture of suspect in custody, Borongan',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5,
            'rop' => 11, 'fir' => 95, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 2,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'docketed' => 132,
            'title' => 'Complaint on unlawful search of residence, Maasin',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3,
            'rop' => 7, 'fir' => 118, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 4, 'docketed' => 95,
            'title' => 'Reported child rights violation, Naval',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 2,
            'rop' => 6, 'fir' => 88, 'recipient' => 'Regional Director',
            'complainants' => 2, 'victims' => 1, 'respondents' => 1,
        ],
    ];

    public static function bucketFor(CaseTimeline $timeline, ?CarbonImmutable $today = null): string
    {
        $status = (new CaseDeadlineService)->caseStatusFor($timeline, $today);

        return match ($status) {
            CaseDeadlineService::STATUS_OVERDUE => 'OVERDUE',
            CaseDeadlineService::STATUS_DUE_SOON => 'DUE SOON',
            CaseDeadlineService::STATUS_ON_TRACK => 'ON TRACK',
            default => 'CLOSED',
        };
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Seeding demo accounts is refused outside local/testing (APP_ENV='.app()->environment().').'
            );
        }

        $this->call(RoleSeeder::class);

        $credentials = [];
        $supervisors = $this->staff(self::SUPERVISORS, Role::SUPERVISOR, $credentials);
        $investigators = $this->staff(self::INVESTIGATORS, Role::INVESTIGATOR, $credentials);

        $this->say('Demo staff ready: '.count($supervisors).' supervisors, '
            .count($investigators).' investigators.');

        if ($credentials) {
            $this->command?->table(['username', 'password'], $credentials);
            $this->command?->warn('Copy these now — they are not stored or shown again.');
        }

        $this->say('Existing accounts keep their current password — reset a lost one with '
            .'"php artisan users:rotate-password <username> --actor=<you>".');

        if ($this->alreadySeeded()) {
            $this->say('Demo cases already present — skipping. Delete the DEMO- '
                .'cases first if you want them rebuilt.', 'warn');

            return;
        }

        $today = CarbonImmutable::today();

        foreach (self::CASES as $index => $blueprint) {
            $this->createCase($blueprint, $index + 1, $today, $investigators);
        }

        $this->say('Seeded '.count(self::CASES).' demo cases.');
        $this->summarise();
    }

    /**
     * @param  list<array{username: string, first: string, last: string, rating?: float}>  $people
     * @param  list<array{0: string, 1: string}>  $credentials
     * @return list<User>
     */
    private function staff(array $people, string $roleName, array &$credentials): array
    {
        return array_map(function (array $person) use ($roleName, &$credentials) {
            $existing = User::where('username', $person['username'])->first();

            if ($existing) {
                $existing->update(['performance_rating' => $person['rating'] ?? 1.0]);

                return $existing;
            }

            $password = Str::password(16);
            $credentials[] = [$person['username'], $password];

            return User::factory()->withRole($roleName)->create([
                'username' => $person['username'],
                'first_name' => $person['first'],
                'last_name' => $person['last'],
                'performance_rating' => $person['rating'] ?? 1.0,
                'password' => $password,
            ]);
        }, $people);
    }

    private function alreadySeeded(): bool
    {
        return CaseModel::withTrashed()
            ->where('docket_no', 'like', self::DOCKET_PREFIX.'%')
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $blueprint
     * @param  list<User>  $investigators
     */
    private function createCase(array $blueprint, int $sequence, CarbonImmutable $today, array $investigators): void
    {
        $docketedOn = $today->subDays($blueprint['docketed']);

        $case = CaseModel::factory()
            ->assignedTo($investigators[$blueprint['caseload']])
            ->create([
                'docket_no' => sprintf('%s%d-%04d', self::DOCKET_PREFIX, $docketedOn->year, $sequence),
                'case_title' => $blueprint['title'],
                'incident_details' => $this->incidentDetails($blueprint['title'], $docketedOn),
                'source_info' => $blueprint['source'],
                'status' => $blueprint['status'],
                'complexity_weight' => $blueprint['weight'],
            ]);

        $timeline = CaseTimeline::factory()->docketedOn($docketedOn);

        if ($blueprint['rop'] !== null) {
            $timeline = $timeline->ropSubmitted($blueprint['rop']);
        }

        if ($blueprint['fir'] !== null) {
            $timeline = $timeline->firSubmitted($blueprint['fir'], $blueprint['recipient']);
        }

        $timeline->create(['case_id' => $case->id]);

        Complainant::factory()->count($blueprint['complainants'])->create(['case_id' => $case->id]);
        Victim::factory()->count($blueprint['victims'])->create(['case_id' => $case->id]);
        Respondent::factory()->count($blueprint['respondents'])->create(['case_id' => $case->id]);
    }

    private function incidentDetails(string $title, CarbonImmutable $docketedOn): string
    {
        return sprintf(
            'PLACEHOLDER DEMO NARRATIVE. %s. The incident was reported to the regional '
            .'office on %s and docketed the same day. Statements were taken from the '
            .'parties named below. This text is sample data for demonstration only and '
            .'does not describe a real incident.',
            $title,
            $docketedOn->format('j F Y')
        );
    }

    private function summarise(): void
    {
        if (! $this->command) {
            return;
        }

        $today = CarbonImmutable::today();

        $rows = CaseModel::with(['timeline', 'investigator'])
            ->where('docket_no', 'like', self::DOCKET_PREFIX.'%')
            ->orderBy('id')
            ->get()
            ->map(function (CaseModel $case) use ($today) {
                $timeline = $case->timeline;

                return [
                    self::bucketFor($timeline, $today),
                    $case->docket_no,
                    $case->investigator->full_name ?? '—',
                    $timeline?->date_submission_rop ? 'filed' : '—',
                    $this->relativeDays($timeline?->extension_30_days, $today),
                    $this->relativeDays($timeline?->submission_60th_day, $today),
                    $this->relativeDays($timeline?->submission_120th_day, $today),
                    $timeline?->date_fir_submitted?->format('d M Y') ?? '—',
                ];
            })
            ->sortBy(fn (array $row) => array_search($row[0], ['OVERDUE', 'DUE SOON', 'ON TRACK', 'CLOSED'], true))
            ->values()
            ->all();

        $this->command->newLine();
        $this->command->table(
            ['Bucket', 'Docket', 'Investigator', 'ROP', '30th day', '60th day', '120th day', 'FIR filed'],
            $rows
        );
        $this->command->line('  Deadline columns show days from today: -n = passed, +n = upcoming.');
        $this->command->line('  The 60th day is shown but not classified — it binds torture cases only,');
        $this->command->line('  and no case-type field exists yet to identify them.');

        $this->summariseWorkload();
    }

    private function summariseWorkload(): void
    {
        $rows = User::query()
            ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
            ->withCount(['cases as active_cases_count' => fn ($query) => $query->active()])
            ->withSum(['cases as active_complexity_sum' => fn ($query) => $query->active()], 'complexity_weight')
            ->get()
            ->sortBy(fn (User $investigator) => $investigator->workloadCapacityScore())
            ->toBase()
            ->map(fn (User $investigator) => [
                $investigator->full_name,
                $investigator->getAttribute('active_cases_count'),
                $investigator->getAttribute('active_complexity_sum') ?? 0,
                number_format($investigator->performance_rating, 1),
                number_format($investigator->workloadCapacityScore(), 1),
            ])
            ->values()
            ->all();

        $this->command->newLine();
        $this->command->table(
            ['Investigator', 'Active cases', 'Complexity (sum C)', 'Rating (P)', 'WCS'],
            $rows
        );
        $this->command->line('  WCS = sum(C_j) x (2 - P_i) over active cases. Lowest is suggested next.');
    }

    private function relativeDays(mixed $deadline, CarbonImmutable $today): string
    {
        if (! $deadline) {
            return '—';
        }

        $days = $today->diffInDays(CarbonImmutable::parse($deadline), false);

        return sprintf('%+d d', $days);
    }

    private function say(string $message, string $level = 'info'): void
    {
        $this->command?->{$level}($message);
    }
}
