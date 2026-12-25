# Contributing to CaseTrack

## Branching strategy

- **`main`** — deployment-ready checkpoints only. Advances only via an explicit, approved
  promotion from `develop`, tied to a specific milestone (adviser review, submission). Every
  promotion strips dev/AI-tooling files (`AGENTS.md`, `CLAUDE.md`, `.claude/`,
  `.codex/`, `.agents/`, `.impeccable/`) so `main` never carries
  anything but the deployable app. Tagged at each checkpoint (e.g. `v0.1-adviser-review`).
- **`develop`** — the working trunk. Always green. Carries dev tooling (`AGENTS.md`,
  `CLAUDE.md`, `.claude/`, `.codex/`, `.agents/`, `.impeccable/`) for the team.
- **`feature/*`** — one topic per branch, cut from `develop`, merged back with `--no-ff`
  (never squashed, never fast-forwarded) so the branch's own commits survive as a
  distinguishable unit in history.

### Day to day

```bash
git checkout develop && git pull
git checkout -b feature/my-thing
# ... commits ...
git checkout develop && git pull
git merge --no-ff feature/my-thing
php artisan test
git push
```

Keep the feature branch after merging — it's the record of that unit of work, not scratch
space to delete.

### Promoting `develop` → `main` (checkpoint only, approved each time)

The recommended way to prepare a checkpoint promotion is the manual GitHub Actions workflow
**Actions → Prepare main checkpoint PR** (`.github/workflows/prepare-checkpoint-pr.yml`).
Because GitHub only registers `workflow_dispatch` workflows present on the default branch (`main`),
the initial promotion that introduces this workflow must use the manual local steps below.

1. Run the workflow manually with a milestone name (for example, `v0.2-pilot-ready`),
   optionally with `dry_run: true` first to verify merge, stripping, and parity without pushing.
2. The workflow branches `release/<milestone>` from `origin/main`, merges `origin/develop` with
   `--no-ff`, strips all dev-only tooling matching `.github/scripts/check-checkpoint.py`, verifies
   exact parity with `origin/develop`, and opens a PR into `main`.
3. Optional secret `CHECKPOINT_PR_TOKEN` (fine-grained PAT or GitHub App token with **Contents:
   Read and write**, **Pull requests: Read and write**, and **Workflows: Read and write** whenever
   promoting changes under `.github/workflows/`) allows the workflow to push workflow-file changes
   and automatically trigger `pull_request` checks on the opened PR. Without it, the workflow falls
   back to the default `GITHUB_TOKEN` (which cannot push `.github/workflows/` changes and requires
   closing and reopening the opened PR once to trigger `pull_request` checks).
4. Confirm all required checks pass, merge using **Create a merge commit**, and tag `main` with
   `<milestone>`.

To prepare the same checkpoint manually from a local checkout:

```bash
git checkout main
git merge --no-ff develop
git rm -r --ignore-unmatch CLAUDE.md AGENTS.md .claude/ .codex/ .agents/ .impeccable/
git commit -m "chore: remove dev-only tooling files for deployment checkpoint"
git tag v0.X-checkpoint-name
git push origin main --tags
```

`main` must never contain `CLAUDE.md`, `AGENTS.md`, `.claude/`, `.codex/`, `.agents/`, or
`.impeccable/` — they're project-internal tooling with no place in a deployed or submitted artifact.

The Codex workflow and detailed usage manual live in `.codex/README.md`.
These promotion actions require explicit checkpoint approval; the workflow
never runs automatically on push. Exclude the same tooling from manually prepared
deployment/submission packages, including untracked local tooling directories.
