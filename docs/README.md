# FolderSync Cloud Documentation

Authoritative design documents for implementation. Read the document relevant to your component before writing code, and update it in the same change if the implementation differs.

## Primary design (v1.0)

| Document | Covers |
|----------|--------|
| [system-architecture.md](system-architecture.md) | System context, multi-tenancy, auth/device registration, billing, backup vs sync, component responsibilities, risks |
| [database-design.md](database-design.md) | Full MySQL schema, constraints, indexes, lifecycle, migration strategy |
| [api-specification.md](api-specification.md) | REST endpoints, auth matrix, error codes, state machines, idempotency, webhooks |
| [desktop-architecture.md](desktop-architecture.md) | WPF/MVVM, Windows service, named-pipe IPC, SQLite local state, credentials |
| [backup-engine-design.md](backup-engine-design.md) | Capture strategies, Tally and folder workflows, chunking, manifests, upload/restore state machines |
| [storage-architecture.md](storage-architecture.md) | Content addressing, dedupe, snapshots, retention, GC, S3 replication, DR |
| [security-architecture.md](security-architecture.md) | Trust boundaries, authn/authz, tenant isolation, file safety, audit, threat model |
| [development-roadmap.md](development-roadmap.md) | Phases, exit criteria, dependencies, per-session working rules |

## Supporting documents

- [Architecture overview](architecture/overview.md) — high-level context and backend module map.
- [Data model summary](architecture/data-model.md) — condensed table list.
- [Backup protocol summary](architecture/backup-protocol.md) — endpoint sequence and resume rules.
- [Storage and GC summary](architecture/storage-and-gc.md) — condensed storage lifecycle.
- [Security summary](architecture/security.md) — condensed security controls.
- [Tally strategy](architecture/tally-strategy.md) — consistency layers and open beta questions.
- [API conventions](api/conventions.md) — response and error conventions.
- [ADRs](adr/) — recorded architectural decisions.

When a summary document conflicts with a primary design document or an ADR, the primary document/ADR wins.

## Tally integration boundary

No Tally API, CLI, COM automation, or vendor integration is assumed. VSS is a documented Windows mechanism; Tally-native mechanisms may be used only after version-specific verification recorded in an ADR. Never claim application-consistent Tally backups without that proof.
