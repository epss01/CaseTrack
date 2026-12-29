<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UiEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_admin_password_reset_enforce_letters_numbers_and_symbols(): void
    {
        $role = Role::firstOrCreate(['role_name' => Role::INVESTIGATOR]);

        $this->post('/register', [
            'username' => 'weakuser',
            'first_name' => 'Weak',
            'last_name' => 'Password',
            'office_region' => 'CHR Region VIII',
            'role_id' => $role->id,
            'password' => 'allletters',
            'password_confirmation' => 'allletters',
        ])->assertSessionHasErrors('password');

        $this->post('/register', [
            'username' => 'stronguser',
            'first_name' => 'Strong',
            'last_name' => 'Password',
            'office_region' => 'CHR Region VIII',
            'role_id' => $role->id,
            'password' => 'CaseTrack#2026',
            'password_confirmation' => 'CaseTrack#2026',
        ])->assertRedirect('/login');

        $admin = User::factory()->admin()->create();
        $target = User::factory()->investigator()->create();

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.password', $target), [
                'password' => 'missingSymbol1',
                'password_confirmation' => 'missingSymbol1',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('password');

        $this->actingAs($admin)
            ->put(route('admin.users.password', $target), [
                'password' => 'Updated#2026',
                'password_confirmation' => 'Updated#2026',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue(Hash::check('Updated#2026', $target->fresh()->password));
    }

    public function test_cases_index_supports_multi_select_status_filters_and_stacked_chips(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $investigator = User::factory()->investigator()->create();

        $docketed = CaseModel::factory()->create([
            'investigator_id' => $investigator->id,
            'docket_no' => 'MULTI-001',
            'status' => CaseModel::STATUS_DOCKETED,
        ]);
        $review = CaseModel::factory()->create([
            'investigator_id' => $investigator->id,
            'docket_no' => 'MULTI-002',
            'status' => CaseModel::STATUS_FOR_REVIEW,
        ]);
        $closed = CaseModel::factory()->create([
            'investigator_id' => $investigator->id,
            'docket_no' => 'MULTI-003',
            'status' => CaseModel::STATUS_CLOSED,
        ]);

        $this->actingAs($supervisor)
            ->get(route('cases.index', ['status' => [CaseModel::STATUS_DOCKETED, CaseModel::STATUS_FOR_REVIEW]]))
            ->assertOk()
            ->assertSee($docketed->docket_no)
            ->assertSee($review->docket_no)
            ->assertDontSee($closed->docket_no)
            ->assertSee('ct-chip--summary', false);

        // Single-value URLs remain backward-compatible.
        $this->actingAs($supervisor)
            ->get(route('cases.index', ['status' => CaseModel::STATUS_CLOSED]))
            ->assertOk()
            ->assertSee($closed->docket_no)
            ->assertDontSee($docketed->docket_no);
    }

    public function test_reports_and_audit_logs_support_multi_select_filters(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $invA = User::factory()->investigator()->create(['first_name' => 'Ana', 'last_name' => 'Alpha']);
        $invB = User::factory()->investigator()->create(['first_name' => 'Ben', 'last_name' => 'Beta']);
        $invC = User::factory()->investigator()->create(['first_name' => 'Cid', 'last_name' => 'Gamma']);

        $caseA = CaseModel::factory()->create(['investigator_id' => $invA->id, 'docket_no' => 'REP-A', 'status' => CaseModel::STATUS_DOCKETED]);
        $caseB = CaseModel::factory()->create(['investigator_id' => $invB->id, 'docket_no' => 'REP-B', 'status' => CaseModel::STATUS_FOR_REVIEW]);
        $caseC = CaseModel::factory()->create(['investigator_id' => $invC->id, 'docket_no' => 'REP-C', 'status' => CaseModel::STATUS_CLOSED]);

        $this->actingAs($supervisor)
            ->get(route('reports.index', [
                'investigator_id' => [$invA->id, $invB->id],
                'status' => [CaseModel::STATUS_DOCKETED, CaseModel::STATUS_FOR_REVIEW],
            ]))
            ->assertOk()
            ->assertSee($caseA->docket_no)
            ->assertSee($caseB->docket_no)
            ->assertDontSee($caseC->docket_no);

        $admin = User::factory()->admin()->create();
        AuditLog::record($admin, null, AuditLog::ACTION_LOGIN);
        AuditLog::record($invA, null, AuditLog::ACTION_EXPORTED);
        AuditLog::record($invB, null, AuditLog::ACTION_CREATE);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', [
                'user_id' => [$admin->id, $invA->id],
                'action' => [AuditLog::ACTION_LOGIN, AuditLog::ACTION_EXPORTED],
            ]))
            ->assertOk()
            ->assertSee(AuditLog::ACTION_LOGIN)
            ->assertSee(AuditLog::ACTION_EXPORTED)
            ->assertDontSee('<code>'.AuditLog::ACTION_CREATE.'</code>', false);
    }

    public function test_flash_messages_render_in_centralized_toast_stack(): void
    {
        $investigator = User::factory()->investigator()->create();

        $this->actingAs($investigator)
            ->withSession(['status' => 'Case docketed.'])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-ct-toast-stack', false)
            ->assertSee('data-toast-type="success"', false)
            ->assertSee('Case docketed.');
    }

    public function test_alerts_list_and_calendar_support_multi_select_and_preserve_calendar_links(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $invA = User::factory()->investigator()->create(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $invB = User::factory()->investigator()->create(['first_name' => 'Ben', 'last_name' => 'Santos']);
        $invC = User::factory()->investigator()->create(['first_name' => 'Cid', 'last_name' => 'Reyes']);

        $overdue = CaseModel::factory()->create(['investigator_id' => $invA->id, 'docket_no' => 'ALR-001', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION]);
        $overdue->timeline()->create(['date_of_docket' => now()->subDays(45)->toDateString()]);

        $dueSoon = CaseModel::factory()->create(['investigator_id' => $invB->id, 'docket_no' => 'ALR-002', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION]);
        $dueSoon->timeline()->create(['date_of_docket' => now()->subDays(25)->toDateString()]);

        $other = CaseModel::factory()->create(['investigator_id' => $invC->id, 'docket_no' => 'ALR-003', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION]);
        $other->timeline()->create(['date_of_docket' => now()->subDays(45)->toDateString()]);

        $this->actingAs($supervisor)
            ->get(route('alerts.index', [
                'urgency' => ['overdue', 'due_soon'],
                'investigator_id' => [$invA->id, $invB->id],
            ]))
            ->assertOk()
            ->assertSee('ALR-001')
            ->assertSee('ALR-002')
            ->assertDontSee('ALR-003')
            ->assertSee('ct-chip--summary', false);

        // Calendar links preserve multi-selected investigator_id array.
        $calendarResponse = $this->actingAs($supervisor)
            ->get(route('alerts.index', [
                'view' => 'calendar',
                'investigator_id' => [$invA->id, $invB->id],
            ]))
            ->assertOk();
        $this->assertMatchesRegularExpression('/investigator_id(%5B|\[)0(%5D|\])='.$invA->id.'/i', $calendarResponse->getContent());

        // Investigators cannot widen visibility via investigator_id[].
        $this->actingAs($invA)
            ->get(route('alerts.index', ['investigator_id' => [$invB->id]]))
            ->assertOk()
            ->assertSee('ALR-001')
            ->assertDontSee('ALR-002');
    }

    public function test_analytics_exports_and_invalid_multi_select_arrays_behave_safely(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        $invA = User::factory()->investigator()->create();
        $invB = User::factory()->investigator()->create();

        CaseModel::factory()->create(['investigator_id' => $invA->id, 'docket_no' => 'EXP-A', 'status' => CaseModel::STATUS_DOCKETED]);
        CaseModel::factory()->create(['investigator_id' => $invB->id, 'docket_no' => 'EXP-B', 'status' => CaseModel::STATUS_FOR_REVIEW]);

        $this->actingAs($supervisor)
            ->get(route('reports.analytics', [
                'investigator_id' => [$invA->id, $invB->id],
                'status' => [CaseModel::STATUS_DOCKETED, CaseModel::STATUS_FOR_REVIEW],
            ]))
            ->assertOk()
            ->assertSee('ct-chip--summary', false);

        $csv = $this->actingAs($supervisor)
            ->get(route('reports.export', [
                'investigator_id' => [$invA->id, $invB->id],
                'status' => [CaseModel::STATUS_DOCKETED],
            ]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('EXP-A', $csv);
        $this->assertStringNotContainsString('EXP-B', $csv);

        $this->actingAs($supervisor)->from(route('reports.index'))
            ->get(route('reports.index', ['investigator_id' => [[1]]]))
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('investigator_id');

        $this->actingAs($admin)->from(route('admin.audit-logs.index'))
            ->get(route('admin.audit-logs.index', ['action' => ['NOT_A_REAL_ACTION']]))
            ->assertRedirect(route('admin.audit-logs.index'))
            ->assertSessionHasErrors('action');
    }

    public function test_admin_reset_modal_reopens_on_validation_error_and_forms_render_new_controls(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->investigator()->create();

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.password', $target), [
                '_reset_user_id' => $target->id,
                '_reset_user_name' => $target->full_name,
                'password' => 'weak',
                'password_confirmation' => 'weak',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('password');

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('data-reopen-on-load="true"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee(route('admin.users.password', $target), false);

        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'is_torture_case' => null,
            'complexity_weight' => 4,
        ]);

        $this->actingAs($investigator)
            ->get(route('cases.create'))
            ->assertOk()
            ->assertSee('data-form-progress', false)
            ->assertSee('ct-segmented', false)
            ->assertSee('data-complexity-picker', false)
            ->assertSee('data-selected-weight=""', false)
            ->assertSee('Not selected')
            ->assertSee('sticky-action-bar', false)
            ->assertSee('data-progress-required-fields="name,status,sector"', false);

        $this->actingAs($investigator)
            ->get(route('cases.edit', $case))
            ->assertOk()
            ->assertSee('ct-segmented--triple', false)
            ->assertSee('data-complexity-picker', false)
            ->assertSee('data-selected-weight="4"', false)
            ->assertSee('4 of 5')
            ->assertSee('sticky-action-bar', false);

        $this->actingAs($investigator)
            ->get(route('cases.index'))
            ->assertOk()
            ->assertSee('weight-meter__seg--4', false);

        $this->actingAs($investigator)
            ->get(route('cases.import.create'))
            ->assertOk()
            ->assertSee('ct-stepper', false)
            ->assertSee('aria-current="step"', false);
    }
}
