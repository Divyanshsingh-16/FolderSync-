# ADR-0006: Server-side encryption at rest for v1

- **Status:** Proposed
- **Date:** 2026-12-10

## Context

Customer backups are sensitive business data. End-to-end encryption would protect against server compromise but prevents server-side deduplication diagnostics and web-initiated restore preparation, and complicates key recovery (a lost customer key means unrecoverable data).

## Decision (proposed)

For v1, rely on full-disk encryption on the VPS volume plus S3 server-side encryption, with TLS in transit. Design the storage layer so per-tenant envelope encryption can be added without changing the chunk format. Revisit E2E encryption after beta.

## Consequences

- Operationally simpler and supports server-assisted recovery.
- Customers must trust the operator with at-rest keys; this must be stated clearly.
- Key management work is deferred, not dismissed.
