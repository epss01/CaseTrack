<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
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

    public function test_supervisor_views_show_investigator_pill_and_complexity_bars(): void
    {
        $investigator = User::factory()->investigator()->create([
            'first_name' => 'Maribel',
            'last_name' => 'Serrano',
        ]);
        $supervisor = User::factory()->supervisor()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'complexity_weight' => 5,
            'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
        ]);
        CaseTimeline::create([
            'case_id' => $case->id,
            'date_of_docket' => now()->subDays(25),
        ]);

        $this->actingAs($supervisor)->get(route('cases.index', ['view' => 'folders']))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('case-folder__assignee', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('>MS<', false)
            ->assertSee('Maribel Serrano')
            ->assertSee('weight-meter', false)
            ->assertSee('Complexity 5 of 5')
            ->assertDontSee('Complexity: 5/5');

        $this->actingAs($supervisor)->get(route('cases.index', ['view' => 'list']))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertDontSee('case-folder__assignee', false)
            ->assertSee('>MS<', false)
            ->assertSee('Maribel Serrano')
            ->assertSee('weight-meter', false);

        $this->actingAs($supervisor)->get(route('alerts.index'))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('Maribel Serrano');

        $homeHtml = $this->actingAs($supervisor)->get(route('home'))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('Maribel Serrano')
            ->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count((string) $homeHtml, 'investigator-pill__avatar'));

        $this->actingAs($supervisor)->get(route('workload.index'))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('Maribel Serrano');

        $this->actingAs($supervisor)->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('Maribel Serrano');

        $this->actingAs($supervisor)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('investigator-pill', false)
            ->assertSee('investigator-pill__avatar', false)
            ->assertSee('Maribel Serrano');

        $this->actingAs($investigator)->get(route('cases.index', ['view' => 'folders']))
            ->assertOk()
            ->assertDontSee('investigator-pill', false)
            ->assertDontSee('case-folder__assignee', false)
            ->assertSee('weight-meter', false)
            ->assertDontSee('Complexity: 5/5');

        $this->actingAs($investigator)->get(route('cases.index', ['view' => 'list']))
            ->assertOk()
            ->assertDontSee('investigator-pill', false);

        $this->actingAs($investigator)->get(route('alerts.index'))
            ->assertOk()
            ->assertDontSee('investigator-pill', false);

        $this->actingAs($investigator)->get(route('home'))
            ->assertOk()
            ->assertDontSee('investigator-pill', false);
    }

    public function test_investigator_pill_unassigned_fallback_and_plain_identity_bar_heading_contrast(): void
    {
        $plainUnassigned = view('partials.investigator-pill', ['investigator' => null])->render();
        $this->assertStringContainsString('investigator-pill--unassigned', $plainUnassigned);
        $this->assertStringContainsString('Unassigned', $plainUnassigned);
        $this->assertStringNotContainsString('Investigator:', $plainUnassigned);

        $prefixedUnassigned = view('partials.investigator-pill', [
            'investigator' => null,
            'prefixLabel' => true,
        ])->render();
        $this->assertStringContainsString('Investigator:', $prefixedUnassigned);
        $this->assertStringContainsString('Unassigned', $prefixedUnassigned);

        $scss = file_get_contents(resource_path('sass/_casetrack.scss'));
        $this->assertIsString($scss);
        $this->assertStringContainsString('.identity-bar--highlighted .identity-bar__heading h1', $scss);
        $this->assertDoesNotMatchRegularExpression('/^\.identity-bar\s+h1\b/m', $scss);
    }
}
