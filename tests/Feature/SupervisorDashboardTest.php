<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupervisorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_supervisor_sees_office_wide_four_tile_stats(): void
    {
        CarbonImmutable::setTestNow('2026-06-15');

        try {
            $supervisor = User::factory()->supervisor()->create();
            $one = User::factory()->investigator()->create();
            $two = User::factory()->investigator()->create();

            $overdue = CaseModel::factory()->assignedTo($one)->create([
                'status' => CaseModel::STATUS_DOCKETED,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-04-01')->create(['case_id' => $overdue->id]);

            $dueSoon = CaseModel::factory()->assignedTo($one)->create([
                'status' => CaseModel::STATUS_DOCKETED,
                'is_torture_case' => false,
            ]);
            CaseTimeline::factory()->docketedOn('2026-05-25')->create(['case_id' => $dueSoon->id]);

            CaseModel::factory()->assignedTo($two)->create(['status' => CaseModel::STATUS_FOR_REVIEW]);
            CaseModel::factory()->assignedTo($two)->create(['status' => CaseModel::STATUS_CLOSED]);

            $this->actingAs($supervisor)
                ->get('/home')
                ->assertOk()
                ->assertSeeInOrder(['Active cases', '3'])
                ->assertSeeInOrder(['Overdue', '1'])
                ->assertSeeInOrder(['Due soon', '1'])
                ->assertSeeInOrder(['Closed', '1', 'Total cases: 4'])
                ->assertSee('class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3"', false)
                ->assertSee(route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_OVERDUE]), false)
                ->assertDontSee('Awaiting approval')
                ->assertDontSee('Awaiting Your Decision');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_the_dashboard_is_status_monitoring_only_with_analytics_case_profiles_and_workload(): void
    {
        CarbonImmutable::setTestNow('2026-06-15');

        try {
            $supervisor = User::factory()->supervisor()->create();
            $inactive = User::factory()->investigator()->create([
                'first_name' => 'Zelda',
                'last_name' => 'Inactive',
                'is_active' => false,
                'performance_rating' => 1.0,
            ]);
            $lightest = User::factory()->investigator()->create([
                'first_name' => 'Ada',
                'last_name' => 'Light',
                'performance_rating' => 1.0,
            ]);
            $heavier = User::factory()->investigator()->create([
                'first_name' => 'Ben',
                'last_name' => 'Heavy',
                'performance_rating' => 0.5,
            ]);

            $case = CaseModel::factory()->assignedTo($heavier)->create([
                'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
                'complexity_weight' => 4,
            ]);
            CaseTimeline::factory()->docketedOn('2026-02-01')->create([
                'case_id' => $case->id,
                'date_fir_submitted' => '2026-03-01',
            ]);
            CaseModel::factory()->assignedTo($inactive)->create([
                'status' => CaseModel::STATUS_DOCKETED,
                'complexity_weight' => 1,
            ]);

            $response = $this->actingAs($supervisor)
                ->get('/home')
                ->assertOk()
                ->assertSee('Office caseload by status')
                ->assertSee(CaseModel::STATUS_UNDER_INVESTIGATION)
                ->assertSee('Year-to-date analytics')
                ->assertSee('Not a completion forecast.')
                ->assertSee('Case profiles')
                ->assertSee('Team workload (WCS)')
                ->assertSeeInOrder([$lightest->full_name, 'Suggested', $heavier->full_name, $inactive->full_name, 'Inactive'])
                ->assertSee(route('cases.index'))
                ->assertSee(route('workload.index'))
                ->assertSee(route('reports.analytics'))
                ->assertSee(route('reports.case-profiles'))
                ->assertDontSee('Review Closure')
                ->assertDontSee('No closures are waiting on a decision.');

            $this->assertSame($lightest->id, $response->viewData('suggestedInvestigatorId'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_deactivated_zero_case_investigators_do_not_crowd_out_active_suggested_investigator(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        User::factory()->investigator()->count(6)->create([
            'is_active' => false,
            'performance_rating' => 1.0,
        ]);
        $active = User::factory()->investigator()->create([
            'first_name' => 'Elena',
            'last_name' => 'Active',
            'is_active' => true,
            'performance_rating' => 0.8,
        ]);
        CaseModel::factory()->assignedTo($active)->create([
            'status' => CaseModel::STATUS_DOCKETED,
            'complexity_weight' => 3,
        ]);

        $response = $this->actingAs($supervisor)
            ->get('/home')
            ->assertOk()
            ->assertSeeInOrder([$active->full_name, 'Suggested'])
            ->assertDontSee('Inactive');

        $this->assertSame($active->id, $response->viewData('suggestedInvestigatorId'));
    }

    public function test_team_workload_preview_caps_at_six_investigators(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        User::factory()->investigator()->count(8)->create();

        $this->actingAs($supervisor)
            ->get('/home')
            ->assertOk()
            ->assertSee('Showing 6 of 8 approved investigators.')
            ->assertSee('View all in Workload');
    }

    public function test_a_deleted_case_counts_nowhere(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $investigator = User::factory()->investigator()->create();
        CaseModel::factory()->assignedTo($investigator)->create(['status' => CaseModel::STATUS_DOCKETED]);
        $deleted = CaseModel::factory()->assignedTo($investigator)->create(['status' => CaseModel::STATUS_FOR_REVIEW]);
        $deleted->delete();

        $this->actingAs($supervisor)
            ->get('/home')
            ->assertOk()
            ->assertSeeInOrder(['Active cases', '1'])
            ->assertSeeInOrder(['Total cases: 1'])
            ->assertDontSee($deleted->docket_no);
    }

    public function test_an_office_with_no_cases_still_renders(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)
            ->get('/home')
            ->assertOk()
            ->assertSeeInOrder(['Active cases', '0'])
            ->assertSeeInOrder(['Closed', '0', 'Total cases: 0']);
    }

    public function test_an_investigator_does_not_get_the_supervisor_dashboard(): void
    {
        $investigator = User::factory()->investigator()->create();

        $this->actingAs($investigator)
            ->get('/home')
            ->assertOk()
            ->assertDontSee('Office Caseload')
            ->assertDontSee('Team workload (WCS)');
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/home')->assertRedirect('/login');
    }
}
