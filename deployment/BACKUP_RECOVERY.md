# CaseTrack backup and recovery procedure

## Local synthetic implementation — 29 November 2026

See [Backup implementation](BACKUP_IMPLEMENTATION.md) for the separately authorized
local workflow, safeguards, commands and current verification record. It supports
only the named disposable synthetic environment and grants no office permission.
Admin may read sanitized status and coordinate follow-up, without backup-file or
restoration privileges. The November 20 procedure below remains the office planning
reference; its CHR gates do not block the separately approved local prototype.
Historical verification statements below are not the current execution record.

The local reconciler now persists and validates encrypted replacement credentials
before the outer database transaction commits, then writes its completion receipt.
Any existing per-capture work box, credential box, receipt or quarantined-import
directory blocks another attempt. Preserve all evidence and keep the target
isolated for operator assessment; a clean restore needs explicit approval. A
receipt-write failure can occur after database changes commit, and a commit
exception can leave an uncertain outcome. Do not delete evidence or regenerate
credentials to retry. See the [failure and retry contract](BACKUP_IMPLEMENTATION.md#reconciliation-failures-and-retry).

Caught reconciliation failures retain prior monitoring outcomes and record only
the fixed failure code. Missing/corrupt trusted status is never initialized by the
catch handler. An abrupt process kill cannot publish a caught failure. Database
and files are not atomic together, and checked file synchronization does not
establish power-loss or native recovery durability.

Status: independently reviewed on 20 November 2026 (Asia/Singapore). No backup,
restore, encryption exercise or recovery timing has been executed for this document.
This is an operator runbook and an isolated synthetic drill proposal. It grants
no permission to operate on live data. Keep normal access closed until acceptance.

## Approval and prerequisites

CHR IT must approve the environment, operator/deputy, storage and key custody,
writer freeze, restore authority and maintenance window before execution. Application
Admin status does not grant operating-system or database backup access.
Use the [deployment guide](README.md) for the matching release and HTTPS checks.
Do not use this procedure to reset a database or regenerate its original APP_KEY.

| Decision | Status / required record |
| --- | --- |
| Archive meaning, retrieval and authorized access | Pending CHR; no archive feature or extra status proposed |
| Case, people, audit, security-log, export, staging and backup retention/holds | Pending CHR; no hard case deletion or disposal approved |
| Operator, deputy, schedule, failure monitoring/escalation and incident contacts | Pending named CHR owners and contact references |
| Separated storage, access controls, encryption tool/version and key custodians | Pending CHR IT; keys recoverable independently of the failed server |
| Restore approval, emergency delegation, service reopening authority | Pending named CHR authorities |
| Acceptable lost work, staffed recovery time, weekends/holidays | Pending; 24 elapsed hours / eight staffed hours and four/four are proposals, not commitments |
| Isolated synthetic drill environment and execution approval | Pending; no backup/restore execution authorized by this document |

Do not execute with unresolved prerequisites. Record server/client versions,
database identity, character set/collation, installed release SHA, PHP/runtime,
extensions and service identity. The local tools inspected on 20 November are
`mysqldump.exe` 10.19 / MariaDB 10.4.32 and `mysql.exe` 15.1 / MariaDB 10.4.32.
These observations establish option availability, not production compatibility
or security support. Use a matching, supported MariaDB client/server combination;
recheck help and rehearse on that combination before office use.

## Recovery manifest and protected evidence

For every item record source, version/identity, capture time with timezone,
size, SHA-256, encrypted destination, key-custody reference, operator and validation
result. Keep the manifest and checksums protected and authenticated through CHR's
approved storage controls. Hashes alone cannot prove authenticity. Never put
credentials, APP_KEY, party names or docket identifiers in repository evidence.

| Component | Capture and recovery requirement |
| --- | --- |
| Entire application database | All tables including soft-deleted cases, timelines, parties, audits, roles/accounts, migration history and operational tables; include views, triggers, routines and events after inventory |
| Release and assets | Exact commit/release, lockfiles, installed dependency versions and deployable files including `public/build`; exclude `public/hot` and development tooling |
| Configuration and original application key | Protected `.env`, required configuration and any previous decryption keys in effective configuration; separate recoverable secret custody; never copy development secrets |
| Persistent files | Inventory effective filesystem disks, `storage/app/private`, needed public files and any external disk; reconcile staged imports with sessions; no automatic expiry/purge |
| TLS and web service | Certificate chain, private key, CA/trust distribution references, Apache configuration/includes, DNS/service configuration and identity/ACL inventory |
| Other stores and runtime | Effective sessions/cache/queue backends and credentials, external stores, database service settings, grants/DEFINER identities and required extensions |
| Recovery evidence | Freeze/inventory/counts/integrity baseline, encryption metadata, independently retained security-change register and encrypted key-dependent synthetic probe |

Database sessions/cache/queues are defaults in `config/session.php`,
`config/cache.php` and `config/queue.php`; actual installed settings must be checked
privately by the operator. Do not print `.env` or cached configuration into logs.
Private storage defaults to `storage/app/private`; abandoned import previews can
remain there. The CHR Excel worksheet is not a database backup.

## Freeze every writer and capture a baseline

1. Record approval and freeze start. Block normal access at every application
   instance and enter Laravel maintenance mode using the matching installed release.
   Keep privileged acceptance access restricted. Do not publish a bypass secret.
2. Drain in-flight requests/imports and running transactions. Stop or suspend
   approved worker services, scheduler tasks, cron/Task Scheduler, console commands,
   deployment/migration jobs, external integrations and direct database operators.
   Record process/service identities and how each was stopped. `make:admin` and
   `users:rotate-password` are examples of console writers; discover actual names
   with the installed Artisan command list rather than assuming this list is complete.
3. Have the DBA examine active sessions/transactions and Event Scheduler work,
   confirm no unaccounted writer or DDL can run, and retain a redacted sign-off.
   `artisan down` alone and a single empty process-list snapshot are insufficient.
4. Inventory table engines, views, triggers, routines, scheduled events, DEFINER
   dependencies, foreign keys, database grants and external stores. Record exact
   row counts per table, schema/migration identity, soft-delete counts and stable
   relationship/audit baselines. Capture large counts during the approved window.
5. This logical-dump recipe requires InnoDB base tables and a sustained writer/DDL
   freeze through database and file capture. Stop if another engine, unknown writer,
   cross-database dependency or unexplained object is present. Obtain a separately
   reviewed method; do not assume `--single-transaction` covers nontransactional data.

Read-only inventory examples, for the approved database connection only:

```sql
SELECT VERSION(), DATABASE(), @@character_set_database, @@collation_database;
SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME;
SHOW FULL PROCESSLIST;
SELECT * FROM information_schema.INNODB_TRX;
SHOW GRANTS FOR CURRENT_USER;
SHOW TRIGGERS;
SHOW EVENTS;
SELECT ROUTINE_NAME, ROUTINE_TYPE, DEFINER FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE();
```

Do not put raw process-list/query text into shared evidence. DBA checks need
visibility of other sessions and routines; incomplete privileges block acceptance.
For the selected options confirm SELECT, SHOW VIEW, TRIGGER and EVENT access,
routine metadata access (including `mysql.proc` on 10.4), and privileges needed
to recreate reviewed objects on the isolated target. Do not grant broad privileges
to the application's normal account. Provision identities/grants separately;
this recipe does not dump MariaDB system databases.

## Parameterized database capture — do not run before approval

Use PowerShell 5.1+ and a new protected directory outside web roots, repositories
and shared temp folders. Before creating it, CHR IT must establish and verify
restrictive inherited ACLs for the operator and approved service identities.
The following are templates, with deliberate `REPLACE_` values that must be
resolved and checked against the approved worksheet. The development port is
not an office default. Run from an approved operator shell; no credentials in
command arguments, shell history or documentation.

```powershell
$DumpExe = 'C:/REPLACE_MARIADB/bin/mysqldump.exe'
$ClientExe = 'C:/REPLACE_MARIADB/bin/mysql.exe'
$SourceHost = 'REPLACE_SOURCE_HOST'
$SourcePort = 0 # replace with approved port
$SourceDb = 'REPLACE_SOURCE_DATABASE'
$BackupUser = 'REPLACE_BACKUP_USER'
$CaptureDir = 'C:/REPLACE_PROTECTED_STAGING/REPLACE_UNIQUE_CAPTURE_ID'
if ($SourcePort -lt 1 -or $SourcePort -gt 65535) { throw 'Set approved port' }
if (Test-Path -LiteralPath $CaptureDir) { throw 'Use a new capture directory' }
New-Item -ItemType Directory -Path $CaptureDir -ErrorAction Stop | Out-Null
$DumpFile = Join-Path $CaptureDir 'database.sql'
$DumpArgs = @('--no-defaults', '--protocol=tcp', "--host=$SourceHost",
    "--port=$SourcePort", "--user=$BackupUser", '--password',
    '--default-character-set=utf8mb4', '--single-transaction', '--quick',
    '--routines', '--events', '--triggers', '--hex-blob', '--skip-lock-tables',
    "--result-file=$DumpFile", $SourceDb)
& $DumpExe @DumpArgs
if ($LASTEXITCODE -ne 0) { throw 'Dump failed; quarantine partial capture' }
if (!(Test-Path -LiteralPath $DumpFile) -or
    (Get-Item -LiteralPath $DumpFile).Length -eq 0) { throw 'Missing/empty dump' }
Get-FileHash -LiteralPath $DumpFile -Algorithm SHA256
```

`--no-defaults` must be first and avoids hidden client option files. For a remote
connection, obtain reviewed CA/hostname-verified TLS options for the installed
client or stop; the example alone does not establish transport protection.
Do not use `--force`. A nonzero exit, warning about missing objects/privileges,
disk-space failure or unexplained inventory difference invalidates the capture.
`--result-file` avoids Windows shell SQL encoding/newline conversion; do not
replace it with a PowerShell SQL pipeline. It can leave partial output on failure.
Omitting `--databases` avoids embedding a source database creation/selection step.
Review the dump for qualified names, DEFINER and event behavior before restore.

Keep writers frozen while capturing required files and configuration into the
same manifest. Compare inventories/counts and file hashes before ending the freeze.
Do not copy a live MariaDB data directory as a substitute for this logical dump.

## Encrypt, separate and verify

Encryption tool, version, command line, recipient/key identities, protected staging
and destination are CHR approval gates. No tool is installed or silently selected.
Before execution, attach the approved tool's exact encrypt/decrypt commands and
exit-code checks to the operator worksheet and rehearse them on disposable data.
An unresolved encryption worksheet blocks capture publication and drill execution.

Encrypt the complete recovery set and sensitive manifest, including secrets and
TLS keys, using the approved authenticated encryption method. Verify tool success,
encrypted artifact size/hash, separated destination access and transfer integrity.
An authorized alternate operator must recover the decryption key through independent
custody and decrypt into a second protected isolated location. Compare every
recovered file hash against the authenticated manifest; wrong/missing keys and
tampered artifacts must fail. Do not place the only decryption key inside the
encrypted backup or on the source server. Application APP_KEY and backup encryption
keys serve different purposes and need separate recovery evidence.

Do not delete staging copies, backup generations or evidence under this procedure.
Restrict access and follow approved retention/hold decisions when supplied. A
successful dump or encrypted transfer is not proof of restoration.

## Restore to an isolated empty target — separate approval required

1. Confirm written approval, target host/port/database and absence of live data.
   Isolate network access from office services, disable outbound integrations and
   automatic jobs, and keep target Event Scheduler disabled. Use a disposable
   server with matching version/charset/collation and an empty dedicated database
   provisioned by the DBA. Confirm no shared server events or database name collision.
2. Verify all decrypted hashes and provenance before any SQL executes. Restore
   matching release/assets, configuration and original APP_KEY in protected paths.
   Adapt only approved target connection/URL settings; remove development caches
   from the target package and rebuild using the final target configuration.
   Do not run `key:generate`, migrations, demo seeders or database resets.
3. Review all dump objects and qualified database names/DEFINER identities. Provision
   required target identities/grants under DBA approval. Do not blindly edit SQL
   to bypass failures. Keep schedulers/workers disabled after import.
4. Use the native client file-source command; no SQL text pipeline or shell-built
   command string. For this template, stage the verified dump at a path containing
   only letters, digits, colon, forward slash, underscore, dot and hyphen (no spaces).

```powershell
$TargetHost = 'REPLACE_ISOLATED_TARGET_HOST'
$TargetPort = 0 # replace with approved isolated port
$TargetDb = 'REPLACE_EMPTY_TARGET_DATABASE'
$RestoreUser = 'REPLACE_RESTORE_USER'
$RestoreSql = 'C:/REPLACE_PROTECTED_RESTORE/database.sql'
if ($TargetPort -lt 1 -or $TargetPort -gt 65535) { throw 'Set approved port' }
if ($RestoreSql -notmatch '^[A-Za-z]:/[A-Za-z0-9_./-]+$' -or
    !(Test-Path -LiteralPath $RestoreSql -PathType Leaf)) { throw 'Check SQL path' }
$RestoreArgs = @('--no-defaults', '--protocol=tcp', "--host=$TargetHost",
    "--port=$TargetPort", "--user=$RestoreUser", '--password',
    '--default-character-set=utf8mb4', '--abort-source-on-error', '--skip-reconnect',
    "--database=$TargetDb",
    "--execute=source $RestoreSql")
& $ClientExe @RestoreArgs
if ($LASTEXITCODE -ne 0) { throw 'Restore failed; keep target isolated' }
```

Source/target parameter confirmation, empty-target verification and encryption
checks are mandatory manual gates; these snippets are not an automated safety
harness. Recheck native client behavior on the exact installed version. Do not
add `--binary-mode` here: it disables most client commands in noninteractive use,
including the `source` mechanism. Binary columns are dumped using `--hex-blob`.
A zero exit alone does not accept restoration: inspect errors/warnings and verify
all expected objects and data against the baseline. If import partially fails,
quarantine the target and obtain approval for a new empty isolated target; never
retry into the partial database or change the source.

## Synthetic drill checks and security reconciliation

Prepare synthetic accounts for Admin, Supervisor and two Investigators; own and
unassigned cases; a soft-deleted case; zero/multiple parties; one timeline per case;
and audit history. Capture exact IDs, relationships, counts and migration state.
No real identifiers or office exports belong in this drill.

Before capture, encrypt a random synthetic marker with Laravel's encrypter using
the source release and APP_KEY. Store the ciphertext in the protected recovery set
and its expected digest independently. On the restored release, decrypt through
Laravel and compare the marker digest without printing the key or marker. Repeat
with a deliberately wrong synthetic key in a separate probe process and require
failure. A plaintext database match or successful login does not test APP_KEY.
This probe is a proposed check, not an executed result.

Keep an independently protected security-change register outside the recovery set:

| Change time / account reference | Deactivation / role / reset / token/session event | Authorized actor and evidence | Required recovered state | Applied by / audit evidence / verified time |
| --- | --- | --- | --- | --- |
| Synthetic values only during drill | Record each post-backup change | Separate source reference | Confirm latest authorized state | Pending execution |

Exercise post-backup deactivation, role reduction and password reset on the
synthetic source and register them. On restoration, reconcile every entry using
authorized account workflows; preserve the existing account audit transactions.
Do not restore old passwords or use the register to store plaintext credentials.
Require a fresh authorized password reset where current credentials cannot be
recovered safely. Revoke restored sessions and remember tokens before reopening,
including accounts without a register entry; handle effective external session
stores too. Obtain approved operator steps for global invalidation and audit
evidence before the drill; do not silently add a recovery bypass or direct-SQL
account mutation. Missing register coverage or invalidation steps blocks reopening.

Verify old sessions/remember cookies and superseded passwords cannot authenticate,
deactivated users remain denied, and restored roles match the latest authorized
state. Invalidate/rebuild operational cache and review queued jobs under approved
steps so stale authorization, import sessions or pending jobs cannot replay work.
Do not blanket-clear stores without inventory, and do not automatically resume jobs.

| Acceptance check | Required evidence |
| --- | --- |
| Database fidelity | Exact table/object counts, IDs, relationships, soft deletes, audit history and migration baseline match; no orphan parties/timelines/audits introduced |
| Files and configuration | Manifest hashes match; required files readable only by intended identities; correct release/assets/config and key-dependent probe pass |
| Access | Investigator own-case access allowed, other Investigator denied; Supervisor office scope; Admin denied case data; account-only Admin pages available |
| Recovery workflow | Existing dedicated assigned-Investigator closure behavior preserved; no reset or archive semantics introduced |
| Security reconciliation | Every register entry resolved; old credentials/sessions/remember tokens rejected; current roles/deactivations verified |
| Operational release | Approved HTTPS/trust/runtime/header/asset checks, approved treatment of queued/staged work and no unintended external effects |

The AGENTS ordinary-form closure wording conflicts with the implemented dedicated
endpoint and wiki. This procedure preserves implementation and does not resolve
that conflict. Use [deadline acceptance](TORTURE_DEADLINE_ACCEPTANCE.md) for any
separately approved deadline-release checks; provisional CHR rules remain pending.

## Timing, failure handling and return to service

Record capture start/end, frozen consistent point, last included committed write,
incident time, recovery start, decryption/import/check/reconciliation completion,
acceptance and reopening times (with timezone). Backup age is incident time minus
the last included committed write. Record total elapsed downtime separately from
staffed recovery time, including pauses/weekends/holidays. Keep expected/actual,
operator, release, manifest reference, pass/fail, evidence and approver for each
check. No recovery target is passed until CHR approves it and measured evidence exists.

Any failed capture/hash/decryption/import/key/access/integrity/reconciliation check
keeps service closed. Stop dependent steps, preserve restricted evidence and
partial artifacts, inform the designated operator/deputy and restore approver via
the approved channel, and record the escalation. Do not overwrite the source or
the last known-good backup. Missing contacts or authority blocks execution.

Before reopening, obtain written acceptance of every required check, reconcile
post-backup case/account writes or explicitly approved lost-work handling, confirm
no unknown security changes, and approve resumption of each writer separately.
Only then may the approved operator run the matching release's `php artisan up`
and restore normal routing/workers/schedules. Record the actual reopening decision.
This document performs none of those actions. A code rollback alone cannot recover
lost historical values; follow the matching approved database/release recovery path.

## Sources and verification limits

Official syntax references checked on 20 November 2026:
[MariaDB dump](https://mariadb.com/docs/server/clients-and-utilities/backup-restore-and-import-clients/mariadb-dump),
[MariaDB client](https://mariadb.com/docs/server/clients-and-utilities/mariadb-client/mariadb-command-line-client),
and [restore guide](https://mariadb.com/docs/server/mariadb-quickstart-guides/mariadb-restore-guide).
Installed local `--help`/`--version` checks covered the options shown. No database
connection or dump/import was made. See the companion vault recovery/privacy pages
for authoritative pending CHR decisions; they remain read-only.

The independent reviewer found no remaining confirmed defects after checking
the procedure, deployment link, source configuration/account workflows, local
client help and versioned MariaDB source-error behavior. Documentation validation
checked four changed/new documents and eight local links, found no trailing
whitespace or literal APP_KEY values, and parsed both PowerShell blocks without
executing them. `git diff --check` passed. Manual inspection found only deliberate
`REPLACE_` placeholders and no supplied credentials. An initial validation attempt
failed because Python was unavailable and nested shell quoting was incorrect;
the replacement PowerShell-only validation passed. These checks establish neither
an executed recovery nor office compatibility. No application files changed, so
Laravel tests, Pint and an asset rebuild were not run for these document edits.
