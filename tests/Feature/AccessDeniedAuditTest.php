<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessDeniedAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_probing_a_colleagues_case_across_every_route_403s_and_is_recorded(): void
    {
        $prober = User::factory()->investigator()->create();
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create([
            'docket_no' => 'DEMO-VIII-2026-0001',
            'status' => 'Under investigation',
        ]);
        $case->timeline()->create(['date_of_docket' => '2026-06-01']);

        $probes = [
            ['GET', "/cases/{$case->id}"],
            ['GET', "/cases/{$case->id}/edit"],
            ['GET', "/reports/cases/{$case->id}"],
            ['GET', "/cases/{$case->id}/timeline/edit"],
            ['GET', "/cases/{$case->id}/reassign"],
            ['GET', "/cases/{$case->id}/delete"],
        ];

        foreach ($probes as [$method, $uri]) {
            $this->actingAs($prober)->call($method, $uri)->assertForbidden();
        }

        $case->refresh();
        $this->assertSame($owner->id, $case->investigator_id);
        $this->assertSame('Under investigation', $case->status);

        $this->assertSame(count($probes), AuditLog::where('user_id', $prober->id)
            ->where('case_id', $case->id)
            ->where('action_performed', AuditLog::ACTION_ACCESS_DENIED)
            ->count());

        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_EDIT]);
        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_DELETE]);
        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_UPDATE]);
    }

    public function test_write_probes_against_a_colleagues_case_also_403_and_are_recorded(): void
    {
        $prober = User::factory()->investigator()->create();
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create([
            'status' => 'Under investigation',
        ]);
        $case->timeline()->create(['date_of_docket' => '2026-06-01']);

        $this->actingAs($prober)
            ->put("/cases/{$case->id}/reassign", ['investigator_id' => $prober->id, 'docket_no' => $case->docket_no])
            ->assertForbidden();

        $this->actingAs($prober)
            ->delete("/cases/{$case->id}")
            ->assertForbidden();

        $this->actingAs($prober)
            ->put(route('cases.update', $case), [
                'case_title' => $case->case_title,
                'incident_details' => $case->incident_details,
                'status' => CaseModel::STATUS_CLOSED,
                'complexity_weight' => $case->complexity_weight,
                'lock_version' => $case->lock_version,
            ])
            ->assertForbidden();

        $case->refresh();
        $this->assertSame($owner->id, $case->investigator_id);
        $this->assertNotSoftDeleted($case);
        $this->assertSame('Under investigation', $case->status);

        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_CASE_CLOSED]);

        $this->assertSame(3, AuditLog::where('user_id', $prober->id)
            ->where('case_id', $case->id)
            ->where('action_performed', AuditLog::ACTION_ACCESS_DENIED)
            ->count());
    }

    public function test_a_non_case_denial_is_recorded_with_a_null_case_id(): void
    {
        $investigator = User::factory()->investigator()->create();

        $this->actingAs($investigator)->get('/admin/users')->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $investigator->id,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_ACCESS_DENIED,
        ]);
    }

    public function test_a_guest_redirected_to_login_writes_no_denial(): void
    {
        $case = CaseModel::factory()->create();

        $this->get("/cases/{$case->id}")->assertRedirect('/login');

        $this->assertDatabaseCount('audit_logs', 0);
    }
}
