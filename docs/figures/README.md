# Manuscript workflow figures

Stage 3 revision, 12 November 2026. SVG files are editable vector sources;
matching PNGs are manuscript insertion assets. `generate.py` reproduces both
using the installed Pillow library and Windows Arial fonts. No application or
database access is performed.

| Figure | Editable source | Manuscript asset |
| --- | --- | --- |
| 3.4 System context | [SVG](3-4-context.svg) | [PNG](3-4-context.png) |
| 3.5 Data flow | [SVG](3-5-data-flow.svg) | [PNG](3-5-data-flow.png) |
| 3.6 Use cases | [SVG](3-6-use-case.svg) | [PNG](3-6-use-case.png) |
| 3.7 Protected timeline save | [SVG](3-7-activity.svg) | [PNG](3-7-activity.png) |
| 3.8 Relational model | [SVG](3-8-erd.svg) | [PNG](3-8-erd.png) |

The figures describe the core case-monitoring prototype (Stage 3 workflow
diagrams 3.4–3.7 omit later read-only additions such as Admin backup-status
monitoring and Case profiles; Figure 3.8 ERD was refreshed on 29 December 2026
for current domain migrations). External extension approval is outside
CaseTrack; recording a decision is an authorized case-data change. The +90
calendar days from docket formula remains provisional. Unknown cases receive no
60-day evaluation. The ERD groups fields for readability and omits Laravel
infrastructure tables as well as the operational `submission_receipts`
idempotency table. Its identifiers follow current domain migrations: legacy
`users.is_staff` and obsolete `cases.status_before_closure` are removed,
`audit_logs.user_id` is non-nullable, `cases` includes
`complexity_defaulted_on_import`, `is_torture_case`, and `lock_version`, and
`case_timelines` includes actual-date, extension, and FIR-time profile snapshot
columns (`fir_snapshot_*`).

The dedicated assigned-Investigator closure endpoint is depicted as implemented.
The November 12 warning about conflicting ordinary-form wording is historical.
This documentation correction on 8 December 2026 aligns
[AGENTS.md](../../AGENTS.md#data-and-business-rules) with the existing dedicated
closure action. Application behavior and these figure assets are unchanged.

Regenerate from the repository root with a Python runtime containing Pillow:

```text
python docs/figures/generate.py
```

Read [current evidence and limitations](../TORTURE_DEADLINE_STATUS.md). The
figures are technical descriptions, not proof of CHR approval or acceptance.
