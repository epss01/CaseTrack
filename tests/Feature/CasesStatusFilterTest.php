<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CasesStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_ratified_status_filters_only_the_authorized_caseload_without_mutation_audits(): void
    {
        $owner = User::factory()->investigator()->create();
        $colleague = User::factory()->investigator()->create();
        foreach (array_keys(CaseModel::STATUS_COLOURS) as $status) {
            CaseModel::factory()->assignedTo($owner)->create(['status' => $status]);
            CaseModel::factory()->assignedTo($colleague)->create(['status' => $status]);
        }
        $auditCount = AuditLog::count();
        foreach (array_keys(CaseModel::STATUS_COLOURS) as $status) {
            $this->actingAs($owner)->get(route('cases.index', ['status' => $status]))->assertOk()
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 1
                    && $cases->first()->investigator_id === $owner->id && $cases->first()->status === $status)
                ->assertSee('Status: '.$status)->assertSee('1 active filter');
        }
        $this->get(route('cases.index', ['status' => '']))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->total() === 4);
        $this->actingAs(User::factory()->supervisor()->create())->get(route('cases.index', ['status' => CaseModel::STATUS_CLOSED]))
            ->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 2);
        $this->assertSame($auditCount, AuditLog::count());
        $this->actingAs(User::factory()->admin()->create())->get(route('cases.index', ['status' => CaseModel::STATUS_CLOSED]))
            ->assertForbidden();
    }

    public function test_status_combines_with_search_and_classification_and_survives_pagination_and_view_links(): void
    {
        $owner = User::factory()->investigator()->create();
        $matching = ['status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'is_torture_case' => null, 'case_title' => 'Synthetic matched'];
        CaseModel::factory()->assignedTo($owner)->count(16)->create($matching);
        CaseModel::factory()->create($matching);
        CaseModel::factory()->assignedTo($owner)->create(array_replace($matching, ['status' => CaseModel::STATUS_CLOSED]));
        CaseModel::factory()->assignedTo($owner)->create(array_replace($matching, ['is_torture_case' => false]));
        CaseModel::factory()->assignedTo($owner)->create(array_replace($matching, ['case_title' => 'Different title']));
        $query = ['status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'search' => 'Synthetic', 'classification' => 'unknown'];
        foreach (['folders', 'list'] as $view) {
            $response = $this->actingAs($owner)->get(route('cases.index', $query + ['view' => $view]))->assertOk()
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 16 && $cases->count() === 15)
                ->assertSee('3 active filters')->assertSee('status=Under%20investigation');
            foreach (['folders', 'list'] as $mode) {
                $response->assertSee(route('cases.index', [
                    'search' => 'Synthetic', 'classification' => 'unknown', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'view' => $mode,
                ]));
            }
            $this->get(route('cases.index', $query + ['view' => $view, 'page' => 2]))->assertOk()
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 16 && $cases->count() === 1);
            $this->get(route('cases.index', ['view' => $view]))->assertOk()->assertViewHas('statusFilter', null)
                ->assertViewHas('cases', fn ($cases) => $cases->total() === 19);
        }
    }

    public function test_unknown_classification_keeps_active_cases_before_closed_cases(): void
    {
        $owner = User::factory()->investigator()->create();
        $active = CaseModel::factory()->assignedTo($owner)->create(['status' => CaseModel::STATUS_DOCKETED, 'is_torture_case' => null, 'docket_no' => 'SYNTHETIC-001']);
        $closed = CaseModel::factory()->assignedTo($owner)->create(['status' => CaseModel::STATUS_CLOSED, 'is_torture_case' => null, 'docket_no' => 'SYNTHETIC-999']);
        $this->actingAs($owner)->get(route('cases.index', ['classification' => 'unknown']))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->pluck('id')->all() === [$active->id, $closed->id]);
        $this->get(route('cases.index', ['classification' => 'unknown', 'status' => CaseModel::STATUS_CLOSED]))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->pluck('id')->all() === [$closed->id]);
    }

    public function test_invalid_status_is_recoverable_and_valid_status_is_retained_after_other_errors(): void
    {
        $this->actingAs(User::factory()->investigator()->create());
        foreach (['Pending closure', ['Pending closure'], [['Docketed']]] as $invalid) {
            $this->from(route('cases.index'))->get(route('cases.index', ['status' => $invalid]))
                ->assertRedirect(route('cases.index'))->assertSessionHasErrors('status');
            $this->get(route('cases.index'))->assertOk()->assertSee('aria-expanded="true"', false)
                ->assertSee('id="case-status-error"', false);
        }
        $this->from(route('cases.index'))->get(route('cases.index', ['status' => CaseModel::STATUS_FOR_REVIEW, 'search' => str_repeat('x', 256)]))
            ->assertRedirect(route('cases.index'))->assertSessionHasErrors('search');
        $response = $this->get(route('cases.index'))->assertOk();
        $this->assertMatchesRegularExpression('/value="For review"[^>]*checked/s', $response->getContent());
    }
}
