# ADR-0001: Start with a Modular Monolith

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
AutoCanvas has many domains and external integrations, but the product is early and the team needs fast iteration, consistent transactions and low operational overhead.

## Decision
Use a Laravel modular monolith with explicit domain boundaries and asynchronous workers. Define contracts so domains can be extracted later if required.

## Consequences
- Faster local development and deployment.
- Simpler transactions and observability at launch.
- Requires architecture tests and review to prevent domain coupling.
- Scale queues and worker pools independently before considering service extraction.
