# ADR-0004: Managed AI and BYOK Billing

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
Customers have different procurement and cost-control preferences. Some want a bundled managed experience; others need to use their own provider agreements.

## Decision
Support both managed AI and BYOK. Store BYOK credentials encrypted. Every job records billing route and provider usage. Automatic routing must not silently transfer cost responsibility from BYOK to managed credits.

## Consequences
- Requires a usage reservation and append-only ledger.
- Provider pricing metadata needs source and verification timestamp.
- BYOK still uses AutoCanvas safety, authorization and usage controls.
