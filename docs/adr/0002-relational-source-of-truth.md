# ADR-0002: MySQL as the Primary Source of Truth

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
Users, tenancy, content, permissions, billing ledgers and workflow states require relational integrity and transactional updates.

## Decision
Use MySQL 8.4 LTS as the primary source of truth. Use Redis for ephemeral cache, locks and queues—not as the durable system of record. Add a dedicated search/index store only when measured query needs justify it.

## Consequences
- Strong transactional behavior for tenant and billing invariants.
- Search/feed ranking may require denormalized read models.
- Schema/index design must account for high-volume feed and analytics data.
