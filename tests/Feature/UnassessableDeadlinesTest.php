<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnassessableDeadlinesTest extends TestCase
{
    use RefreshDatabase;

    public function test_filter_matches_missing_timeline_or_docket_date_but_excludes_closed_deleted_and_assessable_cases(): void
    {
        // Exercise legacy missing-date data without relaxing the application schema.
        Schema::table('case_timelines', fn (Blueprint $table) => $table->date('date_of_docket')->nullable()->change());
        $owner = User::factory()->investigator()->create();
        $missing = $this->caseFor($owner);
        $noDocket = $this->caseFor($owner);
        $noDocket->timeline()->create(['date_of_docket' => null]);
        $closed = $this->caseFor($owner, ['status' => CaseModel::STATUS_CLOSED]);
        $deleted = $this->caseFor($owner);
        $deleted->delete();
        $unknown = $this->caseFor($owner, ['is_torture_case' => null]);
        $unknown->timeline()->create(['date_of_docket' => '2026-12-01']);
        $auditCount = AuditLog::count();

        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['/home', '/alerts'] as $url) {
            $this->get($url)->assertOk()->assertSee('2 active cases have no docket date or timeline')
                ->assertSee('1 active case with unknown classification');
        }
        $this->get(route('cases.index', ['deadlines' => 'unassessable']))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->pluck('id')->sort()->values()->all() === [$missing->id, $noDocket->id])
            ->assertDontSee($closed->docket_no)->assertDontSee($deleted->docket_no)->assertDontSee($unknown->docket_no)
            ->assertSee('Showing active cases with no docket date or timeline.');
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_filter_combines_with_search_classification_and_status_and_survives_pagination_and_view_switching(): void
    {
        $owner = User::factory()->investigator()->create();
        CaseModel::factory()->assignedTo($owner)->count(16)->create([
            'status' => CaseModel::STATUS_DOCKETED, 'is_torture_case' => null, 'case_title' => 'Synthetic match',
        ]);
        $this->caseFor($owner, ['case_title' => 'Synthetic match', 'is_torture_case' => false]);
        $this->caseFor($owner, ['case_title' => 'Different title', 'is_torture_case' => null]);
        $this->caseFor($owner, ['case_title' => 'Synthetic match', 'is_torture_case' => null, 'status' => CaseModel::STATUS_FOR_REVIEW]);
        $query = ['search' => 'Synthetic', 'classification' => 'unknown', 'status' => CaseModel::STATUS_DOCKETED, 'deadlines' => 'unassessable'];
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['folders', 'list'] as $view) {
            $response = $this->get(route('cases.index', $query + ['view' => $view]))->assertOk()
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 16 && $cases->count() === 15)
                ->assertSee('name="deadlines" value="unassessable"', false)
                ->assertSee('4 active filters')
                ->assertSee(route('cases.index', $query + ['view' => 'folders']))
                ->assertSee(route('cases.index', $query + ['view' => 'list']));
            $response->assertViewHas('cases', function ($cases) use ($query, $view) {
                parse_str(parse_url($cases->nextPageUrl(), PHP_URL_QUERY), $next);

                return $next === $query + ['view' => $view, 'page' => '2'];
            });
            $this->get(route('cases.index', $query + ['view' => $view, 'page' => 2]))->assertOk()
                ->assertViewHas('cases', fn ($cases) => $cases->count() === 1);
            $this->get(route('cases.index', $query + ['view' => $view, 'page' => 99]))->assertOk()
                ->assertSee(route('cases.index', $query + ['view' => $view, 'page' => 1]));
            $this->get(route('cases.index', ['view' => $view]))->assertOk()
                ->assertViewHas('unassessableDeadlines', false)
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 19)
                ->assertDontSee('Showing active cases with no docket date or timeline.');
        }
    }

    public function test_investigator_filter_cannot_expose_other_cases_and_admins_have_no_case_access(): void
    {
        $owner = User::factory()->investigator()->create();
        $own = $this->caseFor($owner);
        $private = $this->caseFor(User::factory()->investigator()->create());
        $this->actingAs($owner)->get(route('cases.index', ['deadlines' => 'unassessable']))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->total() === 1 && $cases->first()->is($own))
            ->assertDontSee($private->docket_no);
        $this->get(route('cases.show', [$private, 'alerts_page' => 1]))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        foreach (['/cases?deadlines=unassessable', '/alerts?resume_case='.$own->id, '/cases/'.$own->id.'?alerts_page=1'] as $url) {
            $this->get($url)->assertForbidden()->assertDontSee($own->docket_no);
        }
    }

    public function test_unknown_classification_warning_keeps_its_separate_supervisor_review_link(): void
    {
        $owner = User::factory()->investigator()->create();
        $case = $this->caseFor($owner, ['is_torture_case' => null]);
        $case->timeline()->create(['date_of_docket' => '2026-12-01']);
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['/home', '/alerts'] as $url) {
            $this->get($url)->assertOk()->assertSee('1 active case with unknown classification')
                ->assertSee(route('cases.index', ['classification' => 'unknown']))
                ->assertDontSee('View cases without assessable deadlines');
        }
        $this->actingAs($owner)->get('/home')->assertOk()->assertDontSee('Review unknown classifications');
    }

    public function test_invalid_deadline_filters_are_rejected(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['overdue', ['unassessable']] as $invalid) {
            $this->from(route('cases.index'))->get(route('cases.index', ['deadlines' => $invalid]))
                ->assertRedirect(route('cases.index'))->assertSessionHasErrors('deadlines');
        }
    }

    private function caseFor(User $owner, array $attributes = []): CaseModel
    {
        return CaseModel::factory()->assignedTo($owner)->create($attributes + [
            'status' => CaseModel::STATUS_DOCKETED, 'is_torture_case' => false,
        ]);
    }
}
