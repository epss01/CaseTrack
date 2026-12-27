<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaseDrawerTest extends TestCase
{
    use RefreshDatabase;

    public function test_drawer_request_returns_tabbed_case_fragment_for_authorized_users(): void
    {
        $owner = User::factory()->investigator()->create();
        $supervisor = User::factory()->supervisor()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create();

        $this->actingAs($owner)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertHeader('Vary', 'X-CaseTrack-Drawer')
            ->assertSee('id="case-drawer-fragment"', false)
            ->assertSee('role="tablist"', false)
            ->assertSee($case->docket_no)
            ->assertSee(route('cases.closure.update', $case), false)
            ->assertDontSee('<!doctype html>', false);

        $this->actingAs($supervisor)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('id="case-drawer-fragment"', false)
            ->assertSee(route('cases.reassign.edit', $case), false)
            ->assertSee(route('cases.confirm-delete', $case), false)
            ->assertDontSee(route('cases.closure.update', $case), false);
    }

    public function test_drawer_request_still_enforces_policy_and_role_boundaries(): void
    {
        $owner = User::factory()->investigator()->create();
        $other = User::factory()->investigator()->create();
        $admin = User::factory()->admin()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create();

        $this->actingAs($other)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertForbidden();

        $this->actingAs($admin)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('id="caseDrawer"', false);
    }

    public function test_unauthenticated_and_deactivated_drawer_requests_fail_closed(): void
    {
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create();

        $this->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertRedirect(route('login'));

        $this->withHeaders([
            'X-CaseTrack-Drawer' => '1',
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json, text/html;q=0.9',
        ])->put(route('cases.closure.update', $case), [
            '_submission_id' => (string) Str::uuid(),
            'lock_version' => $case->lock_version,
            'status' => CaseModel::STATUS_CLOSED,
        ])->assertUnauthorized();

        $owner->update(['is_active' => false]);
        $this->actingAs($owner)
            ->withHeader('X-CaseTrack-Drawer', '1')
            ->get(route('cases.show', $case))
            ->assertRedirect(route('login'));
    }

    public function test_drawer_mutations_return_json_validation_and_lock_conflicts_and_succeed_with_audit(): void
    {
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create([
            'status' => CaseModel::STATUS_DOCKETED,
            'is_torture_case' => false,
        ]);

        $headers = [
            'X-CaseTrack-Drawer' => '1',
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json, text/html;q=0.9',
        ];

        // Stale lock_version returns 422 JSON with lock_version error.
        $this->actingAs($owner)->withHeaders($headers)
            ->put(route('cases.update', $case), [
                '_submission_id' => (string) Str::uuid(),
                'lock_version' => $case->lock_version + 99,
                'case_title' => 'Updated title',
                'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
                'complexity_weight' => 3,
                'incident_details' => 'Updated incident narrative.',
                'is_torture_case' => '0',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lock_version');

        // Nested party validation error returns 422 JSON with dot-notated key.
        $this->actingAs($owner)->withHeaders($headers)
            ->put(route('cases.update', $case), [
                '_submission_id' => (string) Str::uuid(),
                'lock_version' => $case->lock_version,
                'case_title' => 'Updated title',
                'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
                'complexity_weight' => 3,
                'incident_details' => 'Updated incident narrative.',
                'is_torture_case' => '0',
                'victims' => [
                    ['name' => 'Victim One', 'status' => '', 'sector' => ''],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['victims.0.status', 'victims.0.sector']);

        // Valid closure update redirects back to cases.show.
        $this->actingAs($owner)->withHeaders($headers)
            ->put(route('cases.closure.update', $case), [
                '_submission_id' => (string) Str::uuid(),
                'lock_version' => $case->lock_version,
                'status' => CaseModel::STATUS_CLOSED,
            ])
            ->assertRedirect(route('cases.show', $case));

        $this->assertSame(CaseModel::STATUS_CLOSED, $case->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'case_id' => $case->id,
            'user_id' => $owner->id,
            'action_performed' => AuditLog::ACTION_CASE_CLOSED,
        ]);
    }

    public function test_standard_request_still_renders_full_case_page(): void
    {
        $owner = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($owner)->create();

        $this->actingAs($owner)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('<!doctype html>', false)
            ->assertSee('id="caseDrawer"', false)
            ->assertDontSee('id="case-drawer-fragment"', false);
    }
}
