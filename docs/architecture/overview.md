# Architecture Overview

## System context

FolderSync Cloud is a multi-tenant SaaS for backing up and restoring Tally business data and general Windows folders. Three client surfaces share one backend authority:

```
┌─────────────────────────── Windows machine ───────────────────────────┐
│  FolderSync.Desktop (WPF/MVVM)        FolderSync.Service (worker)      │
│          │ named pipe (ACL-protected)          │                       │
│          └──────────────┬───────────────────────┘                       │
│                         ▼                                               │
│              FolderSync.Core (scanner, VSS,                             │
│              FastCDC chunker, zstd, manifest,                           │
│              upload/restore state machines)                             │
│              FolderSync.LocalStore (SQLite)                             │
└─────────────────────────────┬───────────────────────────────────────────┘
                              │ HTTPS / REST /api/v1
                              ▼
┌──────────────────────────── VPS ────────────────────────────────────────┐
│ Nginx ──► Laravel API ──► MySQL 8.4 (metadata, tenancy, billing)        │
│              │      └──► Redis ──► Horizon workers                     │
│              │                       ├── S3 replication               │
│              │                       ├── GC / retention               │
│              │                       ├── restore preparation          │
│              │                       └── notifications / invoices     │
│              ├──► Primary storage volume (content-addressed chunks)    │
│              └──► S3-compatible storage (offsite copy)                 │
│ React SPA (static build) served by Nginx                               │
│ Payment provider ── webhooks ──► Laravel                               │
└─────────────────────────────────────────────────────────────────────────┘
```

The desktop client never connects to MySQL or S3. Laravel is the authority for identity, tenancy, permissions, subscriptions, and quotas. All file operations validate ownership.

## Components

| Component | Responsibility |
|-----------|----------------|
| Windows service | Backup/restore execution, scheduling, VSS, local state, IPC server |
| WPF desktop | Configuration, progress, history, restore initiation; no backup logic |
| Laravel API | Auth, tenancy, devices, backup sessions, manifests, snapshots, restores, billing, quotas |
| Horizon workers | S3 replication, GC, retention, manifest indexing, restore preparation, notifications |
| MySQL | Transactional metadata and authoritative ownership records |
| Redis | Queues, cache, Horizon, rate limiting |
| Primary storage | Content-addressed compressed chunks and manifests |
| S3 storage | Offsite replica, disaster recovery, metadata database dumps |
| React web app | Customer portal and staff admin console |

## Request flows

### Backup
1. Desktop authenticates with a device token bound to tenant + device.
2. Client scans the source (VSS shadow copy where required) and chunks files.
3. Client checks which chunk hashes the server already has.
4. Client uploads missing chunks; server verifies SHA-256 and deduplicates per tenant.
5. Client uploads the manifest; server validates references and ownership.
6. Server commits an immutable snapshot transactionally and increments chunk refcounts.
7. Horizon replicates chunks to S3, applies retention, indexes entries, and notifies.

### Restore
1. User selects a snapshot and target device in web or desktop.
2. Server validates ownership and creates a restore job.
3. Client downloads chunks through short-lived signed URLs, verifies hashes, reconstructs into staging.
4. Client applies the restore with explicit conflict handling and rollback on failure.
5. Verification result and audit trail are recorded.

## Backend structure

The backend is a modular monolith:

```
app/
├── Modules/
│   ├── Identity/       # users, MFA, sessions, tokens
│   ├── Tenancy/        # tenants, members, invitations, roles
│   ├── Devices/        # Windows device registration and revocation
│   ├── BackupSets/     # folders, Tally sources, schedules
│   ├── Backups/        # runs, manifests, snapshots
│   ├── Storage/        # chunks, locations, refcounts, GC
│   ├── Restores/       # restore jobs and delivery
│   ├── Billing/        # plans, subscriptions, invoices, webhooks
│   ├── Auditing/       # append-only audit log
│   └── Notifications/
├── Support/            # problem details, pagination, tenant context
├── Http/
│   ├── Controllers/Api/V1/
│   ├── Middleware/
│   ├── Requests/
│   └── Resources/
├── Policies/
└── Providers/
```

Modules own their models, actions, HTTP layer, jobs, and tests. Cross-module access goes through explicit service interfaces.

## Deployment topology

- Single Ubuntu LTS VPS initially: Nginx, PHP-FPM, MySQL 8.4, Redis, Horizon under systemd/Supervisor, storage volume.
- S3-compatible bucket for offsite data and database dumps.
- Web SPA served as static assets from Nginx.
- Horizontal scaling path: separate queue workers and storage nodes without changing API contracts.

## Related documents

- [Data model](data-model.md)
- [Backup protocol](backup-protocol.md)
- [Storage and GC](storage-and-gc.md)
- [Security](security.md)
- [Tally strategy](tally-strategy.md)
- [API conventions](../api/conventions.md)
