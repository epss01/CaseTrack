# Backup implementation and synthetic acceptance

The user approved the local design on 29 November 2026 with eight controlling
amendments. This is a local technical implementation, not CHR policy or permission
to operate on real data. The vault remains read-only; no session log is automatic.

## Responsibilities and approved resources

Admin reads `/admin/backup-status` and coordinates operator follow-up. Active,
approved Admin role middleware controls access. Ordinary views are not audited.
The page exposes no case data/counts, SQL, manifests, paths, raw errors, keys or
operation/upload/download controls. It grants no operating-system, database,
backup-file or restoration privileges. The operator acts separately from a shell.

The supported disposable root is
`C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129`.
Named resources: `source-db`, `restore-db`, `source-app`, `restore-app`, `staging`,
`separate-copy`, `keys-primary`, `keys-recovery`, `evidence`, `status`, `failure-probes`.
Source: loopback 3318 / `casetrack_backup_source`. Restore: loopback 3319 /
`casetrack_backup_restore`. Port 8098 is reserved for optional synthetic rendering.
Existing development services/data, Windows accounts, service identities and
parent-directory permissions are outside scope. ACLs change only on new resources.
Actual process identity is recorded privately. Local operator/deputy procedures
run under one executing identity and do not establish independent human custody.

## Contents, consistency and encryption

Capture includes the whole synthetic database, migration baseline, roles/accounts,
soft-deleted cases, parties, timelines, audits and inventoried operational tables;
matching release/dependencies/assets; generated synthetic configuration and original
APP_KEY; required synthetic files and service inventory. An authenticated encrypted
manifest records every file's size and SHA-256. Git SHA alone is insufficient for a
modified checkout. Development `.env`, caches, logs, private files and SQLite data
are never copied. Source preparation alone may migrate/seed. Restore never migrates,
resets a database or regenerates APP_KEY; only approved target connections change.

No source HTTP server, worker, scheduler or integration runs during capture.
A sustained database read lock covers database and file capture. Lost heartbeat or
changed inventory invalidates capture. Non-InnoDB tables and programmable SQL
objects (views/triggers/routines/events) are refused until separately rehearsed.
The native dump alone is never described as a complete system backup.

The bundled Sodium extension is enabled per process using
`-d extension=php_sodium.dll`; global `php.ini` is unchanged. Secretstream encryption
requires its final authentication tag. Small credential/quarantine documents use
authenticated Secretbox. Application, backup-encryption and status-signing keys
are separate. Wrong keys, tampering and truncation fail closed. Archive paths
reject traversal, unsafe Windows names, links and reparse escapes. Plaintext and
partial artifacts stay restricted; failures preserve previous verified generations.

Live sensitive database columns (`cases.case_title`, `cases.incident_details`,
`cases.source_info`, party PII on `victims`/`respondents`/`complainants`,
`case_timelines.date_submitted_to`, and `audit_logs.notes`) and database sessions
are encrypted with `APP_KEY`. Loss of `APP_KEY` outside retained encrypted backups
makes those columns permanently unrecoverable; keep an independent escrow record of
`APP_KEY` alongside operator key custody. When applying the initial column-encryption
migration on an existing deployment, put the web app in maintenance mode
(`php artisan down`) and explicitly stop or pause every running queue worker,
scheduled task, or CLI writer that can modify these tables so no legacy process
writes plaintext during or after backfill. Deploy the updated release, run
`php artisan migrate`, confirm the migration and post-backfill plaintext scan
succeed, and only then resume workers/schedules and run `php artisan up`. When rotating `APP_KEY`,
place the prior key in `APP_PREVIOUS_KEYS`, run `php artisan casetrack:reencrypt --dry-run`
followed by `php artisan casetrack:reencrypt`, verify application reads, and capture
a fresh backup before removing the old key from `APP_PREVIOUS_KEYS`.

Tamper-evident `audit_logs` hash chaining uses a dedicated `CASETRACK_AUDIT_HMAC_KEY`
(required in production and decoupled from `APP_KEY` rotation). Escrow
`CASETRACK_AUDIT_HMAC_KEY` alongside `APP_KEY`, and run
`php artisan casetrack:verify-audit-chain` after backup restoration/reconciliation
and after any `APP_KEY` rotation to confirm the audit chain remains unbroken.

The local separate copy and alternate key location share one host. They demonstrate
transfer integrity and alternate-location recovery, not off-host resilience or
separate Windows identities. Office certificates/private keys, service settings,
runtime/extensions, grants/DEFINER identities and external stores need explicitly
supplied operator inventory/capture steps. Missing required components block
complete-system acceptance.

## Manual operator workflow

Use patched PHP and a protected profile based on `backup/profile.example.json`.
Never commit/print its credentials. Native clients receive credentials through
fixed protected option files, not command-line passwords. Guard checks verify
the actual executable, PID, configuration, datadir, port, database and disabled
Event Scheduler. Existing resources, collisions and nonempty restore targets fail.

```powershell
php -d extension=php_sodium.dll deployment/backup/run.php init-baseline C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/evidence/profile.json C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/evidence/approval.json
php -d extension=php_sodium.dll deployment/backup/run.php capture C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/evidence/profile.json
```

For `copy`, `restore` and `inspect`, pass the protected profile followed by the
returned capture identity. `inspect` decrypts/verifies without Laravel, application
authentication or a database. `check` manually verifies current artifacts and
publishes a fresh authenticated check; it never clears retained failures.
Restore requires an empty marked isolated target. A partial import stays isolated;
never retry into its nonempty database. No maintenance bypass is created.

After verified import, invoke the restricted reconciliation entry point:

```powershell
php -d extension=php_sodium.dll deployment/reconcile-synthetic.php C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/evidence/profile.json
```

Before Laravel boots, it verifies the marked restore and signed independent
security register tied to that capture. It records the operator and active,
approved Admin audit actor. It accepts only inventoried local filesystem and
default database session/cache/queue stores. Other stores/connections/tables are
refused, validating the existing credential service's default `sessions` assumption.

Deactivations/roles, fresh passwords, remember-token rotation, session invalidation
and account audits remain inside the service's existing nested transaction. An
outer transaction on that same connection commits only after the replacement
credential document is created exclusively, fully written, flushed, synchronized
with checked `fsync`, read back and decrypted to validate its exact account mapping.
The transaction has one attempt because external file writes cannot be retried
safely. The completion `.json` receipt is written only after that commit. The
approved recovery exception includes the actor's credentials. Fresh passwords
appear only in a protected encrypted document. Every old credential/session must
fail before acceptance.

Queue/cache data is encrypted independently before transactional quarantine;
staged imports move outside the restored private disk and remain protected.
External file changes do not share a database transaction. Unknown changes or
any failure keep service closed. Post-backup case corrections use the existing
authorized audited workflow. There is no generic SQL merge or silent lost-work
acceptance. Dedicated assigned-investigator closure remains unchanged; the older
ordinary-form wording conflict in AGENTS.md remains unresolved.

## Reconciliation failures and retry

This is a one-attempt, fail-closed operation. Before new reconciliation mutations,
all four per-capture attempt artifacts are checked:
`reconciliation-<capture>-work.box`, `reconciliation-<capture>.box`,
`reconciliation-<capture>.json`, and `quarantined-imports-<capture>`.
Any existing artifact stops the attempt. The create-new work box is the exclusive
reservation before import quarantine or database mutations; a concurrent loser
must preserve the winner's evidence.

| Failure boundary | Persisted state and next action |
| --- | --- |
| Before reservation | No reconciliation mutations. Retry is possible only if no attempt artifact exists. |
| Preparation or quarantine | Database unchanged; preserve external evidence and keep the target isolated. |
| Credential write, synchronization or validation before commit | Account, session, queued/cache work and transactional audit changes roll back. Partial or complete protected files may remain. |
| After credentials persist, before commit | A caught closure failure rolls back database changes. Retain credentials and work evidence; no completion receipt is produced. |
| Commit exception | Commit outcome may be uncertain. Keep credentials/evidence protected and the target isolated; do not infer success from a file alone. |
| Completion receipt after commit | Database changes and audits remain committed, credentials remain available, and the command reports failure. A partial receipt may remain. |

Do not delete attempt evidence, regenerate passwords, automatically resume or
retry into a partial target. The operator must assess the database and protected
files together. When necessary, obtain explicit approval for a clean isolated
restore before another attempt.

Caught failures publish only the fixed `reconciliation_failed` event through the
existing signed status merge. Prior capture, verified-copy and accepted-drill
results remain intact. A later successful `check` retains this failure; successful
account reconciliation never records an accepted drill. Missing, corrupt or
unwritable trusted status leaves the command failed and is never initialized by
error handling. Failure responses remain generic even when status publication
also fails. An abrupt process kill cannot execute this catch handler or publish
a failure; inspect retained evidence and independent monitoring in that case.

Files and the database do not share an atomic transaction. Checked file `fsync`
and readback narrow the credential-loss window; they do not prove durable directory
metadata, device-cache behavior or survival of every power loss. The automated
SQLite/filesystem regressions exercise production orchestration with a simulated
native server identity. They do not establish native MariaDB recovery, hardware
durability or CHR acceptance, and they do not rerun the full recovery drill.

## Status and independent monitoring

Protected operator-side ingestion atomically publishes signed `status/state.json`
outside both databases and the recovery set. It checks producer/environment,
identities, timestamp order and signatures; older/conflicting results cannot
replace accepted state. Identical delivery is idempotent. Missing/corrupt trusted
state fails closed; initialization requires explicit independent baseline evidence.
Capture, verified copy, accepted drill and latest retained failure stay distinct.
`init-baseline` is first-use only. A prior baseline record prevents resetting
the sequence after state loss. Restore independently retained authenticated state
under the operator's procedure; do not restart counters or treat an old backup's
status as current evidence.

Web configuration has only result/public-key paths, environment and nonsecret
contacts. Missing signature support is unavailable, never trusted. Check age over
15 minutes makes current status unconfirmed while historical outcomes remain
visible. Backup frequency is unset; no overdue threshold is invented. No scheduler,
unattended monitor, automatic notification or retention/deletion feature is added.
Use manual operator checks and independent evidence even when the UI is unavailable.
A page on a compromised host cannot independently prove recovery readiness.

Configure `BACKUP_STATUS_FILE`, `BACKUP_STATUS_PUBLIC_KEY_FILE` and
`BACKUP_STATUS_ENVIRONMENT` for the protected signed source. Contact labels use
`BACKUP_OPERATOR`, `BACKUP_DEPUTY` and `BACKUP_ESCALATION`; unset labels say
"Not assigned". No signing or decryption key belongs in web configuration.
Page ages are evaluated on a server request; reload to check again. No live
polling or unattended monitoring is provided.

## Execution and cleanup

```powershell
php -d extension=php_sodium.dll tests/Acceptance/BackupRecoveryDrill.php --execute-approved-synthetic
```

The assertion-based harness prepares only the new source, captures/encrypts/copies,
stops its server, imports the empty target, compares database/file baselines,
checks APP_KEY and alternate key recovery, and exercises restored authentication,
authorization, obsolete credentials/sessions and case/account reconciliation.
Technical acceptance requires all checks and independently retained evidence.

Cleanup is limited to created processes and verified disposable database/app/
staging/failure-probe trees after useful diagnostics are retained. Encrypted
generations, protected keys, evidence and status remain. No automatic disposal.
CHR must still supply real personnel, contacts, separated storage, service
identities, custody, frequency, retention/holds, recovery objectives and restore/
reopening authority. The 24-hour recovery-point/eight-staffed-hour recovery proposal
remains unapproved. Single-host timings are measurements, not office commitments.

## Executed verification — 30 November 2026 (Asia/Singapore)

The approved synthetic drill was accepted at **01:57:35 on 30 November 2026**
(17:57:35 UTC on 29 November). Two encrypted generations and separately verified
copies were retained. The second generation was restored with the source server
stopped. Exact table/object inventory, full records, relationships, soft deletes,
audits and migration baseline matched before intentional reconciliation.

Initial attempts exposed Windows cache-path handling, local MariaDB bootstrap
identities, a required synthetic victim field and omitted empty Blade runtime
directories. Their diagnostics were retained. The source fixture was repaired
only before its captures. The successful import was preserved through later
diagnosis; it was never overwritten, reset, migrated or given a new APP_KEY.
Required empty runtime directories were recreated without changing captured files.

The resumed acceptance checked current logins and every role boundary, latest
account roles/deactivation, and rejection of captured obsolete passwords, session
identities and remember tokens. The continuation reconstructed equivalent old
cookies from authenticated synthetic capture rows using the original key; it
created no application bypass. Fresh credentials remained encrypted. The known
post-backup case correction was applied through the assigned Investigator's
existing route and produced its EDIT audit. A forced recovery-audit failure rolled
back account changes. Queued/cache work and staged imports were quarantined.

Original APP_KEY decryption/digest and wrong APP_KEY rejection passed. Backup
wrong-key, tamper, truncation and alternate-location key recovery passed while the
primary key file was unavailable. Missing replay state and older delivery were
rejected, identical delivery was idempotent, and final artifact/report-write
failure probes left the accepted-drill field unchanged. The final evidence was
written exclusively before signed acceptance. Successful checks retained the
earlier failure entry rather than silently clearing it.

| Measured phase | Result |
| --- | --- |
| Capture, encryption and verification | 61.763 seconds |
| Decryption, import and database-fidelity verification | 254.800 seconds |
| Recovery interval through resumed acceptance | 13,083.180 seconds; includes usage-limit and diagnostic pauses |

These timings use protected Windows creation timestamps for capture/import
boundaries and elapsed time for resumed acceptance. They are not office recovery
commitments or measured CHR staffed working hours. Protected evidence is retained
under the approved root's `evidence/`; it includes the signed change register,
acceptance report, reconciliation receipts, encrypted credential/quarantine data,
diagnostics and rendered screenshots. Keep those files private.

Final application verification: **506 tests passed, 2,716 assertions**, using
PHP 8.4.27 and `php artisan test --compact --display-warnings` with a task-specific
Sodium scan directory. No warnings remained. Changed-file Pint passed for all
sixteen PHP files; `git diff --check` passed. JavaScript/Sass did not change, so no
asset rebuild was required.

Rendered verification used actual restored Laravel HTML and captured assets,
with CSRF tokens removed from the preview and all browser requests intercepted
locally. Checks at 1440, 1024 and 375 pixels found no horizontal overflow. Keyboard
navigation, visible focus, current-page labeling, one main landmark, heading order,
44px Menu control, and simulated 200% text reflow passed. Measured visible text
contrast was at least 5.35:1. Impeccable source checks found no primary findings;
static default-black advisories were checked against the rendered styles. Separate
usability review confirmed distinct outcomes, retained failure, missing ownership,
unset frequency and absence of operation controls. Physical-device zoom, spoken
screen-reader output, browser authentication/CSRF and CHR usability acceptance
were not established by this HTML-preview check. Restored authentication was
tested through Laravel's HTTP kernel in the isolated testing environment.

The named GPT-6.1 Sol reviewer completed the full review but reached its usage
limit before rechecking fixes. GPT-6.2 Sol performed the one focused recheck using
the repository reviewer instructions. Its final exclusive-write finding was fixed
with the existing `Guard::writeNew()` and exercised by the failure probes. The
later empty-runtime-directory repair, first-use-only baseline guard and cleanup/
offline checks were verified by the coordinator; no extra independent review
pass was claimed. No significant
confirmed finding remains unresolved.

Cleanup completed after verifying process, path and generation identities. Both
disposable database trees and copied applications were removed, as were plaintext
staging files and failure probes. Both encrypted generations and their verified
copies, key locations, signed status and protected evidence remain. A separately
retained operator toolkit successfully ran `check` after source and restore
applications/databases were absent. Original and final toolkit hashes are retained.
A final missing/corrupt-state probe confirmed first-use-only baseline creation
cannot reset historical counters; the identical authenticated state was restored
from independently retained evidence. No automatic deletion or retention job exists.

The vault Admin, privacy and recovery pages now predate this implementation.
They were left read-only, as required. Session logging was requested later, during publication.

At the end of that implementation phase, no commit, push, deployment, external-service
change, vault edit or session log had been made. Office use remains blocked on the
CHR decisions listed above.


## Publication verification on latest develop

Before publication, `origin/develop` was fetched and pulled with `--ff-only` into
an isolated worktree at `c23c9e8a0276c09fa980d88ea943e4bdf07ecc69`. There is no
remote branch named `deploy`; `develop` is the integration base. Only the backup
feature was transferred; unrelated working-copy changes were preserved.

The current submission middleware requires an idempotency UUID for mutations.
The drill now supplies it through the existing request contract. A completed
pre-backup edit creates a durable `submission_receipts` row, which is included in
the full database capture and checked after restore. Case reconciliation must
add exactly one new actor/case EDIT audit rather than count a historical entry.

To repeat after approved cleanup, use `--new-approved-generation` in place of
`--execute-approved-synthetic`. It requires valid prior signed status and the
recorded operator, refuses any existing source/restore app or database tree,
archives previous top-level drill evidence, and retains encrypted generations,
keys and replay state. It creates only the absent approved disposable resources.
Both bootstrap paths and operator connections require verified process identity
and `skip_name_resolve=1`; the inactive installer hostname account is skipped
only after validating the account-host allowlist.

The fresh drill was accepted at **02:48:17 on 30 November 2026** (18:48:17 UTC on
29 November). Capture took **31.916 seconds**; recovery through restored security
and audited case reconciliation took **283.989 seconds**; the whole run took
**537.094 seconds**. Exact database rows and inventory, original APP_KEY,
encryption failure probes, alternate-key recovery, current and obsolete
credentials, sessions, role boundaries and replay protections passed. The source
was stopped before restore. Three encrypted generations and verified separate
copies are retained. The single-host and office-approval limits still apply.

Current verification: **537 Laravel tests passed, 2,984 assertions**, with
PHP 8.4.27 and task-specific Sodium; no test warnings. Full-repository Pint,
**10 JavaScript tests**, frontend build (**120 modules**) and diff whitespace
checks passed. The asset build emitted existing Sass deprecation warnings.
CI explicitly enables Sodium. Pure operator tests support Linux temporary paths;
Windows environment/junction checks remain Windows-specific. The actual drill
ran on Windows, not inside CI.

Independent integration review and its focused recheck found no remaining
confirmed defect after the new-audit assertion and server-identity corrections.
The coordinator added and ran the suggested disabled-DNS guard regression check.
Prior rendered accessibility/usability evidence remains applicable to the
unchanged view; no new physical-device or CHR evaluation is claimed.

Publication cleanup removed only the verified disposable app/database trees,
plaintext staging and failure probes. All three encrypted generations, separate
copies, protected keys, status and evidence remain. The retained publication
operator toolkit passed an independent offline check after both app/database
trees were absent. No deployment or office reopening was performed.
