<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorksheetStatusSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_cover_all_matching_pages_in_status_order_including_closed_and_legacy_values(): void
    {
        $owner = User::factory()->investigator()->create();
        $counts = [
            CaseModel::STATUS_DOCKETED => 3,
            CaseModel::STATUS_UNDER_INVESTIGATION => 7,
            CaseModel::STATUS_FOR_REVIEW => 2,
            CaseModel::STATUS_CLOSED => 3,
            'Legacy status' => 2,
            '123' => 1,
        ];
        foreach ($counts as $status => $count) {
            CaseModel::factory()->assignedTo($owner)->count($count)->create(['status' => (string) $status]);
        }
        CaseModel::factory()->count(4)->create(['status' => CaseModel::STATUS_DOCKETED]);
        $this->actingAs($owner);
        $expected = array_slice($counts, 0, 4, true) + [123 => 1, 'Legacy status' => 2];
        foreach ([1, 2] as $page) {
            $response = $this->get(route('reports.index', ['page' => $page]))->assertOk()
                ->assertViewHas('caseCount', 18)->assertViewHas('byStatus', fn ($byStatus) => $byStatus->sum() === 18);
            $summary = $this->summary($response->getContent());
            $this->assertSame($expected, $summary);
            $this->assertSame(18, array_sum($summary));
            $response->assertDontSee('progress-stacked')->assertDontSee('legend-dot')->assertSee('18 total');
        }
        $response = $this->get(route('reports.index', ['status' => CaseModel::STATUS_CLOSED]))->assertOk()->assertViewHas('caseCount', 3);
        $this->assertSame([
            CaseModel::STATUS_DOCKETED => 0, CaseModel::STATUS_UNDER_INVESTIGATION => 0,
            CaseModel::STATUS_FOR_REVIEW => 0, CaseModel::STATUS_CLOSED => 3,
        ], $this->summary($response->getContent()));
    }

    public function test_filtered_counts_retain_scope_and_empty_results_have_a_clear_zero_state(): void
    {
        $owner = User::factory()->investigator()->create();
        CaseModel::factory()->assignedTo($owner)->count(2)->create(['status' => CaseModel::STATUS_FOR_REVIEW]);
        CaseModel::factory()->count(5)->create(['status' => CaseModel::STATUS_FOR_REVIEW]);
        $this->actingAs($owner)->get(route('reports.index', ['status' => CaseModel::STATUS_FOR_REVIEW]))
            ->assertOk()->assertViewHas('caseCount', 2)->assertSee('2 total');
        $response = $this->get(route('reports.index', ['status' => CaseModel::STATUS_CLOSED]))->assertOk()
            ->assertViewHas('caseCount', 0)->assertSee('0 total')->assertSee('No matching cases.');
        $this->assertSame([], $this->summary($response->getContent()));
    }

    public function test_long_legacy_status_labels_remain_complete(): void
    {
        $owner = User::factory()->investigator()->create();
        $legacy = str_repeat('LegacyStatus', 20);
        CaseModel::factory()->assignedTo($owner)->create(['status' => $legacy]);
        $response = $this->actingAs($owner)->get(route('reports.index'))->assertOk()->assertSee($legacy);
        $summary = $this->summary($response->getContent());
        $this->assertSame(1, $summary[$legacy]);
        $this->assertSame(1, array_sum($summary));
    }

    private function summary(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $section = $xpath->query('//section[@aria-labelledby="worksheet-status-title"]')->item(0);
        $this->assertNotNull($section);
        $this->assertSame(1, $xpath->query('ancestor::*[@id="monitoring-records"]', $section)->length);
        $result = [];
        foreach ($xpath->query('.//dl/div', $section) as $item) {
            $label = trim($xpath->query('./dt', $item)->item(0)->textContent);
            $result[$label] = (int) str_replace(',', '', trim($xpath->query('./dd', $item)->item(0)->textContent));
        }

        return $result;
    }
}
