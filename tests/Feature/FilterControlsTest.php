<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilterControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_panels_start_collapsed_and_default_periods_are_not_active_filters(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 7));
        $this->actingAs(User::factory()->supervisor()->create());

        foreach (['cases.index', 'reports.index', 'reports.analytics', 'reports.case-profiles'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('aria-expanded="false"', false)
                ->assertSee('aria-label="Show filters"', false)->assertDontSee('active filter');
        }
        $this->get(route('reports.analytics', ['from' => '2026-01-01', 'to' => '2026-12-07']))
            ->assertDontSee('active filter');
        $this->get(route('reports.case-profiles', ['from' => '2026-01-01', 'to' => '2026-12-07']))
            ->assertDontSee('active filter');
    }

    public function test_summary_counts_validated_filters_and_view_links_keep_parameters(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $parameters = ['search' => 'Synthetic', 'classification' => 'unknown', 'status' => 'Docketed', 'page' => 2, 'view' => 'folders'];
        $response = $this->get(route('cases.index', $parameters))->assertOk()
            ->assertSee('3 active filters')->assertSee('Search: Synthetic')->assertSee('Classification: Unknown')
            ->assertSee('aria-label="Folder view"', false)->assertSee('aria-label="List view"', false);
        $response->assertSee(route('cases.index', [
            'search' => 'Synthetic', 'page' => 2, 'classification' => 'unknown', 'status' => 'Docketed', 'view' => 'list',
        ]));

        $this->get(route('reports.index', ['status' => 'Docketed', 'page' => 2]))
            ->assertOk()->assertSee('1 active filter')->assertSee('Status: Docketed');
        $this->get(route('reports.analytics', ['from' => '2026-02-01', 'status' => 'Docketed']))
            ->assertOk()->assertSee('2 active filters')->assertSee('From: 2026-02-01');
    }

    public function test_validation_recovery_expands_panels_and_retains_old_values(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['reports.index', 'reports.analytics', 'reports.case-profiles'] as $route) {
            $this->from(route($route))->get(route($route, ['from' => '2026-12-01', 'to' => '2026-01-01']))
                ->assertRedirect(route($route))->assertSessionHasErrors('to');
            $this->get(route($route))->assertOk()->assertSee('aria-expanded="true"', false)
                ->assertSee('aria-label="Hide filters"', false)->assertSee('value="2026-12-01"', false)
                ->assertSee('value="2026-01-01"', false);
        }
        $this->from(route('cases.index'))->get(route('cases.index', ['search' => str_repeat('x', 256), 'classification' => 'unknown']))
            ->assertRedirect(route('cases.index'))->assertSessionHasErrors('search');
        $this->get(route('cases.index'))->assertSee('aria-expanded="true"', false)
            ->assertSee('value="'.str_repeat('x', 256).'"', false);
    }

    public function test_unchecked_classification_is_retained_after_invalid_search(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $filteredUrl = route('cases.index', ['classification' => 'unknown']);
        $this->from($filteredUrl)->get(route('cases.index', ['search' => str_repeat('x', 256)]))
            ->assertRedirect($filteredUrl)->assertSessionHasErrors('search');
        $response = $this->get($filteredUrl)->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $checkbox = (new \DOMXPath($dom))->query('//input[@id="classification"]')->item(0);
        $this->assertFalse($checkbox->hasAttribute('checked'));
    }
}
