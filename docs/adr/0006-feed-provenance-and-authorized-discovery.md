# ADR-0006: Authorized Discovery with Provenance

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
The unified feed should discover broadly relevant content across public and connected sources, but networks impose different access and reuse restrictions.

## Decision
Ingest only through authorized APIs, licensed sources, supported public access methods and user-supplied links. Store source provenance, retrieval time, permissions/retention metadata and freshness. Do not bypass login, access controls, rate limits or provider terms.

## Consequences
- “Unrestricted discovery” is a product aspiration bounded by legal/technical access.
- Feed items may have partial capabilities; the UI must display source and supported actions.
- Source-specific deletion/refresh rules must be implemented.
