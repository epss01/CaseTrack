# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Three roles, all internal CHR Region VIII staff, no public/external users:
- **Investigator** — works their own assigned caseload only (intake, timelines, and direct closure/reopening).
- **Supervisor** — office-wide view; assigns/reassigns cases, sets performance ratings, and monitors case status without controlling closure.
- **Admin** — never touches case data; approves/rejects registrations, manages accounts (activate/deactivate, role change, password reset), and reads sanitized backup status to coordinate operator follow-up. Monitoring grants no backup-file, database or restoration privileges.

## Product Purpose

A web-based investigation case assignment, monitoring, and reporting system for a human rights commission field office. Tracks statutory legal deadlines (30/60/120-day milestones), suggests workload-balanced case assignment, and keeps an audit trail of who did what to which case. Success is an investigator/supervisor never missing a statutory deadline and always being able to reconstruct who changed what, when.

## Positioning

The Case profiles report uses retrospective K-means to help investigators and
supervisors inspect similar FIR submissions within their authorized caseload.
It uses frozen FIR-time complexity and party-count snapshots when recorded
(falling back to current records with provenance counts for pre-snapshot rows),
offers a `By complexity (1–5)` comparison/fallback view, and lets supervisors
and investigators inspect the docket records underlying each summary.

Deterministic, rule-based deadline and workload tracking — explicitly not an AI/chatbot system and not a legal decision-making tool. The two mechanisms a generic ticketing/case-management tool wouldn't have out of the box are the Workload Capacity Score (`WCS_i = Σ C_j × (2 − P_i)`, suggesting rather than assigning cases) and assigned-investigator-controlled closure with an explicit audit event for closing or reopening.

## Operating Context

Internal, non-public tool. Investigators/supervisors work from the case list and dashboard daily; timelines and status changes carry the most process weight. Admins work from `/home`, `/admin/registrations`, `/admin/users`, `/admin/audit-logs`, and read-only `/admin/backup-status`, and never open a case. Deployed on-prem style (Windows/XAMPP Apache + MariaDB 10.4 on port 3307 and XAMPP PHP 8.4.27+ for local dev, with an optional Docker Compose setup); no email-based flows (username-only auth, no password reset via email).

## Capabilities and Constraints

- Statutory deadline math (30/60/120-day) is centralized in `CaseDeadlineService`; nothing else may do date math on `case_timelines` columns (enforced by a guard hook and `tests/Feature/ArchitectureInvariantsTest.php`).
- Case status has a ratified four-value vocabulary: Docketed, Under investigation, For review, and Closed. Only the assigned investigator may move a case into or out of Closed.
- Torture classification is recorded as Yes/No/Unknown. Only confirmed torture cases receive the 60-day RORP deadline; unknown classification carries an evaluation caveat. The approved prototype assumes an externally granted +30-day extension ends 90 calendar days from docketing. CaseTrack records external grants with audit notes and does not approve them; CHR validation remains required before adoption.
- Every state-changing action on case or account data must write an `AuditLog` entry inside the same transaction; the audit trail has no diff column, so the constant name is the only record of what happened.
- Two roles enforce access at the route level (middleware) and the record level (policy); a third role (Admin) is gated by middleware only since it has no per-record decisions to make.

## Brand Commitments

Internal government case-management tool, not consumer software. The existing palette deliberately moves away from Bootstrap's stock blue ("reads consumer-web") toward a deeper navy/blue pairing, sharper contrast-tested status colors, and softer card radii than Bootstrap defaults. See `DESIGN.md` alongside `_variables.scss` and `_casetrack.scss` for the binding tokens, typography, and component rules.

## Evidence on Hand

No testimonials, case studies, marketing copy, or external proof — this is an internal tool with no persuasion surface. Do not fabricate any.

## Product Principles

1. WCS suggests; it never assigns — the supervisor always makes the final call.
2. No action on case data ships without a role/policy check and an audit log entry.
3. Deadline/date logic stays deterministic and centralized; no AI-driven or ad hoc date math.
4. Cases are soft-deleted, never hard-deleted, so the audit trail is never left dangling.
5. UI density and clarity outrank visual flourish — this is an Operate surface for people reading fast, sometimes under deadline pressure, not a persuasion surface.

## Accessibility & Inclusion

WCAG 2.1 AA is an established, actively enforced standard for this project (existing contrast-ratio math in `_variables.scss`, e.g. the amber/red status colors were deliberately darkened after measuring against gamma variance). `/impeccable audit` is the a11y source of truth (decided 2026-08-05); the `ui-ux-reviewer` subagent covers usability/consistency/workflow instead.
