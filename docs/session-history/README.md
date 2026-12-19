# Session history — for continuing AutoCanvas on another device/agent

This folder preserves the **full working-session history** so a different agent (e.g. in
Antigravity) or a human on another machine can understand *how* the project reached its current
state, not just *what* the code is. Read it **after** the setup docs, as background context.

## Read order for a fresh agent

1. [`../../AGENTS.md`](../../AGENTS.md) — the project rules (build workflow, permission + isolation
   test rule, untrusted-data rule, check commands, git/commit rules). Tool-neutral.
2. [`../HANDOFF_ANTIGRAVITY.md`](../HANDOFF_ANTIGRAVITY.md) — clone → toolchain → setup → run →
   checks, plus Antigravity wiring and the kick-off prompt.
3. [`../DEVELOPMENT_PLAN.md`](../DEVELOPMENT_PLAN.md) — what each stage delivered and what's next.
4. [`../DECISIONS.md`](../DECISIONS.md) — every decision with rationale (D-001 … D-177).
5. **This folder** — the narrative of the sessions, when you need the *why* behind a specific
   change or want to see how a problem was worked through.

## What's here

- **[`CHAT_TRANSCRIPT.md`](CHAT_TRANSCRIPT.md)** — a cleaned, readable log of the development chat:
  user messages, assistant responses, and one-line summaries of every tool action, in order.
  To keep it usable it has been processed:
  - base64 screenshots and images → omitted (noted inline);
  - large tool outputs and command bodies → truncated with a `…[+N chars]` marker;
  - reasoning/thinking blocks → truncated to ~600 chars inside collapsible `<details>`;
  - `credential` / token records → stripped;
  - the owner's private email → redacted to `[user-private-email-redacted]`.

## Current state at the time of writing (19 Dec 2026)

- Branch `main`, latest commit `2edd00a` — **Stage 12 (release hardening) committed and pushed**.
- Stages 0–12 complete. **Next: Stage 13 — Content and AI carry-over** (brand colours/fonts/
  location, saved-view picker, per-network post variants, AI research/strategy/translation tasks,
  AI output evaluation & moderation, low-credit alerts, AI image generation).
- All gates were green before that commit: `pnpm check`; `composer check` (Pint, Larastan L8,
  Pest 1142/1142); MySQL API suite 1142/1142 (33,867 assertions).
- One item still open from Stage 12 scope (D-177): a written **threat-model document**.

## The absolute-raw export (not committed)

A complete raw export of this session (every record, including screenshots and metadata) was
written by the app's Export to the owner's local **Downloads** folder as a ~42 MB zip
(`session-export-*.zip`). It is intentionally **not** committed — it is large and contains
base64 image data and credential records. If you need it, regenerate it from the Claude Code
session menu → Export, or ask the owner for the zip. The cleaned `CHAT_TRANSCRIPT.md` here is the
version meant for reading and for committing to the repo.

> The transcript is a historical record of one working session. Where it disagrees with the code,
> the decisions log, or the plan, **those win** — treat the transcript as context, not as current
> instructions.
