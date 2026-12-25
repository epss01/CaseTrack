<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Backup\BackupStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BackupStatusTest extends TestCase
{
    use RefreshDatabase;

    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function test_only_approved_active_admins_can_read_status(): void
    {
        $this->get(route('admin.backup-status'))->assertRedirect(route('login'));
        foreach (['investigator', 'supervisor'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('admin.backup-status'))->assertForbidden();
        }
        foreach ([['is_active' => false], ['registration_status' => User::REGISTRATION_PENDING], ['registration_status' => User::REGISTRATION_REJECTED]] as $state) {
            $this->actingAs(User::factory()->admin()->create($state))
                ->get(route('admin.backup-status'))->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.backup-status'))->assertOk()->assertSee('Backup status');
    }

    public function test_unconfigured_status_is_sanitized_and_reads_no_case_or_audit_data(): void
    {
        config(['backup.status_file' => null, 'backup.operator' => '<script>operator</script>']);
        $admin = User::factory()->admin()->create();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('admin.backup-status'))->assertOk()
            ->assertSee('Status unavailable')->assertSee('Recovery readiness is unconfirmed.')
            ->assertSee('Backup frequency not set')
            ->assertSee('&lt;script&gt;operator&lt;/script&gt;', false)
            ->assertDontSee('<script>operator</script>', false)
            ->assertViewHas('backup', ['state' => 'unavailable'])
            ->assertDontSee(route('cases.index'), false);
        $queries = collect(DB::getQueryLog())->pluck('query')->implode('\n');
        DB::disableQueryLog();
        $this->assertDoesNotMatchRegularExpression('/\b(cases|case_timelines|victims|respondents|complainants|audit_logs)\b/i', $queries);
    }

    public function test_capture_copy_drill_and_retained_failure_remain_separate(): void
    {
        $payload = $this->payload();
        $payload['capture'] = ['id' => str_repeat('a', 32), 'completed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 600)];
        $payload['copy'] = ['capture_id' => str_repeat('b', 32), 'verified_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 500)];
        $payload['drill'] = ['capture_id' => str_repeat('b', 32), 'accepted_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 400)];
        $payload['failure'] = ['id' => str_repeat('c', 32), 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 300), 'code' => 'copy_failed'];
        $this->configureSigned($payload);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.backup-status'))
            ->assertOk()->assertSee('Authenticated operator result')
            ->assertSee($payload['capture']['completed_at'])->assertSee($payload['copy']['verified_at'])
            ->assertSee($payload['drill']['accepted_at'])->assertSee('Copy failed')
            ->assertSee('Backup frequency not set')
            ->assertSee('does not clear a retained failure')->assertDontSee(str_repeat('a', 32))
            ->assertDontSee(str_repeat('b', 32))->assertDontSee(str_repeat('c', 32))
            ->assertDontSee($payload['result_id']);
    }

    public function test_missing_outcomes_and_stale_results_are_explicitly_unconfirmed(): void
    {
        $payload = $this->payload();
        $payload['checked_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 901);
        $this->configureSigned($payload);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.backup-status'))
            ->assertOk()->assertSee('Old result')->assertSee('current status unconfirmed')
            ->assertSee('15 minutes ago')->assertSee('No completed capture recorded')
            ->assertSee('No verified copy recorded')->assertSee('No accepted restore drill recorded')
            ->assertDontSee('Authenticated operator result');
    }

    public function test_untrusted_malformed_future_and_wrong_environment_results_fail_closed(): void
    {
        $this->requireSodium();
        $admin = User::factory()->admin()->create();
        foreach (['malformed', 'unsigned', 'future', 'wrong-environment', 'extra-field', 'unknown-failure', 'wrong-key', 'missing-file'] as $variant) {
            $payload = $this->payload();
            $envelope = $this->configureSigned($payload);
            if ($variant === 'wrong-environment') {
                config(['backup.environment' => 'another-installation']);
            } elseif ($variant === 'wrong-key') {
                file_put_contents(config('backup.public_key_file'), str_repeat('x', 32));
            } elseif ($variant === 'missing-file') {
                unlink(config('backup.status_file'));
            } elseif ($variant === 'malformed') {
                file_put_contents(config('backup.status_file'), '{private-path-and-error');
            } elseif ($variant === 'unsigned') {
                file_put_contents(config('backup.status_file'), json_encode($payload));
            } else {
                $payload = match ($variant) {
                    'future' => array_replace($payload, ['checked_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]),
                    'extra-field' => $payload + ['private' => 'sensitive-unexpected-value'],
                    default => array_replace($payload, ['failure' => ['id' => str_repeat('a', 32), 'at' => $payload['checked_at'], 'code' => 'sensitive-unexpected-value']]),
                };
                $pair = sodium_crypto_sign_keypair();
                file_put_contents(config('backup.public_key_file'), sodium_crypto_sign_publickey($pair));
                $json = json_encode($payload);
                $envelope = json_encode(['payload' => base64_encode($json), 'signature' => base64_encode(sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($pair)))]);
                file_put_contents(config('backup.status_file'), $envelope);
            }
            $this->actingAs($admin)->get(route('admin.backup-status'))->assertOk()
                ->assertViewHas('backup', ['state' => 'unavailable'])
                ->assertSee('Status unavailable')->assertDontSee('sensitive-unexpected-value')
                ->assertDontSee('private-path-and-error')->assertDontSee(config('backup.status_file'));
        }
    }

    public function test_status_routes_provide_no_backup_operations(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'backup'));
        $this->assertCount(1, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->first()->methods());
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.backup-status'))->assertStatus(405);
    }

    private function payload(): array
    {
        return [
            'version' => 1,
            'environment' => 'casetrack-synthetic-20261129',
            'producer' => 'casetrack-operator',
            'sequence' => 1,
            'result_id' => str_repeat('d', 32),
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z', time()),
            'capture' => null,
            'copy' => null,
            'drill' => null,
            'failure' => null,
        ];
    }

    private function configureSigned(array $payload): string
    {
        $this->requireSodium();
        $pair = sodium_crypto_sign_keypair();
        $status = tempnam(sys_get_temp_dir(), 'ct-status-');
        $key = tempnam(sys_get_temp_dir(), 'ct-public-');
        $this->temporaryFiles = array_merge($this->temporaryFiles, [$status, $key]);
        $envelope = BackupStatus::sign($payload, sodium_crypto_sign_secretkey($pair));
        file_put_contents($status, $envelope);
        file_put_contents($key, sodium_crypto_sign_publickey($pair));
        config(['backup.status_file' => $status, 'backup.public_key_file' => $key, 'backup.environment' => $payload['environment']]);

        return $envelope;
    }

    private function requireSodium(): void
    {
        if (! extension_loaded('sodium')) {
            $this->markTestSkipped('The optional Sodium extension is required for signed status fixtures.');
        }
    }
}
