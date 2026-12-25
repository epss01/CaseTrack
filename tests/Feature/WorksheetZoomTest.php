<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\Respondent;
use App\Models\User;
use App\Models\Victim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorksheetZoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_zoom_markup_preserves_multi_party_rows_and_native_table_semantics(): void
    {
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create(['case_title' => 'Synthetic multi-party case']);
        Victim::factory()->count(3)->create(['case_id' => $case->id]);
        Respondent::factory()->count(2)->create(['case_id' => $case->id]);
        $response = $this->actingAs($owner)->get(route('reports.index'))->assertOk()
            ->assertSeeInOrder(['Cases by status', 'data-worksheet-zoom hidden', 'Worksheet view', '100%', 'Reset', 'chr-worksheet'], false);
        foreach ($case->victims as $victim) {
            $response->assertSee($victim->name);
        }
        foreach ($case->respondents as $respondent) {
            $response->assertSee($respondent->name);
        }
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(3, $xpath->query('//*[@data-worksheet-view]//tbody/tr')->length);
        $this->assertSame(0, $xpath->query('//*[@data-worksheet-view]//tbody//*[@rowspan]')->length);
        $this->assertSame(3, $xpath->query('//*[@data-worksheet-zoom]//button[@type="button"]')->length);
        $this->assertSame(2, $xpath->query('//*[@data-worksheet-view]//thead/tr')->length);
        $this->assertSame(1, $xpath->query('//*[@data-worksheet-view]//caption')->length);
        $this->assertSame(3, $xpath->query('//*[@data-worksheet-view]//th[@scope="row"]/a')->length);
    }

    public function test_empty_and_filtered_empty_results_have_no_inactive_zoom_controls(): void
    {
        $this->actingAs(User::factory()->investigator()->create());
        $this->get(route('reports.index'))->assertOk()->assertDontSee('data-worksheet-zoom');
        $this->get(route('reports.index', ['status' => 'NoMatches']))->assertOk()->assertDontSee('data-worksheet-zoom');
    }
}
