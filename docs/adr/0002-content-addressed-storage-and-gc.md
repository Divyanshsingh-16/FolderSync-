# ADR-0002: Content-addressed chunk storage with layered garbage collection

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Tally data sets produce many near-identical snapshots. Storing every snapshot in full wastes space. Deleting data incorrectly is catastrophic for a backup product.

## Decision

Store file content as SHA-256-addressed, zstd-compressed chunks deduplicated per tenant. Snapshots are immutable manifests referencing chunks. Maintain refcounts transactionally and run a periodic mark-and-sweep GC against retained manifests. Only delete unreferenced chunks after a grace period. Never tie deletion to subscription expiry.

## Consequences

- Large storage savings across snapshots.
- GC correctness is safety-critical: refcount plus mark-and-sweep plus dry-run plus restore drills.
- Manifest scans are required for purge and deep GC; jobs must stream and bound memory.
- Per-tenant dedupe avoids cross-tenant leakage side channels at some storage cost.
