<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeadlineCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(12, 0));
    }

    public function test_calendar_uses_authorized_active_cases_and_counts_milestones_separately(): void
    {
        $owner = User::factory()->investigator()->create();
        $other = User::factory()->investigator()->create();
        $unknown = $this->caseWithDates($owner, [
            'extension_30_days' => '2026-12-02',
            'submission_60th_day' => '2026-12-15',
            'submission_120th_day' => '2026-12-29',
        ], ['is_torture_case' => null]);
        $officeCase = $this->caseWithDates($other, ['extension_30_days' => '2026-12-08']);
        $closed = $this->caseWithDates($owner, ['extension_30_days' => '2026-12-08'], ['status' => CaseModel::STATUS_CLOSED]);
        $deleted = $this->caseWithDates($owner, ['extension_30_days' => '2026-12-08']);
        $deleted->delete();
        CaseModel::factory()->assignedTo($owner)->create(['status' => CaseModel::STATUS_DOCKETED, 'is_torture_case' => false]);
        CaseModel::factory()->assignedTo($other)->create(['status' => CaseModel::STATUS_DOCKETED, 'is_torture_case' => null]);
        Schema::table('case_timelines', fn (Blueprint $table) => $table->date('date_of_docket')->nullable()->change());
        $this->caseWithDates($owner, ['date_of_docket' => null, 'extension_30_days' => '2026-12-08']);

        $url = $this->calendarUrl('2026-12', '2026-12-29');

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertViewHasAll(['monthCount' => 2, 'trackedCount' => 1, 'overdueCount' => 1, 'unclassifiedCount' => 1, 'untrackedCount' => 2])
            ->assertViewHas('entriesByDay', fn ($days) => array_keys($days) === ['2026-12-02', '2026-12-29'])
            ->assertSee('2 outstanding milestones')
            ->assertSee($unknown->docket_no)
            ->assertSee('120th day (ROP)')
            ->assertSee('On track')
            ->assertDontSee($officeCase->docket_no)
            ->assertDontSee($closed->docket_no)
            ->assertDontSee($deleted->docket_no);
        $this->get(route('cases.show', [$officeCase, 'alerts_month' => '2026-12', 'alerts_day' => '2026-12-08']))->assertForbidden();

        $this->actingAs(User::factory()->supervisor()->create())->get($this->calendarUrl('2026-12', '2026-12-08'))->assertOk()
            ->assertViewHasAll(['monthCount' => 3, 'trackedCount' => 2, 'overdueCount' => 1, 'dueSoonCount' => 1, 'unclassifiedCount' => 2, 'untrackedCount' => 3])
            ->assertSee($officeCase->docket_no);
        $this->get($this->calendarUrl('2027-02'))->assertOk()
            ->assertViewHasAll(['monthCount' => 0, 'trackedCount' => 2, 'overdueCount' => 1])
            ->assertSee('No outstanding milestones fall in this month.')
            ->assertSee('deadlines cannot be assessed')
            ->assertSee('View cases without assessable deadlines')
            ->assertSee('Review unknown classifications');
    }

    public function test_calendar_shows_the_effective_extension_and_reevaluates_past_months_after_submission(): void
    {
        $owner = User::factory()->investigator()->create();
        $extended = $this->caseWithDates($owner, [
            'extension_30_days' => '2026-11-01',
            'date_submission_rop' => '2026-10-30',
            'submission_60th_day' => '2026-11-30',
            'extension_60th_days' => '2026-12-30',
            'submission_120th_day' => '2027-01-01',
        ], ['is_torture_case' => true]);
        $ordinary = $this->caseWithDates($owner, ['extension_30_days' => '2026-11-30', 'submission_120th_day' => '2027-02-01']);

        $this->actingAs($owner)->get($this->calendarUrl('2026-11', '2026-11-30'))->assertOk()
            ->assertViewHas('monthCount', 1)
            ->assertSee($ordinary->docket_no)
            ->assertDontSee($extended->docket_no);
        $this->get($this->calendarUrl('2026-12', '2026-12-30'))->assertOk()
            ->assertViewHas('monthCount', 1)
            ->assertViewHas('entriesByDay', fn ($days) => array_keys($days) === ['2026-12-30']
                && count($days['2026-12-30']) === 1
                && $days['2026-12-30'][0]['case']->is($extended))
            ->assertSee('RORP deadline (external extension recorded)');
        $this->get($this->calendarUrl('2027-01', '2027-01-01'))->assertOk()
            ->assertViewHas('monthCount', 1)
            ->assertSee($extended->docket_no);

        $ordinary->timeline->update(['date_submission_rop' => '2026-12-07']);
        $extended->timeline->update(['date_submission_60th_day_rorp' => '2026-12-08']);
        $this->get($this->calendarUrl('2026-11', '2026-11-30'))->assertOk()
            ->assertViewHas('monthCount', 0)
            ->assertSee('No outstanding milestones fall on this day.');
        $this->get($this->calendarUrl('2026-12', '2026-12-30'))->assertOk()->assertViewHas('monthCount', 0);

        $extended->timeline->update(['date_submission_60th_day_rorp' => null, 'date_fir_submitted' => '2026-12-08']);
        $this->get($this->calendarUrl('2026-12'))->assertOk()->assertViewHas('monthCount', 0);
        $this->get($this->calendarUrl('2027-01'))->assertOk()->assertViewHas('monthCount', 0);
    }

    public function test_calendar_contains_every_entry_for_a_crowded_day_regardless_of_list_pagination(): void
    {
        $owner = User::factory()->investigator()->create();
        $cases = collect(range(1, 17))->map(fn () => $this->caseWithDates($owner, ['extension_30_days' => '2026-12-06']));

        $this->actingAs($owner)->get(route('alerts.index'))->assertOk()
            ->assertSee('Needs attention')
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 15 && $rows->total() === 17)
            ->assertDontSee($cases->last()->docket_no);
        $this->get(route('alerts.index', ['view' => 'list', 'page' => 2]))->assertOk()
            ->assertSee($cases->last()->docket_no);

        $response = $this->get($this->calendarUrl('2026-12', '2026-12-06').'&page=2')->assertOk()
            ->assertViewHasAll(['monthCount' => 17, 'trackedCount' => 17])
            ->assertSee('17 outstanding milestones');

        foreach ($cases as $case) {
            $response->assertSee('href="'.e(route('cases.show', [$case, 'alerts_month' => '2026-12', 'alerts_day' => '2026-12-06'])).'"', false);
        }
    }

    public function test_both_case_handling_roles_can_return_to_the_same_day_even_after_it_becomes_empty(): void
    {
        $owner = User::factory()->investigator()->create();
        $supervisor = User::factory()->supervisor()->create();
        $case = $this->caseWithDates($owner, ['extension_30_days' => '2027-01-20']);
        $url = $this->calendarUrl('2027-01', '2027-01-20');
        $caseUrl = route('cases.show', [$case, 'alerts_month' => '2027-01', 'alerts_day' => '2027-01-20']);

        foreach ([$owner, $supervisor] as $actor) {
            $this->actingAs($actor)->get($url)->assertOk()->assertSee('href="'.e($caseUrl).'"', false);
            $this->get($caseUrl)->assertOk()->assertSee('Back to alerts')->assertSee('href="'.e($url.'#alerts-day').'"', false);
        }

        $case->timeline->update(['date_fir_submitted' => '2026-12-08']);

        foreach ([$owner, $supervisor] as $actor) {
            $this->actingAs($actor)->get($url)->assertOk()
                ->assertSee('Wednesday, 20 January 2027')
                ->assertSee('aria-current="date"', false)
                ->assertSee('No outstanding milestones fall on this day.');
        }
    }

    public function test_calendar_validates_query_dates_and_navigation_crosses_the_year_boundary(): void
    {
        $this->actingAs(User::factory()->investigator()->create());

        $this->get($this->calendarUrl())->assertOk()
            ->assertSee('December 2026')->assertSee('Tuesday, 8 December 2026')
            ->assertSee('href="'.e($this->calendarUrl('2027-01').'#alerts-calendar').'"', false);
        $this->get($this->calendarUrl('2027-01'))->assertOk()
            ->assertSee('January 2027')
            ->assertSee('href="'.e($this->calendarUrl('2026-12').'#alerts-calendar').'"', false)
            ->assertSee('href="'.e($this->calendarUrl('2026-12', '2026-12-08').'#alerts-day').'"', false);
        $this->get($this->calendarUrl('2028-02', '2028-02-29'))->assertOk()->assertSee('Tuesday, 29 February 2028');

        foreach (['2026-13', '2026-2', '0000-12', 'https://example.test', ['2027-01']] as $invalidMonth) {
            $this->get($this->calendarUrl($invalidMonth))->assertOk()->assertSee('December 2026');
        }
        foreach (['2026-12-32', '2026-12-00', '2026-11-30', '2026-12-1', ['2026-12-03']] as $invalidDay) {
            $this->get($this->calendarUrl('2026-12', $invalidDay))->assertOk()->assertSee('Tuesday, 8 December 2026');
        }
        $this->get($this->calendarUrl('2027-02', '2027-02-29'))->assertOk()->assertViewHas('selectedDay', null);
        $this->get($this->calendarUrl('0001-01'))->assertOk()->assertDontSee('>Previous</a>', false);
        $this->get($this->calendarUrl('9999-12'))->assertOk()->assertDontSee('>Next</a>', false);
        foreach (['unknown', ['calendar']] as $invalidView) {
            $this->get(route('alerts.index', ['view' => $invalidView]))->assertOk()->assertSee('Needs attention');
        }

        $case = CaseModel::factory()->assignedTo(auth()->user())->create();
        foreach ([['2027-02', '2027-02-29'], ['2026-12', '2027-01-01'], [['2027-01'], '2027-01-01'], ['2027-01', ['2027-01-01']]] as [$month, $day]) {
            $this->get(route('cases.show', [$case, 'alerts_month' => $month, 'alerts_day' => $day]))->assertOk()
                ->assertSee('Back to cases')->assertDontSee('Back to alerts');
        }
    }

    private function calendarUrl(mixed $month = null, mixed $day = null): string
    {
        return route('alerts.index', ['view' => 'calendar', 'month' => $month, 'day' => $day]);
    }

    private function caseWithDates(User $owner, array $dates, array $attributes = []): CaseModel
    {
        $case = CaseModel::factory()->assignedTo($owner)->create($attributes + [
            'status' => CaseModel::STATUS_DOCKETED,
            'is_torture_case' => false,
        ]);
        CaseTimeline::create($dates + ['case_id' => $case->id, 'date_of_docket' => '2026-10-01']);

        return $case;
    }
}
