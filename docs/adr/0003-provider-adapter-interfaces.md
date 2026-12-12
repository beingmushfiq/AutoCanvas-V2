# ADR-0003: Provider-Agnostic Adapter Interfaces

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
Social networks and AI/media providers have different APIs, permissions, quotas, payloads and lifecycle changes. Feature code must not depend directly on vendor SDKs.

## Decision
Define internal connector/provider interfaces and a capability registry. Each adapter advertises supported operations per account, scope, content type and app approval status. Provider SDKs remain inside adapters.

## Consequences
- Provider replacement and test fixtures are easier.
- Canonical models must preserve source-specific IDs and metadata.
- Capability discovery and contract tests are mandatory.
- UI and API must hide/reject unsupported operations.
