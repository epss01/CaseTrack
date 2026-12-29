<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class ArchitectureInvariantsTest extends TestCase
{
    public function test_every_file_path_referenced_in_codebase_maps_exists_on_disk(): void
    {
        $mapFiles = glob(base_path('docs/maps/*.md')) ?: [];
        $this->assertNotEmpty($mapFiles, 'Expected codebase maps under docs/maps/*.md.');

        $missing = [];
        $pattern = '/`((?:app|bootstrap|config|database|deployment|docs|resources|routes|tests)\/[A-Za-z0-9_.\-\/]+\.(?:php|md|js|scss|json))`/';

        foreach ($mapFiles as $mapFile) {
            $contents = file_get_contents($mapFile) ?: '';
            preg_match_all($pattern, $contents, $matches);

            foreach (array_unique($matches[1]) as $relativePath) {
                if (! is_file(base_path($relativePath))) {
                    $missing[] = basename($mapFile).': '.$relativePath;
                }
            }
        }

        $this->assertSame(
            [],
            $missing,
            "Codebase maps reference missing files. Update docs/maps/*.md when moving or deleting files:\n- ".implode("\n- ", $missing)
        );
    }

    public function test_every_script_path_in_agents_available_scripts_exists_on_disk(): void
    {
        $agentsPath = base_path('AGENTS.md');
        $this->assertFileExists($agentsPath, 'Expected AGENTS.md at the repository root.');

        $agents = file_get_contents($agentsPath) ?: '';
        $matched = preg_match('/^## Available scripts\R(.*?)(?=^## |\z)/ms', $agents, $section);
        $this->assertSame(1, $matched, 'Expected an "## Available scripts" section in AGENTS.md.');

        preg_match_all('/\b(scripts\/[A-Za-z0-9_.\-\/]+\.[A-Za-z0-9]+)\b/', $section[1], $matches);
        $scriptPaths = array_values(array_unique($matches[1]));
        $this->assertNotEmpty($scriptPaths, 'Expected at least one script path under AGENTS.md "## Available scripts".');

        $missing = [];

        foreach ($scriptPaths as $relativePath) {
            if (! is_file(base_path($relativePath))) {
                $missing[] = $relativePath;
            }
        }

        $this->assertSame(
            [],
            $missing,
            "AGENTS.md Available scripts references missing files:\n- ".implode("\n- ", $missing)
        );
    }

    public function test_every_web_controller_action_is_documented_in_feature_map(): void
    {
        $featureMap = file_get_contents(base_path('docs/maps/FEATURE_MAP.md')) ?: '';
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_starts_with($action, 'App\\Http\\Controllers\\')) {
                continue;
            }

            $shortAction = substr($action, strlen('App\\Http\\Controllers\\'));

            if (! str_contains($shortAction, '@')) {
                $shortAction .= '@__invoke';
            }

            if (! str_contains($featureMap, $shortAction)) {
                $missing[] = $shortAction.' ('.$route->uri().')';
            }
        }

        $this->assertSame(
            [],
            $missing,
            "routes/web.php defines controller actions missing from docs/maps/FEATURE_MAP.md:\n- ".implode("\n- ", $missing)
        );
    }

    public function test_every_protected_web_route_has_explicit_role_middleware(): void
    {
        $publicOrAuthAllowlist = [
            '/',
            'up',
            'login',
            'logout',
            'register',
            'password/change',
            'home',
            'storage/{path}',
        ];

        $unprotected = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (in_array($uri, $publicOrAuthAllowlist, true)) {
                continue;
            }

            $middlewares = $route->gatherMiddleware();
            $hasRoleMiddleware = false;

            foreach ($middlewares as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                    $hasRoleMiddleware = true;
                    break;
                }
            }

            if (! $hasRoleMiddleware) {
                $unprotected[] = implode('|', $route->methods()).' /'.$uri.' -> '.$route->getActionName();
            }
        }

        $this->assertSame(
            [],
            $unprotected,
            "Protected web routes must declare explicit role: middleware in routes/web.php:\n- ".implode("\n- ", $unprotected)
        );
    }

    public function test_deadline_date_math_on_timeline_columns_stays_inside_case_deadline_service(): void
    {
        $timelineColumns = '/\b(date_of_docket|date_submission_rop|extension_30_days|extension_60th_days|submission_60th_day|date_submission_60th_day_rorp|submission_120th_day|target_date_fir|date_fir_submitted|date_extension_30_days_requested|date_submission_120th_day_rop)\b/';
        $dateMath = '/\b(addDays?|subDays?|addMonths?|subMonths?|diffIn\w+|Carbon::|strtotime)\b/';
        $violations = [];

        foreach ($this->filesUnder('app', ['php']) as $file) {
            $relative = $this->relativePath($file);

            if ($relative === 'app/Services/CaseDeadlineService.php') {
                continue;
            }

            $source = $this->stripPhpComments(file_get_contents($file) ?: '');

            if (preg_match($timelineColumns, $source) && preg_match($dateMath, $source, $match)) {
                $violations[] = "{$relative} ({$match[1]})";
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Date math on case_timelines columns belongs exclusively in App\\Services\\CaseDeadlineService:\n- ".implode("\n- ", $violations)
        );
    }

    public function test_application_code_does_not_branch_on_legacy_is_staff(): void
    {
        $violations = [];

        foreach ($this->filesUnder('app', ['php']) as $file) {
            $source = $this->stripPhpComments(file_get_contents($file) ?: '');

            if (preg_match('/\bis_staff\b/', $source)) {
                $violations[] = $this->relativePath($file);
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Use role_id / hasRole() / isSupervisor() / isInvestigator() / isAdmin() instead of legacy is_staff:\n- ".implode("\n- ", $violations)
        );
    }

    public function test_schema_changes_stay_in_migrations_and_fillable_columns_exist_in_migrations(): void
    {
        $schemaViolations = [];

        foreach ($this->filesUnder('app', ['php']) as $file) {
            $source = $this->stripPhpComments(file_get_contents($file) ?: '');

            if (preg_match('/Schema::(create|table|drop|dropIfExists|rename)\b/', $source, $match)) {
                $schemaViolations[] = $this->relativePath($file)." (Schema::{$match[1]})";
            }
        }

        $this->assertSame(
            [],
            $schemaViolations,
            "Schema changes belong in database/migrations/, never in app/:\n- ".implode("\n- ", $schemaViolations)
        );

        $migrations = implode(' ', array_map(
            fn (string $path) => file_get_contents($path) ?: '',
            glob(base_path('database/migrations/*.php')) ?: []
        ));

        $fillableViolations = [];

        foreach ($this->filesUnder('app/Models', ['php']) as $file) {
            $source = file_get_contents($file) ?: '';

            if (! preg_match('/protected\s+\$fillable\s*=\s*\[(.*?)\];/s', $source, $match)) {
                continue;
            }

            preg_match_all("/'([a-z0-9_]+)'/i", $match[1], $columns);

            foreach (array_unique($columns[1]) as $column) {
                if (! str_contains($migrations, "'{$column}'")) {
                    $fillableViolations[] = $this->relativePath($file)." -> '{$column}'";
                }
            }
        }

        $this->assertSame(
            [],
            $fillableViolations,
            "Every model \$fillable column must be created by a migration under database/migrations/:\n- ".implode("\n- ", $fillableViolations)
        );
    }

    public function test_runtime_code_follows_comment_hygiene_rules(): void
    {
        $forbiddenPatterns = [
            'agent-file reference' => '/\b(?:CLAUDE\.md|AGENTS\.md|\.claude\/hooks)\b/',
            'inline shortcut marker' => '/(?:\/\/|\/\*|\*)\s*(?:TODO|FIXME|HACK|XXX|ponytail|shortcut):/i',
            'stock migration boilerplate' => '/(?:Run|Reverse) the migrations\./',
            'stock controller boilerplate' => '/Create a new controller instance\./',
            'stock layout HTML comment' => '/<!--\s*(?:CSRF Token|Left Side Of Navbar|Right Side Of Navbar|Authentication Links)\s*-->/',
            'commented-out Echo scaffold' => '/\/\/\s*window\.Echo\s*=/',
        ];

        $targets = array_merge(
            $this->filesUnder('app', ['php']),
            $this->filesUnder('routes', ['php']),
            $this->filesUnder('resources/views', ['php']),
            $this->filesUnder('resources/js', ['js']),
            $this->filesUnder('resources/sass', ['scss']),
            $this->filesUnder('database/migrations', ['php'])
        );

        $violations = [];

        foreach ($targets as $file) {
            $source = file_get_contents($file) ?: '';
            $relative = $this->relativePath($file);

            foreach ($forbiddenPatterns as $label => $pattern) {
                if (preg_match($pattern, $source)) {
                    $violations[] = "{$relative} ({$label})";
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Forbidden comment patterns found (see AGENTS.md Code comments rule and docs/KNOWN_TRADEOFFS.md):\n- ".implode("\n- ", $violations)
        );
    }

    public function test_blade_views_contain_no_inline_script_tags(): void
    {
        $violations = [];

        foreach ($this->filesUnder('resources/views', ['php']) as $file) {
            $source = file_get_contents($file) ?: '';

            if (preg_match('/<script\b/i', $source) === 1) {
                $violations[] = $this->relativePath($file);
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Inline <script> tags violate strict CSP script-src 'self'. Move scripts into resources/js/:\n- ".implode("\n- ", $violations)
        );
    }

    /**
     * @param  list<string>  $extensions
     * @return list<string>
     */
    private function filesUnder(string $relativeDir, array $extensions): array
    {
        $base = base_path($relativeDir);

        if (! is_dir($base)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base));

        /** @var SplFileInfo $entry */
        foreach ($iterator as $entry) {
            if (! $entry->isFile()) {
                continue;
            }

            if (in_array($entry->getExtension(), $extensions, true)) {
                $files[] = $entry->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function relativePath(string $absolutePath): string
    {
        $root = str_replace('\\', '/', base_path()).'/';
        $normalized = str_replace('\\', '/', $absolutePath);

        return str_starts_with($normalized, $root)
            ? substr($normalized, strlen($root))
            : $normalized;
    }

    private function stripPhpComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }
}
