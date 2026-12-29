#!/usr/bin/env python3
from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import subprocess
import sys
import time
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path

EXCLUDED_TOP_LEVEL_DIRS = {"tmp", "vendor", "node_modules", "storage"}
TRACKED_PHP_DIRS = (
    "app",
    "bootstrap",
    "config",
    "database",
    "deployment",
    "routes",
    "scripts",
    "tests",
)
PHP_MIN_VERSION = (8, 4, 27)
PHP_MAX_EXCLUSIVE = (8, 5, 0)
FAILURE_TAIL_LINES = 25


@dataclass
class CheckSpec:
    name: str
    command: list[str]
    skip_reason: str | None = None


@dataclass
class CheckResult:
    name: str
    status: str
    exit_code: int | None
    duration_seconds: float
    command: list[str]
    summary: str
    failure_tail: list[str]


def repo_root() -> Path:
    return Path(__file__).resolve().parent.parent


def resolve_php_binary() -> str | None:
    env_override = os.environ.get("CASETRACK_PHP", "").strip()
    if env_override:
        return env_override if Path(env_override).is_file() else shutil.which(env_override)

    if os.name == "nt":
        xampp_php = Path("C:/xampp/php/php.exe")
        if xampp_php.is_file():
            return str(xampp_php)

    return shutil.which("php")


def resolve_npm_binary() -> str | None:
    if os.name == "nt":
        return shutil.which("npm.cmd") or shutil.which("npm")
    return shutil.which("npm")


def run_capture(command: list[str], cwd: Path) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        command,
        cwd=str(cwd),
        text=True,
        capture_output=True,
        encoding="utf-8",
        errors="replace",
    )


def parse_version_tuple(raw: str) -> tuple[int, int, int] | None:
    match = re.match(r"^\s*(\d+)\.(\d+)\.(\d+)", raw)
    if not match:
        return None
    return (int(match.group(1)), int(match.group(2)), int(match.group(3)))


def read_php_version(php_bin: str, cwd: Path) -> tuple[str | None, bool, str]:
    try:
        proc = run_capture([php_bin, "-r", "echo PHP_VERSION;"], cwd)
    except OSError as error:
        return None, False, f"Failed to execute PHP binary '{php_bin}': {error}"
    if proc.returncode != 0:
        return None, False, (proc.stderr.strip() or proc.stdout.strip() or "Failed to query PHP version.")

    version_str = proc.stdout.strip()
    parsed = parse_version_tuple(version_str)
    if parsed is None:
        return version_str, False, f"Unrecognized PHP version output: {version_str}"

    ok = PHP_MIN_VERSION <= parsed < PHP_MAX_EXCLUSIVE
    if not ok:
        return (
            version_str,
            False,
            f"PHP {version_str} is outside the required 8.4.27 <= version < 8.5.0 floor.",
        )
    return version_str, True, f"PHP {version_str}"


def collect_git_snapshot(cwd: Path) -> dict[str, object]:
    git_bin = shutil.which("git")
    if not git_bin:
        return {
            "branch": None,
            "head": None,
            "dirty_count": None,
            "changed_php_files": [],
        }

    branch_proc = run_capture([git_bin, "rev-parse", "--abbrev-ref", "HEAD"], cwd)
    head_proc = run_capture([git_bin, "rev-parse", "HEAD"], cwd)
    status_proc = run_capture([git_bin, "status", "--porcelain=v1", "-z", "--untracked-files=all"], cwd)

    dirty_paths: list[str] = []
    changed_php_files: list[str] = []

    if status_proc.returncode == 0 and status_proc.stdout:
        entries = status_proc.stdout.split("\0")
        idx = 0
        while idx < len(entries):
            entry = entries[idx]
            idx += 1
            if len(entry) < 4:
                continue
            code = entry[:2]
            rel_path = entry[3:]
            # Porcelain v1 -z emits the original path as the next NUL token for renames/copies.
            if ("R" in code or "C" in code) and idx < len(entries):
                idx += 1

            normalized = rel_path.replace("\\", "/")
            top_dir = normalized.split("/", 1)[0]
            if top_dir in EXCLUDED_TOP_LEVEL_DIRS:
                continue

            dirty_paths.append(normalized)
            if normalized.endswith(".php") and (cwd / normalized).is_file():
                changed_php_files.append(normalized)

    return {
        "branch": branch_proc.stdout.strip() if branch_proc.returncode == 0 else None,
        "head": head_proc.stdout.strip() if head_proc.returncode == 0 else None,
        "dirty_count": len(dirty_paths),
        "changed_php_files": sorted(set(changed_php_files)),
    }


def build_check_plan(
    args: argparse.Namespace,
    cwd: Path,
    php_bin: str,
    npm_bin: str | None,
    changed_php_files: list[str],
) -> list[CheckSpec]:
    checks: list[CheckSpec] = []

    git_bin = shutil.which("git")
    if git_bin:
        checks.append(CheckSpec(name="git-diff-check", command=[git_bin, "diff", "--check"]))
    else:
        checks.append(CheckSpec(name="git-diff-check", command=[], skip_reason="git not found on PATH"))

    if args.build_assets:
        if npm_bin:
            checks.append(CheckSpec(name="vite-build", command=[npm_bin, "run", "build"]))
        else:
            checks.append(CheckSpec(name="vite-build", command=[], skip_reason="npm not found on PATH"))

    if args.pint_all:
        pint_targets = [d for d in TRACKED_PHP_DIRS if (cwd / d).exists()]
        if (cwd / "artisan").is_file():
            pint_targets.append("artisan")
        checks.append(CheckSpec(name="pint", command=[php_bin, "vendor/bin/pint", "--test", *pint_targets]))
    elif changed_php_files:
        checks.append(CheckSpec(name="pint", command=[php_bin, "vendor/bin/pint", "--test", *changed_php_files]))
    else:
        checks.append(
            CheckSpec(
                name="pint",
                command=[],
                skip_reason="no changed PHP files outside excluded directories (use --pint-all for full scan)",
            )
        )

    phpunit_cmd = [php_bin]
    if os.name == "nt":
        phpunit_cmd.extend(["-d", "extension=php_sodium.dll"])
    phpunit_cmd.append("vendor/bin/phpunit")
    if args.quick:
        phpunit_cmd.append("tests/Feature/ArchitectureInvariantsTest.php")
    elif args.phpunit_filter:
        phpunit_cmd.extend(["--filter", args.phpunit_filter])
    checks.append(CheckSpec(name="phpunit", command=phpunit_cmd))

    if not args.quick:
        checks.append(
            CheckSpec(
                name="phpstan",
                command=[php_bin, "vendor/bin/phpstan", "analyse", "--memory-limit=512M", "--no-progress"],
            )
        )

        if not args.skip_js:
            if npm_bin:
                checks.append(CheckSpec(name="js-tests", command=[npm_bin, "run", "test:js"]))
            else:
                checks.append(CheckSpec(name="js-tests", command=[], skip_reason="npm not found on PATH"))

    return checks


def extract_summary(name: str, returncode: int, stdout: str, stderr: str) -> str:
    combined = "\n".join(part for part in (stdout.strip(), stderr.strip()) if part)
    lines = [line.strip() for line in combined.splitlines() if line.strip()]

    if name == "phpunit":
        for line in reversed(lines):
            if line.startswith(("OK (", "Tests:", "FAILURES!", "ERRORS!")):
                return line
    elif name == "phpstan":
        for line in reversed(lines):
            if "[OK]" in line or "[ERROR]" in line:
                return line
    elif name == "pint":
        for line in reversed(lines):
            if '"result"' in line or "PASS" in line or "FAIL" in line:
                return line
    elif name == "js-tests":
        summary_parts: list[str] = []
        for line in lines:
            match = re.search(r"\b(tests|pass|fail)\s+\d+", line)
            if match:
                summary_parts.append(match.group(0))
        if summary_parts:
            return ", ".join(summary_parts)

    if returncode == 0:
        return lines[-1] if lines else "passed"
    return lines[-1] if lines else f"exited with code {returncode}"


def execute_check(spec: CheckSpec, cwd: Path, dry_run: bool) -> CheckResult:
    if spec.skip_reason is not None:
        return CheckResult(
            name=spec.name,
            status="skipped",
            exit_code=None,
            duration_seconds=0.0,
            command=spec.command,
            summary=spec.skip_reason,
            failure_tail=[],
        )

    if dry_run:
        return CheckResult(
            name=spec.name,
            status="dry-run",
            exit_code=0,
            duration_seconds=0.0,
            command=spec.command,
            summary="planned (not executed)",
            failure_tail=[],
        )

    started = time.monotonic()
    try:
        proc = run_capture(spec.command, cwd)
    except OSError as error:
        elapsed = round(time.monotonic() - started, 2)
        return CheckResult(
            name=spec.name,
            status="failed",
            exit_code=1,
            duration_seconds=elapsed,
            command=spec.command,
            summary=f"failed to execute command: {error}",
            failure_tail=[],
        )
    elapsed = round(time.monotonic() - started, 2)
    status = "passed" if proc.returncode == 0 else "failed"
    summary = extract_summary(spec.name, proc.returncode, proc.stdout, proc.stderr)

    failure_tail: list[str] = []
    if proc.returncode != 0:
        combined_lines = (proc.stdout + "\n" + proc.stderr).splitlines()
        failure_tail = [line.rstrip() for line in combined_lines if line.strip()][-FAILURE_TAIL_LINES:]

    return CheckResult(
        name=spec.name,
        status=status,
        exit_code=proc.returncode,
        duration_seconds=elapsed,
        command=spec.command,
        summary=summary,
        failure_tail=failure_tail,
    )


def format_plain(payload: dict[str, object]) -> str:
    lines: list[str] = []
    git_info = payload["git"]
    assert isinstance(git_info, dict)
    mode = payload["mode"]
    dry_run = payload["dry_run"]
    header = f"CaseTrack Local Verification ({mode}" + (", dry-run" if dry_run else "") + ")"
    lines.append(header)
    lines.append(f"Timestamp (UTC): {payload['timestamp_utc']}")
    lines.append(
        f"Checkout: branch={git_info.get('branch') or 'unknown'} "
        f"HEAD={git_info.get('head') or 'unknown'} "
        f"dirty_paths={git_info.get('dirty_count')}"
    )
    lines.append(f"Runtime: {payload['php_binary']} ({payload['php_version'] or 'unknown'})")
    lines.append("")

    results = payload["checks"]
    assert isinstance(results, list)
    for item in results:
        assert isinstance(item, dict)
        status = str(item["status"]).upper()
        duration = f"{item['duration_seconds']:.2f}s"
        lines.append(f"[{status:7}] {item['name']:15} ({duration:>6}) - {item['summary']}")
        if dry_run and item["command"]:
            lines.append(f"          cmd: {' '.join(item['command'])}")
        if item["failure_tail"]:
            lines.append("          --- output tail ---")
            for tail_line in item["failure_tail"]:
                lines.append(f"          {tail_line}")

    lines.append("")
    lines.append(f"Overall: {str(payload['overall']).upper()}")
    return "\n".join(lines)


def parse_args(argv: list[str]) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description=(
            "Run CaseTrack's local verification bundle (git diff --check, tracked Pint, "
            "PHPUnit with Windows sodium flag, Larastan, and JS tests) with structured output."
        )
    )
    parser.add_argument(
        "--quick",
        action="store_true",
        help="Run fast checks only: git diff --check, tracked Pint, and ArchitectureInvariantsTest.",
    )
    parser.add_argument(
        "--pint-all",
        action="store_true",
        help="Check all tracked PHP directories with Pint instead of only changed/dirty PHP files.",
    )
    parser.add_argument(
        "--build-assets",
        action="store_true",
        help="Run 'npm run build' before PHPUnit (useful after Sass/JS edits).",
    )
    parser.add_argument(
        "--skip-js",
        action="store_true",
        help="Skip 'npm run test:js' during a full run.",
    )
    parser.add_argument(
        "--phpunit-filter",
        metavar="PATTERN",
        help="Pass --filter PATTERN to PHPUnit (ignored when --quick is set).",
    )
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Print resolved commands and check plan without executing checks.",
    )
    parser.add_argument(
        "--json",
        action="store_true",
        help="Emit machine-readable JSON to stdout instead of plain text.",
    )
    return parser.parse_args(argv)


def main(argv: list[str]) -> int:
    args = parse_args(argv)
    cwd = repo_root()

    php_bin = resolve_php_binary()
    if not php_bin:
        sys.stderr.write("Error: PHP binary not found. Set CASETRACK_PHP or add PHP 8.4.27+ to PATH.\n")
        return 1

    if args.dry_run:
        php_version = "unchecked (dry-run)"
    else:
        php_version, php_ok, php_msg = read_php_version(php_bin, cwd)
        if not php_ok:
            sys.stderr.write(f"Error: {php_msg}\n")
            return 1

    required_bins = [cwd / "vendor/bin/phpunit", cwd / "vendor/bin/pint"]
    if not args.quick:
        required_bins.append(cwd / "vendor/bin/phpstan")
    missing_bins = [str(p.relative_to(cwd)) for p in required_bins if not p.is_file()]
    if missing_bins:
        sys.stderr.write(f"Error: Missing Composer tool(s): {', '.join(missing_bins)}. Run composer install.\n")
        return 1

    npm_bin = resolve_npm_binary()
    git_info = collect_git_snapshot(cwd)
    changed_php_files = git_info.get("changed_php_files", [])
    assert isinstance(changed_php_files, list)

    plan = build_check_plan(args, cwd, php_bin, npm_bin, changed_php_files)
    results = [execute_check(spec, cwd, args.dry_run) for spec in plan]

    any_failed = any(r.status == "failed" for r in results)
    overall = "dry-run" if args.dry_run else ("failed" if any_failed else "passed")

    payload: dict[str, object] = {
        "overall": overall,
        "mode": "quick" if args.quick else "full",
        "dry_run": args.dry_run,
        "timestamp_utc": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "php_binary": php_bin,
        "php_version": php_version,
        "git": {
            "branch": git_info["branch"],
            "head": git_info["head"],
            "dirty_count": git_info["dirty_count"],
        },
        "checks": [
            {
                "name": r.name,
                "status": r.status,
                "exit_code": r.exit_code,
                "duration_seconds": r.duration_seconds,
                "command": r.command,
                "summary": r.summary,
                "failure_tail": r.failure_tail,
            }
            for r in results
        ],
    }

    if args.json:
        sys.stdout.write(json.dumps(payload, indent=2) + "\n")
    else:
        sys.stdout.write(format_plain(payload) + "\n")

    return 1 if any_failed else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
