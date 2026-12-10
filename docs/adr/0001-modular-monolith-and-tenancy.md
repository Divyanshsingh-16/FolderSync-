# ADR-0001: Modular monolith with single-database tenancy

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The product is one bounded business domain (backup SaaS) with a small team and a single VPS deployment target. We need strict tenant isolation without operational overhead.

## Decision

Use a modular monolith (Laravel modules) with one MySQL database. Tenant-owned tables carry `tenant_id`; isolation is enforced by a tenant context, global scopes, and policies. Tenant identity is derived from the authenticated principal, never from request input.

## Consequences

- Simple deployment, transactions, and debugging.
- Isolation depends on discipline and tests, so cross-tenant tests are mandatory for every resource.
- Modules can be extracted later if scaling requires it; API contracts stay stable.
