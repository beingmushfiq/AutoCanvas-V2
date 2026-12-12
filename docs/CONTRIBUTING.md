# Contributing to AutoCanvas

## 1. Working agreements

- Work from an issue with outcome and acceptance criteria.
- Keep pull requests focused and independently reviewable.
- Prefer explicit domain behavior over generic abstractions introduced before they are needed.
- Never commit secrets, production data, private customer content or unlicensed assets.
- Do not create fake social connectors or buttons that simulate success.
- Update design, API, data, security and operational docs when the change affects them.

## 2. Branch and commit conventions

Recommended branches: `feat/<issue>-short-name`, `fix/<issue>-short-name`, `docs/<issue>-short-name`, `chore/<issue>-short-name`.

Use conventional commit prefixes: `feat:`, `fix:`, `docs:`, `test:`, `refactor:`, `chore:`, `security:`. Keep commits logical and avoid mixing generated artifacts with unrelated changes.

## 3. Pull request requirements

- Link issue and acceptance criteria.
- Describe behavior and notable trade-offs.
- Include screenshots/video for substantial UI changes.
- List migrations, API changes, new permissions/scopes and environment keys.
- Include tests run and results.
- Explain rollout/feature flag and rollback plan.
- Identify security/privacy/billing/third-party side effects.
- Update `contracts/openapi.yaml` and regenerate the API client when API behavior changes.

## 4. Code standards

- Frontend: strict TypeScript; avoid `any`; shared accessible components; no direct hard-coded API URLs outside configuration/client.
- Backend: controllers remain thin; validate requests; use policies/services/actions for domain behavior; use transactions for multi-record state changes.
- Use enums/value objects for stable domain states; avoid arbitrary string states.
- Queue long-running AI, social, media and export operations.
- Use idempotency for retried jobs and external side effects.
- Keep provider SDK usage inside adapters.
- Do not add a new dependency without explaining why an existing tool is insufficient.

## 5. Migrations and seeds

- Migrations must be deterministic and safe to deploy.
- Do not seed real social accounts or external personal data.
- Factories/seeders must use fictional data and clearly label demo fixtures.
- Do not use destructive schema changes without an expand/contract plan.

## 6. Definition of Done

Follow `docs/DEFINITION_OF_DONE.md`. Security-sensitive, authorization, billing and publishing changes require an additional reviewer with relevant ownership.
