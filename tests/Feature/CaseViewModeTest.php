<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseViewModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_folders_and_list_share_search_scope_and_pagination(): void
    {
        $actor = User::factory()->investigator()->create();
        $this->actingAs($actor)->get(route('cases.index'))->assertOk()->assertViewHas('view', 'folders');
        CaseModel::factory()->assignedTo($actor)->count(16)->create(['case_title' => 'Synthetic matched case']);
        $private = CaseModel::factory()->create(['case_title' => 'Private case']);
        foreach (['folders', 'list'] as $mode) {
            $response = $this->actingAs($actor)->get(route('cases.index', ['view' => $mode, 'search' => 'Synthetic']))
                ->assertOk()->assertViewHas('view', $mode)->assertDontSee($private->docket_no)
                ->assertSee('view='.$mode.'&amp;search=Synthetic&amp;page=2', false);
            $this->assertSame(16, $response->viewData('cases')->total());
            $this->assertCount(15, $response->viewData('cases'));
            $this->get(route('cases.index', ['view' => $mode, 'search' => 'Synthetic', 'page' => 2]))
                ->assertOk()->assertViewHas('view', $mode);
        }
        $this->get(route('cases.index'))->assertOk()->assertViewHas('view', 'list');
        $this->get(route('cases.index', ['view' => 'folders']))->assertSee('case-folder__icon');
        $this->get(route('cases.index', ['view' => 'invalid']))->assertSessionHasErrors('view');
    }

    public function test_empty_states_and_supervisor_folder_metadata(): void
    {
        $actor = User::factory()->investigator()->create();
        $this->actingAs($actor)->get(route('cases.index'))->assertSee('No cases available');
        $case = CaseModel::factory()->assignedTo($actor)->create(['case_title' => str_repeat('Long title ', 20)]);
        $this->actingAs(User::factory()->supervisor()->create())->get(route('cases.index'))
            ->assertOk()->assertSee($actor->full_name)->assertSee($case->case_title)->assertSee('Year grouping');
        $this->get(route('cases.index', ['search' => 'No match']))->assertSee('No cases match these filters');
        $this->actingAs(User::factory()->admin()->create())->get(route('cases.index'))->assertForbidden();
    }

    public function test_supervisor_folder_view_shows_investigator_pill_and_complexity_bars(): void
    {
        $investigator = User::factory()->investigator()->create([
            'first_name' => 'Maribel',
            'last_name' => 'Serrano',
        ]);
        $supervisor = User::factory()->supervisor()->create();
        CaseModel::factory()->assignedTo($investigator)->create([
            'complexity_weight' => 5,
            'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
        ]);

        $this->actingAs($supervisor)->get(route('cases.index', ['view' => 'folders']))
            ->assertOk()
            ->assertSee('case-folder__assignee', false)
            ->assertSee('case-folder__avatar', false)
            ->assertSee('>MS<', false)
            ->assertSee('Maribel Serrano')
            ->assertSee('weight-meter', false)
            ->assertSee('Complexity 5 of 5')
            ->assertDontSee('Complexity: 5/5');

        $this->actingAs($supervisor)->get(route('cases.index', ['view' => 'list']))
            ->assertOk()
            ->assertDontSee('case-folder__assignee', false)
            ->assertDontSee('case-folder__avatar', false)
            ->assertSee('Maribel Serrano')
            ->assertSee('weight-meter', false);

        $this->actingAs($investigator)->get(route('cases.index', ['view' => 'folders']))
            ->assertOk()
            ->assertDontSee('case-folder__assignee', false)
            ->assertDontSee('case-folder__avatar', false)
            ->assertSee('weight-meter', false)
            ->assertDontSee('Complexity: 5/5');
    }
}
