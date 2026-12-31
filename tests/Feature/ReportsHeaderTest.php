<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_disclosures_preserve_guidance_and_filters_follow_the_record_header(): void
    {
        $response = $this->actingAs(User::factory()->supervisor()->create())->get(route('reports.index'))->assertOk()
            ->assertSee('aria-label="About this report"', false)
            ->assertSee('Downloads include all matching cases.')
            ->assertSee('Applying…')
            ->assertSee('Review the CHR monitoring fields below, or download every matching case as an Excel workbook with one worksheet per investigator. The table is paginated; downloads include all matching cases.')
            ->assertSee('CHR Excel follows the office template, including extra rows for people and recorded submission dates. It omits CaseTrack-only fields such as case type, specific action taken, progress status, and complexity and is not a complete backup. Import reads the active worksheet only, previews new cases, and rejects existing docket numbers. The simpler CSV download includes thirteen columns covering case type, specific action taken, status, and deadlines.')
            ->assertSee('Status describes progress: Docketed means registered, Under investigation means investigation is in progress, For review means ready for review, and Closed means marked closed by the assigned investigator.')
            ->assertSee('Year grouping follows the docket date: New means this calendar year; Pending means an earlier year, even if the case is now closed. It does not describe progress.')
            ->assertSee('Filters apply to the entire report and downloads.')
            ->assertSeeInOrder(['Download CHR Excel', 'Download CSV', 'Cases in report', 'Monitoring records', 'data-filter-toggle', 'id="worksheet-filters"'], false);
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="report-about" and contains(@class,"collapse")]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="report-record-help" and contains(@class,"collapse")]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="worksheet-filters"]/ancestor::*[contains(@class,"identity-bar")]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="worksheet-filters"]/ancestor::*[@id="monitoring-records"]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-filter-toggle]/parent::div/preceding-sibling::span[contains(@class,"badge")]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-filter-toggle]')->length);
        $this->assertSame(0, $xpath->query('//details[contains(@class,"record-help")]')->length);
    }

    public function test_active_summary_and_error_recovery_stay_with_monitoring_records(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $response = $this->get(route('reports.index', ['status' => 'Docketed']))->assertOk()
            ->assertSee('1 active filter')->assertSee('Status: Docketed');
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="worksheet-filter-summary"]/ancestor::*[@id="monitoring-records"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="worksheet-filter-summary"]/ancestor::*[contains(@class,"card-header")]')->length);
        $this->from(route('reports.index'))->get(route('reports.index', ['from' => '2026-12-01', 'to' => '2026-01-01']))
            ->assertRedirect(route('reports.index'))->assertSessionHasErrors('to');
        $this->get(route('reports.index'))->assertOk()->assertSee('aria-controls="worksheet-filters" aria-expanded="true"', false)
            ->assertSee('value="2026-12-01"', false)->assertSee('value="2026-01-01"', false);
    }
}
