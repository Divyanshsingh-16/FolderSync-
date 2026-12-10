# ADR-0004: Tally consistency via VSS with native mechanisms where documented

- **Status:** Accepted (details to validate in beta; see [the support matrix](../tally-backup-methods.md))
- **Date:** 2026-12-10

## Context

Tally data is file-based and may be actively written. Naive live-folder copies can be inconsistent. Tally may not expose a VSS writer for application-consistent snapshots.

## Decision

Use a VSS shadow copy for live Tally data as the default, prefer documented Tally backup/export mechanisms when available, and offer a strict mode that requires Tally to be closed. Restored data must be hash-verified and validated before being declared healthy.

## Consequences

- Much safer than live copying and non-disruptive in normal operation.
- VSS output is crash-consistent at best; this limitation must be communicated, not hidden.
- Support matrix and validation procedure depend on real Tally deployments during beta.
