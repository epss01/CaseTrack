---
name: CaseTrack
description: Institutional workspace for internal CHR Region VIII case management
colors:
  primary: "#1e3a5f"
  secondary: "#2c5282"
  casetrack-navy: "#1e3a5f"
  casetrack-gold: "#f5cc29"
  body-bg: "#f7f8fa"
  text: "#2d3748"
  muted: "#596579"
typography:
  body:
    fontFamily: "IBM Plex Sans, Segoe UI, sans-serif"
    fontSize: "1rem"
    lineHeight: 1.6
  headings:
    fontFamily: "IBM Plex Serif, Georgia, serif"
  mono:
    fontFamily: "IBM Plex Mono, Consolas, monospace"
rounded:
  control: "0.25rem"
  panel: "0.5rem"
---

# CaseTrack design system

## Approved institutional redesign — 11 November 2026

CaseTrack is an Operate surface for authorized internal staff. Prioritize readable
records, discoverable actions, predictable forms, and deadline meaning.

Visual references: Claude's supplied **CaseTrack-design-review.pptx**, particularly
slide 12 / PDF option 2a for authentication, and **CaseTrack institutional redesign.pdf**.
Adapt flat surfaces, restrained colour and clear hierarchy from
[SAP DESIGN.md](https://github.com/VoltAgent/awesome-design-md/blob/main/design-md/sap/DESIGN.md)
in VoltAgent's awesome-design-md collection (MIT). This is an adaptation, not SAP
branding; no proprietary SAP typeface or assets are used.

The supplied reference describes older product behavior. Current application
routes, policies and services govern. Retain four statuses (Docketed, Under
investigation, For review, Closed), direct assigned-investigator closure/reopening,
registration pending administrator approval, username authentication, and
administrator password resets. Do not introduce closure-approval queues, email
reset links, hypothetical case data or mockup-only metrics.

## Tokens and typography

Use navy #1e3a5f for chrome and primary actions, secondary blue #2c5282 for links,
canvas #f7f8fa, slate text #2d3748, and white work panels. Gold #f5cc29 is the CT
identity accent. Status colours retain the existing contrast-tested pairs:
blue #1e40af / #dbeafe (7.15:1), amber #92400e / #fef3c7 (6.4:1 — darkened from
#b45309, which measured 4.51:1 and left only a 0.01 margin against monitor gamma
variance), red #991b1b / #fee2e2 (6.8:1 — used for overdue/danger so triage pages
clearly separate overdue from due-soon amber), and slate #475569 / #e9eef5 (6.5:1).
Amber means due soon; red means overdue or danger. Soft tint badges are used
instead of Bootstrap solid `text-bg-*` fills to avoid clashing with the navy chrome.
Muted text is #596579; input boundaries are #8896a8.

Keep locally bundled IBM Plex Serif page/section headings (h1/h2, bold 700),
IBM Plex Sans subheadings (h3–h6, card headers, uppercase tracked legends/table
headers, semibold/bold) and body/control text (regular 400), and IBM Plex Mono
for docket numbers, dates, and tabular metrics, with Georgia/Segoe UI/Consolas
fallbacks. No external font requests.
Body and controls are 16px; table/supporting text is 14px; page headings 32px;
section headings 22px; subheadings 18px/15px/13px uppercase. Use tabular
numerals for tables and metrics.
Controls have 4px corners; panels 8px. Use subtle borders and flat fills without
decorative gradients or card elevation. Tables use 12px cell padding.

Source tokens live in resources/sass/_variables.scss. Shared components live in
resources/sass/_casetrack.scss, imported after Bootstrap. Reuse existing Blade
partials for icons, status/deadline badges, complexity meters and role-gated controls.

## Authentication

A dedicated guest layout uses 45% navy identity / 55% light form at 992px and
above, with a `400px` (`25rem`) sign-in form and a wider `512px` (`32rem`,
`.auth-form--wide`) registration form organized into grouped two-column fieldsets
(`Staff & office`, `Sign-in credentials`). At narrower widths, show a compact
brand header and single-column form that scrolls naturally.
Preserve password-manager autocomplete, password paste, password visibility,
remember-me, old username, actual validation/lockout messages and registration.
Explain shared-workstation remember-me use and administrator password resets.
Never show invented remaining attempts or lockout durations.

## Workspace and case workflow

Use labeled navy top navigation, gold CT mark, role-specific destinations,
a far-right initials avatar dropdown (`avatar-initials--nav`) housing full name,
role, and Logout on desktop (with inline name/role inside the collapsed menu
below `lg`), and a labeled Menu below the expanded breakpoint.
Investigators see Dashboard, Cases, Alerts and Reports; supervisors also see
Workload. Admins see Dashboard, Registrations, Accounts, Audit Log and Backup status.
Backup status is read-only. Keep capture, verified-copy and accepted-restore
outcomes separate. Show missing/stale results and operator follow-up plainly;
include no operation buttons or sensitive information.
Import remains contextual to Cases. Backend middleware and policies enforce access.

Role dashboards (`/home`) use a navy `.identity-bar--highlighted` header with
white text and contrast-safe actions above a four-tile urgency KPI strip,
followed by a YTD Analytics snapshot, a Case profiles entry card, and
role-specific panels (active urgency queue, Supervisor workload overview, or
Admin pending registrations, audit summary, and sanitized backup status).
Alerts (`/alerts`) uses a light sticky page heading (`page-heading--sticky`)
with a role pill above a four-column clickable triage KPI strip (`Overdue`,
`Due soon`, `On track`, and `Untracked`/total) and multi-select filters.
Highlight active caseload in slate, overdue in red and due soon in amber using
the existing status pairs. Keep light-outline controls within navy headers.
Use container-wide (1400px cap, responsive side padding) for tables/dashboards
and a centered container for forms. Filters retain visible labels and wrap.

Cases open as a polished folder grid (investigator initials pills, 5-bar
complexity meters, four-hue status badges) with a List toggle and a slide-over
**Case drawer** (`cases/partials/drawer.blade.php`, `drawer-show.blade.php`,
`resources/js/case-drawer.js`) supporting prev/next stepping, maximize, focus
trapping, and embedded edits. Full-page Case details use inline Details, People
and Timeline jump links. On screens 1200px and wider, place details/people
beside the timeline; stack them below.
Retain every party and timeline field, supervisor edit reasons, optimistic locking,
and dedicated assigned-investigator closure confirmation. Intake/edit use named
field groups. Do not calculate deadlines in views or browser code.

Deadline badges combine visible text with decorative SVG: circle On track,
triangle Due soon, square Overdue, check-circle Submitted. Case-status labels
remain separate from deadline states. Show the 60-day RORP deadline only for
confirmed torture cases, with a clear caveat for unknown classification. The
timeline editor records externally granted extensions separately from initial-ROP
requests and explains the prototype 90-days-from-docketing assumption. Show the
effective due date and grant status without suggesting CaseTrack approves grants.
Charts and reports preserve existing
server-calculated values and accessible textual summaries.

## Accessibility and verification

Analytics leads with a navy Clearance Rate panel and a secondary Disposition Time
panel, followed by supporting period counts. Chart.js (`resources/js/charts.js`)
renders zero-based horizontal received/resolved bars and a two-slice doughnut
chart showing resolved-during-period versus pending-at-period-end counts, with
an explicit denominator, visible count/percentage legend, and pure-CSS/SVG
no-JS fallbacks (`.ct-chart-fallback`). Exclude earlier resolutions and show an
empty message instead of a zero-total chart. Clearance Rate can exceed 100% and
must never be represented as a pie/doughnut or capped. Case profiles pairs
three Profile Overview cards with a common-axis Chart.js FIR-duration range
chart (min–max bars, median dots, cohort-average and 120-day reference lines,
plus a pure-CSS fallback) and a `By complexity (1–5)` toggle/fallback view.

Target WCAG 2.1 AA: 4.5:1 normal text, 3:1 large text/control boundaries, visible
keyboard focus, logical headings and explicit labels. Icons beside labels are
aria-hidden. Maintain native POST forms, error messages and server validation.
Keep controls at least 44px tall; preserve horizontal scrolling within table
regions rather than across the page. Reduced-motion preferences remain respected
by Bootstrap; no decorative motion is introduced.

For each UI increment, inspect real Laravel pages with synthetic records at
1440px, 1024px and 375px, including keyboard focus, validation recovery, modal
focus, zoom/reflow and role-specific navigation. Run Impeccable accessibility
checks and a separate usability review. Compare rendered pages with the approved
reference; capture implementation into Figma when available rather than treating
a disconnected mockup as proof of fidelity.

Preserve the Laravel/Blade/Bootstrap/Sass/Vite/Chart.js stack. Dark mode,
deadline previews, timeline visualizations and a framework migration are outside
this redesign. Schema, authorization, auditing, WCS and statutory arithmetic do
not change. Preserve the dedicated assigned-investigator closure action described
in [AGENTS.md](AGENTS.md#data-and-business-rules). Ordinary edits cannot cross
the `Closed` boundary.

## Approved UI refinements — December 2026

- **Typography hierarchy:** Locally bundled IBM Plex Serif (headings), IBM Plex
  Sans (subheadings/body/controls), and IBM Plex Mono (docket codes/data).
- **Toast notifications:** Bottom-right toast stack replacing page-top flash
  banners (hover/focus pauses timers, reading-speed duration 4–12s, stacked deck
  at 2+ with fan-out on hover/focus, duplicate count badge, persistent error
  toasts until dismissed, and automatic clearance above sticky form bars).
  Persistent domain notices and inline field validation remain on the page.
- **Forms & controls:** Floating labels on full-page and modal forms (date
  labels stay lifted inside the box; compact inline table inputs and file
  inputs remain standard), segmented toggle pills for torture classification
  (`Yes | No` unselected default on intake; `Unknown | Yes | No` on edit), an
  interactive 5-segment cumulative bar picker for Complexity Weight (1→5
  navy/blue tonal progression aligned with the read-only `.weight-meter`,
  unselected default on intake), pill switches for binary flags, live password
  requirement checklist + eye toggles matching backend password rules, and an
  Admin Reset Password modal.
- **Progress, navigation & filters:** Clickable sticky section progress tracker
  and sticky bottom Save bar on long case forms, 3-step stepper on Bulk Import,
  sticky header actions on list/detail screens, multi-select filter dropdowns
  with stacked removable filter chips, and a unified empty-state component with
  smooth collapse/fade replacement on dynamic lists.
