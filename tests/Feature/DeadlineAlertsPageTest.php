<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The deadline alerts page at /alerts.
 *
 * Every case pins its status explicitly, because CaseModelFactory defaults it to
 * a random pick that includes 'Closed' — an unpinned case would drop out of the
 * active set at random. Timelines are built by hand rather than through the
 * factory so each fixture states the one date the test is about.
 *
 * Stat-tile figures are asserted with assertSeeInOrder([label, value]), never a
 * bare assertSee on a digit: a lone digit matches the Vite asset hash.
 */
class DeadlineAlertsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_alert_page_does_not_claim_no_action_is_needed(): void
    {
        $actor = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($actor)->create(['status' => CaseModel::STATUS_DOCKETED]);
        $case->timeline()->create(['date_of_docket' => '2020-01-01']);
        $this->actingAs($actor)->get(route('alerts.index', ['page' => 99]))->assertOk()
            ->assertSee('No results on this page')->assertDontSee('No tracked deadlines need attention');
    }

    // ------------------------------------------------------------ access

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/alerts')->assertRedirect(route('login'));
    }

    public function test_a_user_with_neither_case_handling_role_is_refused(): void
    {
        $clerk = User::factory()->withRole('Records Clerk')->create();

        $this->actingAs($clerk)->get('/alerts')->assertForbidden();
    }

    // ----------------------------------------------------------- scoping

    public function test_an_investigator_sees_only_their_own_overdue_cases(): void
    {
        $investigator = User::factory()->investigator()->create();

        $own = $this->overdueCase(assignedTo: $investigator);
        $theirs = $this->overdueCase();

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertSee($own->docket_no)
            ->assertDontSee($theirs->docket_no);
    }

    /**
     * Every fixture belongs to a different investigator, so a query that had
     * accidentally scoped itself to the supervisor's own cases would fail here.
     */
    public function test_a_supervisor_sees_the_whole_office(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $first = $this->overdueCase();
        $second = $this->dueSoonCase();

        $this->actingAs($supervisor)
            ->get('/alerts')
            ->assertOk()
            ->assertSee($first->docket_no)
            ->assertSee($second->docket_no)
            ->assertSee($first->investigator->full_name);
    }

    public function test_closed_and_deleted_cases_appear_nowhere(): void
    {
        $investigator = User::factory()->investigator()->create();

        $closed = $this->overdueCase(assignedTo: $investigator, status: CaseModel::STATUS_CLOSED);
        $deleted = $this->overdueCase(assignedTo: $investigator);
        $deleted->delete();

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertDontSee($closed->docket_no)
            ->assertDontSee($deleted->docket_no)
            ->assertSeeInOrder([__('Overdue'), '0'])
            ->assertSeeInOrder([__('Cases tracked'), '0']);
    }

    // ------------------------------------------------------------ buckets

    public function test_the_tiles_count_each_bucket(): void
    {
        $investigator = User::factory()->investigator()->create();

        $this->overdueCase(assignedTo: $investigator);
        $this->overdueCase(assignedTo: $investigator);
        $this->dueSoonCase(assignedTo: $investigator);
        $this->onTrackCase(assignedTo: $investigator);

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertSeeInOrder([__('Overdue'), '2'])
            ->assertSeeInOrder([__('Due soon'), '1'])
            ->assertSeeInOrder([__('On track'), '1'])
            ->assertSeeInOrder([__('Cases tracked'), '4']);
    }

    public function test_an_on_track_case_is_counted_but_kept_off_the_work_queue(): void
    {
        $investigator = User::factory()->investigator()->create();

        $onTrack = $this->onTrackCase(assignedTo: $investigator);

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertSeeInOrder([__('On track'), '1'])
            ->assertSee(__('No tracked deadlines need attention'))
            ->assertDontSee($onTrack->docket_no);
    }

    public function test_the_most_overdue_case_is_listed_first(): void
    {
        $investigator = User::factory()->investigator()->create();

        $slightly = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 35);
        $badly = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 200);

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertSeeInOrder([$badly->docket_no, $slightly->docket_no]);
    }

    public function test_a_case_with_no_timeline_is_reported_as_untrackable_rather_than_fine(): void
    {
        $investigator = User::factory()->investigator()->create();

        CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_DOCKETED,
        ]);

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertSeeInOrder([__('Cases tracked'), '0'])
            ->assertSee('1 active case has no docket date or timeline')
            ->assertDontSee('View cases without assessable deadlines');
    }

    public function test_supervisor_warnings_link_to_the_same_active_cases_without_assessable_deadlines(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $investigator = User::factory()->investigator()->create();
        $missingTimeline = CaseModel::factory()->assignedTo($investigator)->create([
            'status' => CaseModel::STATUS_DOCKETED,
            'is_torture_case' => false,
        ]);
        $closed = CaseModel::factory()->assignedTo($investigator)->create(['status' => CaseModel::STATUS_CLOSED]);
        $unknown = $this->onTrackCase(assignedTo: $investigator);
        $unknown->update(['is_torture_case' => null]);
        $url = route('cases.index', ['deadlines' => 'unassessable']);
        $label = 'View cases without assessable deadlines';

        $this->actingAs($supervisor);
        foreach (['/home', '/alerts'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('1 active case has no docket date or timeline')
                ->assertSee($label)
                ->assertSee('href="'.$url.'"', false);
        }

        $this->get($url)->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->total() === 1 && $cases->first()->is($missingTimeline))
            ->assertSee($missingTimeline->docket_no)
            ->assertSee($investigator->full_name)
            ->assertSee(route('cases.show', $missingTimeline))
            ->assertDontSee($closed->docket_no)
            ->assertDontSee($unknown->docket_no);

        $missingTimeline->timeline()->create(['date_of_docket' => CarbonImmutable::today()]);
        foreach (['/home', '/alerts'] as $page) {
            $this->get($page)->assertOk()->assertDontSee($label);
        }
    }

    public function test_a_filed_fir_takes_a_long_overdue_case_off_the_queue(): void
    {
        $investigator = User::factory()->investigator()->create();

        $case = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 300);
        $case->timeline->update(['date_fir_submitted' => CarbonImmutable::today()->subDays(5)]);

        $this->actingAs($investigator)
            ->get('/alerts')
            ->assertOk()
            ->assertDontSee($case->docket_no)
            ->assertSeeInOrder([__('Overdue'), '0'])
            ->assertSeeInOrder([__('On track'), '1']);
    }

    // ------------------------------------------------------- the 60-day gate

    /**
     * A case 90 days in with its ROP filed: the 60th day passed a month ago and
     * is the only milestone that could put it on this page.
     */
    public function test_an_unclassified_case_does_not_raise_a_sixtieth_day_alert(): void
    {
        $investigator = User::factory()->investigator()->create();

        $docketedDaysAgo = 90;

        $case = $this->caseWithTimeline($investigator, $docketedDaysAgo, [
            'date_submission_rop' => CarbonImmutable::today()->subDays(70),
        ]);

        // Without this the test would pass on a fixture that was never overdue
        // in the first place. The 60th day is a month behind us: gate it wrongly
        // and this case is top of the queue.
        $this->assertTrue(
            CaseDeadlineService::deadlineOn(
                CarbonImmutable::today()->subDays($docketedDaysAgo),
                CaseDeadlineService::SIXTIETH_DAY
            )->isPast(),
            'The fixture is not actually past its 60th day.'
        );

        $response = $this->actingAs($investigator)->get('/alerts')->assertOk();

        $response->assertDontSee($case->docket_no)
            ->assertDontSee('60th day')
            ->assertDontSee('RORP')
            ->assertDontSee('submission_60th_day')
            ->assertSeeInOrder([__('Overdue'), '0'])
            ->assertSeeInOrder([__('On track'), '1']);
    }

    public function test_a_torture_case_well_past_its_sixtieth_day_shows_as_overdue_when_flag_is_on(): void
    {
        $actor = User::factory()->investigator()->create();
        $case = $this->caseWithTimeline($actor, 70, ['date_submission_rop' => CarbonImmutable::today()->subDays(50)]);
        $case->update(['is_torture_case' => true]);
        $this->actingAs($actor)->get(route('alerts.index'))->assertOk()
            ->assertSee($case->docket_no)->assertSee('60th day (RORP)');
        $actor = User::factory()->investigator()->create();
        $case = $this->caseWithTimeline($actor, 70, ['date_submission_rop' => CarbonImmutable::today()->subDays(50)]);
        $case->update(['is_torture_case' => true]);
        $this->actingAs($actor)->get(route('alerts.index'))->assertOk()
            ->assertSee($case->docket_no)->assertSee('60th day (RORP)');

    }

    public function test_a_non_torture_case_well_past_its_sixtieth_day_shows_no_trace_when_flag_is_on(): void
    {
        $actor = User::factory()->investigator()->create();
        $case = $this->caseWithTimeline($actor, 70, ['date_submission_rop' => CarbonImmutable::today()->subDays(50)]);
        $case->update(['is_torture_case' => false]);
        $this->actingAs($actor)->get(route('alerts.index'))->assertOk()
            ->assertDontSee($case->docket_no)->assertDontSee('60th day (RORP)');
        $actor = User::factory()->investigator()->create();
        $case = $this->caseWithTimeline($actor, 70, ['date_submission_rop' => CarbonImmutable::today()->subDays(50)]);
        $case->update(['is_torture_case' => false]);
        $this->actingAs($actor)->get(route('alerts.index'))->assertOk()
            ->assertDontSee($case->docket_no)->assertDontSee('60th day (RORP)');

    }

    // --------------------------------------------------------- pagination

    public function test_the_listing_paginates_at_fifteen_while_the_tiles_still_count_everything(): void
    {
        $investigator = User::factory()->investigator()->create();

        // 16 overdue cases, each a day more overdue than the last, so the
        // worst-first sort is deterministic across both pages.
        $cases = [];
        for ($i = 0; $i < 16; $i++) {
            $cases[] = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 40 + $i);
        }

        $mostOverdue = $cases[15];
        $leastOverdue = $cases[0];

        $this->actingAs($investigator)
            ->get(route('alerts.index'))
            ->assertOk()
            ->assertSee($mostOverdue->docket_no)
            ->assertDontSee($leastOverdue->docket_no)
            ->assertSeeInOrder([__('Cases tracked'), '16']);

        $this->actingAs($investigator)
            ->get(route('alerts.index', ['page' => 2]))
            ->assertOk()
            ->assertSee($leastOverdue->docket_no)
            ->assertDontSee($mostOverdue->docket_no)
            ->assertSeeInOrder([__('Cases tracked'), '16']);
    }

    public function test_the_supervisor_can_return_to_the_same_alert_and_recover_when_the_queue_changes(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $investigator = User::factory()->investigator()->create();
        $target = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 40);
        $other = $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 41);
        for ($i = 0; $i < 15; $i++) {
            $this->overdueCase(assignedTo: $investigator, docketedDaysAgo: 42 + $i);
        }

        $caseUrl = route('cases.show', [$target, 'alerts_page' => 2]);
        $alertsUrl = route('alerts.index', ['page' => 2, 'resume_case' => $target->id]);
        $firstPage = route('alerts.index', ['resume_case' => $target->id]);

        $this->actingAs($supervisor)->get(route('alerts.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('href="'.e($caseUrl).'"', false);
        $this->get($caseUrl)->assertOk()
            ->assertSee('Back to alerts')
            ->assertSee('href="'.e($alertsUrl.'#alerts-resume').'"', false);
        $this->get($alertsUrl)->assertOk()
            ->assertViewHas('resumeOnPage', true)
            ->assertSee('id="alerts-resume" tabindex="-1"', false);

        $target->timeline->update(['date_fir_submitted' => CarbonImmutable::today()]);
        $this->get($alertsUrl)->assertOk()
            ->assertViewHas('resumeOnPage', false)
            ->assertDontSee($target->docket_no)
            ->assertSee($other->docket_no)
            ->assertSee('id="alerts-resume" tabindex="-1"', false);

        $other->timeline->update(['date_fir_submitted' => CarbonImmutable::today()]);
        $this->get($alertsUrl)->assertRedirect($firstPage.'#alerts-resume');
        $this->get($firstPage)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 1)
            ->assertSee('id="alerts-resume" tabindex="-1"', false);
    }

    public function test_case_details_only_use_valid_supervisor_alerts_context(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $investigator = User::factory()->investigator()->create();
        $case = $this->overdueCase(assignedTo: $investigator);
        $caseUrl = route('cases.show', $case);

        $this->actingAs($supervisor);
        foreach (['', '?alerts_page=0', '?alerts_page=-1', '?alerts_page=1.5', '?alerts_page=1e2', '?alerts_page=999999999999999999999', '?alerts_page%5B%5D=2', '?alerts_page=https%3A%2F%2Fexample.test'] as $query) {
            $this->get($caseUrl.$query)->assertOk()
                ->assertSee('Back to cases')
                ->assertDontSee('Back to alerts');
        }

        $this->actingAs($investigator)->get($caseUrl.'?alerts_page=2')->assertOk()
            ->assertSee('Back to cases')
            ->assertDontSee('Back to alerts');
    }

    public function test_resume_context_is_supervisor_only_and_tied_deadlines_have_stable_pagination(): void
    {
        $owner = User::factory()->investigator()->create();
        $ids = [];
        for ($i = 0; $i < 17; $i++) {
            $ids[] = $this->overdueCase(assignedTo: $owner)->id;
        }
        $this->actingAs(User::factory()->supervisor()->create());
        foreach ([1, 2] as $page) {
            $this->get(route('alerts.index', ['page' => $page]))->assertOk()
                ->assertViewHas('rows', fn ($rows) => $rows->getCollection()->pluck('case.id')->all() === array_slice($ids, ($page - 1) * 15, 15));
        }
        foreach (['0', '-1', '1.5', '999999999999999999999', ['1'], 'https://example.test'] as $invalid) {
            $this->get(route('alerts.index', ['resume_case' => $invalid]))->assertOk()
                ->assertViewHas('resumeCaseId', false)
                ->assertDontSee('id="alerts-resume"', false);
        }
        $this->get(route('alerts.index', ['page' => PHP_INT_MAX, 'resume_case' => $ids[0]]))
            ->assertRedirect(route('alerts.index', ['resume_case' => $ids[0]]).'#alerts-resume');
        $this->actingAs($owner)->get(route('alerts.index', ['resume_case' => $ids[0]]))->assertOk()
            ->assertViewHas('resumeCaseId', false)->assertDontSee('alerts_page=')
            ->assertDontSee('id="alerts-resume"', false);
    }

    public function test_urgency_and_supervisor_investigator_filters_narrow_the_triage_queue(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $first = User::factory()->investigator()->create();
        $second = User::factory()->investigator()->create();

        $overdue = $this->overdueCase(assignedTo: $first);
        $dueSoon = $this->dueSoonCase(assignedTo: $second);

        $this->actingAs($supervisor)
            ->get(route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_OVERDUE]))
            ->assertOk()
            ->assertSee($overdue->docket_no)
            ->assertDontSee($dueSoon->docket_no);

        $this->actingAs($supervisor)
            ->get(route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_DUE_SOON]))
            ->assertOk()
            ->assertSee($dueSoon->docket_no)
            ->assertDontSee($overdue->docket_no);

        $this->actingAs($supervisor)
            ->get(route('alerts.index', ['investigator_id' => $second->id]))
            ->assertOk()
            ->assertSee($dueSoon->docket_no)
            ->assertDontSee($overdue->docket_no);

        // Investigators cannot widen scope using investigator_id.
        $this->actingAs($first)
            ->get(route('alerts.index', ['investigator_id' => $second->id]))
            ->assertOk()
            ->assertSee($overdue->docket_no)
            ->assertDontSee($dueSoon->docket_no);
    }

    // ----------------------------------------------------------------- helpers

    /**
     * A case with a timeline whose only dates are the ones given here.
     *
     * Deliberately not CaseTimelineFactory: that fills every derived column, and
     * these fixtures are about one date at a time.
     */
    private function caseWithTimeline(
        User $investigator,
        int $docketedDaysAgo,
        array $dates = [],
        string $status = CaseModel::STATUS_DOCKETED,
    ): CaseModel {
        $case = CaseModel::factory()->assignedTo($investigator)->create(['status' => $status]);

        CaseTimeline::create(array_merge([
            'case_id' => $case->id,
            'date_of_docket' => CarbonImmutable::today()->subDays($docketedDaysAgo),
        ], $dates));

        return $case->load('timeline');
    }

    /**
     * Past the 30-day mark with no ROP filed.
     */
    private function overdueCase(
        ?User $assignedTo = null,
        int $docketedDaysAgo = 40,
        string $status = CaseModel::STATUS_DOCKETED,
    ): CaseModel {
        return $this->caseWithTimeline(
            $assignedTo ?? User::factory()->investigator()->create(),
            $docketedDaysAgo,
            status: $status,
        );
    }

    /**
     * Inside the warning window on the 30-day mark, not past it.
     */
    private function dueSoonCase(?User $assignedTo = null): CaseModel
    {
        return $this->caseWithTimeline(
            $assignedTo ?? User::factory()->investigator()->create(),
            CaseDeadlineService::EXTENSION_DAYS - CaseDeadlineService::WARNING_WINDOW_DAYS,
        );
    }

    /**
     * Freshly docketed, so every milestone is beyond the warning window.
     */
    private function onTrackCase(?User $assignedTo = null): CaseModel
    {
        return $this->caseWithTimeline(
            $assignedTo ?? User::factory()->investigator()->create(),
            1,
        );
    }
}
