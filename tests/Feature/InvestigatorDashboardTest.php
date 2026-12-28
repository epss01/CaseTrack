<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Database\Factories\CaseTimelineFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestigatorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_investigator_sees_only_their_own_active_cases(): void
    {
        $investigator = User::factory()->investigator()->create();

        $ownCase = CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_DOCKETED,
        ]);

        $ownClosedCase = CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_CLOSED,
        ]);

        $theirCase = CaseModel::factory()->create([
            'status' => CaseModel::STATUS_DOCKETED,
        ]);

        $this->actingAs($investigator)
            ->get('/home')
            ->assertOk()
            ->assertSee($ownCase->docket_no)
            ->assertDontSee($ownClosedCase->docket_no)
            ->assertDontSee($theirCase->docket_no);
    }

    public function test_the_summary_counts_active_overdue_due_soon_closed_and_total_cases(): void
    {
        CarbonImmutable::setTestNow('2026-06-15');

        try {
            $investigator = User::factory()->investigator()->create();

            $overdue = CaseModel::factory()->assignedTo($investigator)->create([
                'status' => CaseModel::STATUS_DOCKETED,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-04-01')->create(['case_id' => $overdue->id]);

            $dueSoon = CaseModel::factory()->assignedTo($investigator)->create([
                'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-05-25')->create(['case_id' => $dueSoon->id]);

            CaseModel::factory()->assignedTo($investigator)->create([
                'status' => CaseModel::STATUS_CLOSED,
            ]);

            $this->actingAs($investigator)
                ->get('/home')
                ->assertOk()
                ->assertSeeInOrder(['Active cases', '2'])
                ->assertSeeInOrder(['Overdue', '1'])
                ->assertSeeInOrder(['Due soon', '1'])
                ->assertSeeInOrder(['Closed', '1', 'Total assigned: 3'])
                ->assertSee(route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_OVERDUE]), false)
                ->assertSee(route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_DUE_SOON]), false)
                ->assertDontSee('Awaiting approval')
                ->assertSee('row-cols-1 row-cols-sm-2 row-cols-lg-4', false);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_an_investigator_sees_scoped_ytd_analytics_and_case_profiles_entry_card(): void
    {
        CarbonImmutable::setTestNow('2026-06-15');

        try {
            $investigator = User::factory()->investigator()->create();
            $other = User::factory()->investigator()->create();

            $resolvedOwn = CaseModel::factory()->assignedTo($investigator)->create([
                'status' => CaseModel::STATUS_FOR_REVIEW,
                'complexity_weight' => 3,
            ]);
            CaseTimeline::factory()->docketedOn('2026-02-01')->create([
                'case_id' => $resolvedOwn->id,
                'date_fir_submitted' => '2026-03-10',
            ]);

            $pendingOwn = CaseModel::factory()->assignedTo($investigator)->create([
                'status' => CaseModel::STATUS_DOCKETED,
                'complexity_weight' => 2,
            ]);
            CaseTimeline::factory()->docketedOn('2026-05-01')->create([
                'case_id' => $pendingOwn->id,
            ]);

            $otherResolved = CaseModel::factory()->assignedTo($other)->create([
                'status' => CaseModel::STATUS_CLOSED,
            ]);
            CaseTimeline::factory()->docketedOn('2026-02-01')->create([
                'case_id' => $otherResolved->id,
                'date_fir_submitted' => '2026-03-01',
            ]);

            $this->actingAs($investigator)
                ->get('/home')
                ->assertOk()
                ->assertSee('Year-to-date analytics')
                ->assertSee('50.0%')
                ->assertSee('Not a completion forecast.')
                ->assertSee(route('reports.analytics'), false)
                ->assertSee('Case profiles')
                ->assertSee('Below threshold')
                ->assertSeeInOrder(['1', 'eligible YTD FIR submissions'])
                ->assertSee(route('reports.case-profiles'), false)
                ->assertSee(route('reports.case-profiles', ['view' => 'complexity']), false)
                ->assertDontSee('Profile 1');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_active_cases_table_is_capped_at_ten_and_ordered_by_earliest_deadline(): void
    {
        CarbonImmutable::setTestNow('2026-06-15');

        try {
            $investigator = User::factory()->investigator()->create();

            $urgent = CaseModel::factory()->assignedTo($investigator)->create([
                'docket_no' => 'CHR-VIII-2026-0001',
                'status' => CaseModel::STATUS_DOCKETED,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-04-01')->create(['case_id' => $urgent->id]);

            $dueSoon = CaseModel::factory()->assignedTo($investigator)->create([
                'docket_no' => 'CHR-VIII-2026-0002',
                'status' => CaseModel::STATUS_DOCKETED,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-05-25')->create(['case_id' => $dueSoon->id]);

            for ($i = 3; $i <= 11; $i++) {
                $case = CaseModel::factory()->assignedTo($investigator)->create([
                    'docket_no' => sprintf('CHR-VIII-2026-%04d', $i),
                    'status' => CaseModel::STATUS_DOCKETED,
                    'is_torture_case' => false,
                ]);
                CaseTimeline::factory()->docketedOn('2026-06-10')->create(['case_id' => $case->id]);
            }

            $untracked = CaseModel::factory()->assignedTo($investigator)->create([
                'docket_no' => 'CHR-VIII-2026-9999',
                'status' => CaseModel::STATUS_DOCKETED,
            ]);

            $this->actingAs($investigator)
                ->get('/home')
                ->assertOk()
                ->assertSee('Showing 10 of 12')
                ->assertSeeInOrder([$urgent->docket_no, $dueSoon->docket_no])
                ->assertDontSee($untracked->docket_no);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_an_investigator_with_no_active_cases_sees_the_empty_state(): void
    {
        $investigator = User::factory()->investigator()->create();

        CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_CLOSED,
        ]);

        $this->actingAs($investigator)
            ->get('/home')
            ->assertOk()
            ->assertSeeInOrder(['Active cases', '0'])
            ->assertSee('No active cases assigned to you')
            ->assertSee('View all my cases');
    }

    public function test_timeline_dates_are_shown_when_set(): void
    {
        $investigator = User::factory()->investigator()->create();

        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_DOCKETED,
        ]);

        $docketedOn = CarbonImmutable::parse('2026-03-02');

        CaseTimeline::factory()
            ->docketedOn($docketedOn)
            ->create(['case_id' => $case->id]);

        $this->actingAs($investigator)
            ->get('/home')
            ->assertOk()
            ->assertSee($docketedOn->format('d M Y'))
            ->assertSee(
                $docketedOn->addDays(CaseTimelineFactory::HUNDRED_TWENTIETH_DAY)->format('d M Y')
            );
    }

    public function test_a_case_without_a_timeline_still_renders(): void
    {
        $investigator = User::factory()->investigator()->create();

        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_DOCKETED,
        ]);

        $this->actingAs($investigator)
            ->get('/home')
            ->assertOk()
            ->assertSee($case->docket_no)
            ->assertSee('Untracked');
    }

    public function test_a_supervisor_gets_their_own_dashboard_instead_of_this_one(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)
            ->get('/home')
            ->assertOk()
            ->assertDontSee('No active cases assigned to you')
            ->assertDontSee('View all my cases');
    }

    public function test_a_user_without_a_case_handling_role_still_sees_the_plain_home_page(): void
    {
        $clerk = User::factory()->withRole('Records Clerk')->create();

        $this->actingAs($clerk)
            ->get('/home')
            ->assertOk()
            ->assertSee('You are logged in!')
            ->assertDontSee('My Caseload');
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/home')->assertRedirect('/login');
    }
}
