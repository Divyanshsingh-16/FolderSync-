# System Architecture

**Status:** Authoritative design for implementation. Version 1.0 — 2026-12-10.
**Audience:** Developers and AI coding sessions implementing individual components.
**Related:** [database-design.md](database-design.md), [api-specification.md](api-specification.md), [desktop-architecture.md](desktop-architecture.md), [backup-engine-design.md](backup-engine-design.md), [storage-architecture.md](storage-architecture.md), [security-architecture.md](security-architecture.md), [development-roadmap.md](development-roadmap.md).

This document defines the system as a whole. Component-internal details are in the dedicated documents. Where this document conflicts with an older document in `docs/architecture/` or `docs/roadmap.md`, this document and the ADRs in `docs/adr/` take precedence.

## 1. Product scope and non-negotiable rules

FolderSync Cloud is a commercial, multi-tenant cloud backup and recovery SaaS. The primary workload is Tally Prime / Tally ERP 9 business data; the secondary workload is general-purpose Windows folder backup.

Non-negotiable rules for every implementation session:

1. The desktop client never connects directly to MySQL, Redis, or S3.
2. Laravel is the sole authority for identity, tenancy, authorization, subscriptions, quotas, and ownership.
3. A `tenant_id` is never accepted from a client as authorization input. It is derived from the authenticated principal (user membership or device binding).
4. Every tenant-owned resource has a `tenant_id` and is protected by a policy check in addition to a query scope.
5. Backup snapshots are immutable. Metadata may change only for retention, legal hold, and purge state, and those changes are audited.
6. Never delete customer backup data because a subscription expired.
7. Never trust a client-provided success result. The server verifies hashes and sizes; restore verifies before applying.
8. No fake functionality, placeholder success responses, or silent no-ops.
9. Backups and two-way synchronization are different products. This architecture implements backup/recovery in v1. See section 9.

## 2. System context

```mermaid
flowchart TB
    subgraph CustomerMachine["Customer Windows machine"]
        WPF["FolderSync.Desktop<br/>WPF / MVVM UI"]
        SVC["FolderSync.Service<br/>Windows Service"]
        CORE["FolderSync.Core<br/>scanner, chunker, manifests,<br/>upload + restore state machines"]
        DB["FolderSync.LocalStore<br/>SQLite"]
        WPF -->|"ACL-protected named pipe"| SVC
        SVC --> CORE
        CORE --> DB
    end

    subgraph Web["Customer browser"]
        SPA["React SPA"]
    end

    subgraph VPS["VPS (single deployment unit initially)"]
        NGINX["Nginx / TLS"]
        API["Laravel API<br/>/api/v1"]
        WORKER["Horizon workers<br/>Redis queue"]
        MYSQL[("MySQL 8.4 LTS<br/>metadata + ownership")]
        REDIS[("Redis<br/>queue, cache, rate limits")]
        PRIMARY[("Primary storage volume<br/>content-addressed chunks")]
        NGINX -->|"JSON API"| API
        API --> MYSQL
        API --> REDIS
        API --> PRIMARY
        API -->|"dispatch jobs"| REDIS
        REDIS --> WORKER
        WORKER --> MYSQL
        WORKER --> PRIMARY
    end

    SPA -->|"HTTPS JSON API"| NGINX
    NGINX -->|"static assets"| SPA

    S3[("S3-compatible object storage<br/>offsite replica + DB dumps")]
    WORKER -->|"replication / verification"| S3
    PAY["Payment provider"]
    PAY -->|"signed webhooks"| API
    SVC -->|"HTTPS REST with device token"| NGINX

    style CustomerMachine fill:#eef4fb,stroke:#4a6fa5
    style VPS fill:#eefaf3,stroke:#4a8f6a
```

### Component responsibilities

| Component | Owns | Does not own |
|-----------|------|--------------|
| `FolderSync.Desktop` | User interaction, configuration entry, progress display, restore requests | Scheduling, file scanning, upload logic, credentials beyond a DPAPI-protected token |
| `FolderSync.Service` | Scheduling, VSS, backup/restore execution, local state, IPC server, heartbeat | UI, authorization decisions, billing |
| `FolderSync.Core` | Pure engine logic: path rules, scanning model, FastCDC, zstd, manifest format, upload/restore planners | Windows-specific I/O, network transport, UI |
| `FolderSync.LocalStore` | SQLite run queue, upload progress, settings cache, local audit of operations | Server-side ownership decisions |
| Laravel API | Auth, tenants, members, devices, plans, quotas, backup sessions, manifests, snapshots, restores, billing, audit | File system reads of live customer machines, direct S3 access from desktop |
| Horizon workers | S3 replication, verification, GC, retention, indexing, notifications, invoices | Request/response handling |
| MySQL | Authoritative metadata and ownership | Chunk bytes |
| Redis | Queue, cache, rate limiting, Horizon telemetry | Durable business data |
| Primary storage | Compressed chunk bytes and manifests | Ownership decisions |
| S3 | Offsite replica and database dumps | Low-latency hot-path reads |
| React SPA | Customer portal and staff console | Backup execution |

## 3. Multi-tenant SaaS model

### Tenancy model

One MySQL database, shared schema, `tenant_id` discriminator on every tenant-owned table. A modular monolith in Laravel, not microservices. This is recorded in ADR-0001.

- A `User` is a global identity. Access to a tenant comes through `tenant_members` with roles: `owner`, `admin`, `operator`, `viewer`.
- A `Device` belongs to exactly one tenant and is registered with a scoped, revocable bearer token.
- `TenantContext` is set by `ResolveTenant` middleware after a policy check on the route-bound tenant. `BelongsToTenant` applies a global scope and fills `tenant_id` on create.
- The global scope is deliberately inactive when no tenant is set (console commands, queue jobs, seeders). Queue jobs receive an explicit `tenant_id` and must resolve ownership themselves. The policy layer remains the enforcement point.
- Deduping is per tenant. `(tenant_id, sha256)` is unique. Cross-tenant deduplication is rejected because it creates a data-leakage side channel and complicates ownership.

```mermaid
flowchart LR
    U["User"] -->|"N:M via tenant_members"| T["Tenant"]
    T --> D["Device"]
    T --> BS["BackupSet"]
    BS --> R["BackupRun"]
    R --> S["Snapshot"]
    T --> C["Chunk"]
    T --> SUB["Subscription"]
    SUB --> P["Plan"]
```

### Tenant isolation checklist for every new endpoint

- [ ] Route binds the tenant resource (`{tenant}`), or derives tenant from the device token.
- [ ] `Gate::authorize` runs before any data query (web) / policy check runs on the device-bound resource (desktop).
- [ ] Child records are verified to belong to the route tenant (for example `member.tenant_id === tenant.id`).
- [ ] No client-supplied `tenant_id` is read from body, query, or header.
- [ ] A cross-tenant feature test exists and fails if the check is removed.

## 4. Customer authentication and device registration

Three authentication surfaces exist. They must not be mixed.

| Surface | Mechanism | Token lifetime | Where credential lives |
|---------|-----------|----------------|------------------------|
| React SPA | Sanctum stateful session cookie + CSRF | Configurable session lifetime | HttpOnly cookie |
| Windows desktop | Scoped bearer token, bound to tenant + device | Short, rotated; renewal required | Windows Credential Manager / DPAPI |
| Payment provider | Signed webhook, no user session | N/A | Provider secret in env/secret manager |
| Staff console | Separate `staff_members` role with session/token | Short | Same as web, separate role checks |

### Registration

`POST /api/v1/auth/register` must run in one database transaction:
1. Create `users` row with an Argon2id password hash.
2. Create `tenants` row with a unique slug.
3. Create `tenant_members` row with role `owner`.
4. Write `audit_logs` entries for user registration and tenant creation.
5. Dispatch email verification; the API does not grant full capability until verified where policy requires it.

### Login and token issuance

- Web: `POST /api/v1/auth/login` uses a session and returns user + tenant list.
- Desktop: `POST /api/v1/auth/token` validates email/password, issues a Sanctum token with abilities limited to device bootstrap (`device:register`). It does not grant backup or restore rights yet.
- Device registration: `POST /api/v1/devices/register` (planned Phase 3) exchanges the bootstrap token plus a machine fingerprint and client version for a long-lived device record and a scoped device token with abilities such as `backup:write`, `restore:read`, `device:heartbeat`. The bootstrap token is deleted.

```mermaid
sequenceDiagram
    participant U as User
    participant W as WPF Desktop
    participant S as Windows Service
    participant A as Laravel API

    U->>W: Sign in (email, password, MFA if enabled)
    W->>A: POST /auth/token
    A-->>W: short-lived bootstrap token
    W->>S: IPC RegisterDevice(bootstrap token, machine info)
    S->>A: POST /devices/register (bearer bootstrap token)
    A->>A: Validate tenant membership, create device, issue scoped token
    A-->>S: device id + device token
    S->>S: Store token via DPAPI / Credential Manager
    S-->>W: device registered (never returns token to logs/UI)
```

### Token rules

- Sanctum stores only hashed tokens. Plaintext exists only on the Windows machine.
- Device tokens are revocable per device in the web portal; revocation takes effect on the next API call.
- A token is bound to its tenant and device. A token from device A cannot act as device B.
- Replay of a revoked token returns 401 and is audited as `device.token_rejected`.
- MFA (TOTP) is a Phase 11 hardening item for owners/admins; the schema reserves `mfa_secret` (encrypted).

## 5. Subscription, entitlements, and billing

Laravel owns plans and subscriptions. The payment provider is an external adapter chosen by configuration, not a hardcoded provider in domain code.

```mermaid
stateDiagram-v2
    [*] --> trialing
    trialing --> active: payment confirmed
    trialing --> canceled: user cancels
    active --> past_due: payment failed
    past_due --> active: payment recovered
    active --> canceled: cancellation at period end
    canceled --> active: resubscribe
    active --> expired: period ended without renewal
    past_due --> expired: dunning exhausted
    expired --> active: resubscribe
```

- `plans` define `storage_bytes`, `max_devices`, `max_backup_sets`, `retention_days`, price, interval, and feature flags in JSON.
- `subscriptions` hold provider IDs, status, and current period. Entitlement resolution returns effective limits from the plan plus any tenant-specific override.
- Webhooks are verified by signature, stored in `payment_events` with a unique provider event ID, then processed idempotently. Webhook processing updates subscription/invoice state and emits audit entries.
- Invoices include GST fields from `billing_profiles`. Tax calculation must be explicit and testable; never assume zero tax.
- Quota enforcement: check before accepting a run and again at commit. Over-quota blocks **new backups only**. Restore, browse, and access to existing snapshots are never blocked.
- Subscription expiry: disables new backup runs and retention pruning; it never triggers deletion of snapshots or chunks. This is a safety invariant, not a business rule that can be traded away.

## 6. Backup workflows

### 6.1 Tally data backup

**What is known and what is not.** Tally stores business data in files on Windows. VSS is a documented Windows mechanism for point-in-time volume snapshots. Tally does not have a universally documented, application-consistent VSS writer that this project can assume. **No Tally API, Tally CLI, or vendor integration is invented or implied by this design.** Any Tally-native export/backup mechanism must be individually verified against a specific Tally version during the beta, gated behind configuration, and recorded in an ADR before use.

```mermaid
flowchart TD
    A["Scheduled / manual Tally run"] --> B["Detect Tally process + configured data path"]
    B --> C{"Strict consistency mode?"}
    C -->|Yes| D["Require Tally closed;<br/>fail run with clear message if running"]
    C -->|No| E{"Documented native export<br/>verified for this version?"}
    E -->|Yes| F["Run configured export;<br/>record method + version + timestamp"]
    E -->|No| G["Create VSS shadow copy<br/>of containing volume"]
    D --> H["Scan + chunk from stable source"]
    F --> H
    G --> H
    H --> I["Upload chunks + manifest"]
    I --> J["Commit immutable snapshot"]
    J --> K["Post-commit: S3 replication,<br/>retention, indexing"]
```

Consistency rules:
- Never read a live Tally data directory by naive file copy while Tally is writing.
- VSS provides a point-in-time **crash-consistent** image unless application-consistent participation is proven for that deployment. The UI must say this plainly; do not claim application consistency.
- Read from the shadow device; release the shadow copy after scanning/copying, not after upload.
- Record provenance per snapshot: `method` (`strict_closed`, `vss`, `verified_native_export`), Tally version when known, and capture time.
- On restore, stop Tally, take a safety snapshot of the current data directory, restore into staging, verify hashes, then apply. Validate the restored data set with a documented procedure before declaring success. Automatic rollback on failure.

### 6.2 General folder backup

- A `BackupSet` of type `folder` points to a configured local path with include/exclude rules.
- No VSS is required for ordinary folders. Locked files are skipped with an explicit `skipped_locked` count and surfaced to the user; they are never silently omitted.
- Staging files, OS junk, and large temporary files should be excluded by default with a documented, editable exclude list.
- The same chunking, manifest, upload, and snapshot pipeline is used. Only source acquisition differs.

### 6.3 Backup versus two-way synchronization

This is a hard product boundary. Do not conflate the two in code, API, UI copy, or documentation.

| Aspect | Backup / recovery (v1) | Two-way sync (post-v1, not implemented) |
|--------|------------------------|------------------------------------------|
| Direction | One-way: Windows machine → server → restore on demand | Bidirectional: changes propagate both ways |
| Authority | Server snapshot is authoritative for recovery | No single authority; requires conflict resolution |
| State | Immutable snapshots, file versions | Mutable sync state per endpoint |
| Conflict model | Restore never silently overwrites; explicit `fail`, `restore_to_new_folder`, `replace_after_confirmation` | Requires per-file conflict detection, version vectors, tombstones |
| Loop risk | None | Must prevent echo loops with change origins and suppression |
| Delete propagation | No automatic propagation of local deletes into other machines | Requires tombstones and careful semantics |
| Failure handling | Resume run, restart restore, rollback | Much harder: partial bidirectional state |

Implementation rule: no sync-specific table, endpoint, or UI label may be added in v1. If a sync feature is designed later, it gets its own module and its own ADR.

## 7. Windows Service and WPF-to-Service architecture

The Windows service operates independently of the UI. Closing WPF must not stop a backup.

```mermaid
sequenceDiagram
    participant UI as WPF Desktop
    participant PIPE as Named Pipe (ACL)
    participant SVC as Windows Service
    participant DB as SQLite
    participant API as Laravel API

    UI->>PIPE: Connect / GetStatus
    PIPE->>SVC: Authorized IPC request
    SVC->>DB: Read local run state
    SVC-->>UI: Snapshot of state
    UI->>PIPE: StartBackup(backupSetId)
    SVC->>SVC: Enqueue job
    SVC-->>UI: accepted
    loop Execute
        SVC->>API: Chunk check / upload / commit
        SVC->>DB: Persist progress
        SVC-->>UI: Progress events (push)
    end
```

IPC contract rules:
- Named pipe with an ACL allowing only the current interactive user and the service account. The pipe name is derived from a machine-specific constant, not from a client-supplied value.
- Messages are JSON with a schema version. Unknown message types are rejected.
- The UI is a client of the service, never a peer. All state-changing operations go through the service.
- The service publishes progress events; the UI subscribes. The service does not depend on a UI connection being present.
- The service authenticates each IPC call with the Windows identity of the pipe client; it does not trust a claimed username in the message.
- IPC is local only. Remote management goes through the Laravel API and device tokens.

Local state (SQLite, EF Core): run queue, per-file and per-chunk upload progress, local configuration cache, restore staging metadata, and a local operation log. It is a cache and a resume journal, not an authority. If SQLite is lost, the service re-queries the API to rebuild state.

## 8. Laravel API architecture

Modular monolith with modules: `Identity`, `Tenancy`, `Devices`, `BackupSets`, `Backups`, `Storage`, `Restores`, `Billing`, `Auditing`, `Notifications`. Each module owns its models, actions/services, HTTP controllers, requests, resources, jobs, policies, and tests. Cross-module calls use explicit service interfaces (`Contracts`) rather than reaching into another module's internals.

Request pipeline:

```mermaid
flowchart LR
    R["HTTP request"] --> RID["AssignRequestId"]
    RID --> CORS["CORS + Sanctum stateful"]
    CORS --> AUTH["auth:sanctum<br/>(where protected)"]
    AUTH --> TEN["ResolveTenant<br/>policy check + set context"]
    TEN --> VAL["FormRequest validation"]
    VAL --> CTRL["Controller / Action"]
    CTRL --> POL["Policy / ownership check"]
    POL --> TX["DB transaction"]
    TX --> RES["JSON resource + request_id"]
```

- Versioned prefix `/api/v1`. OpenAPI 3.1 is the contract source of truth.
- Errors use RFC 9457-style problem details with a stable `code` and `request_id`.
- Cursor pagination for append-only collections; allow-listed filters and sorting.
- `Idempotency-Key` on run creation, commit, restore creation, and payment mutations.
- Queue jobs are idempotent, retried with backoff, and record failures in `failed_jobs` with alerts.
- Health endpoint `/up` plus an application `/health` that reports DB, Redis, and storage readiness without secrets.

Current implementation state (Phase 1): `Identity`, `Tenancy`, and `Auditing` foundations exist with auth, members, invitations, and tenant policies. `Devices`, `BackupSets`, `Backups`, `Storage`, `Restores`, and `Billing` are designed here and implemented in later phases.

## 9. VPS and S3 storage architecture

```mermaid
flowchart LR
    API["Laravel API"] -->|"atomic write"| P["Primary volume<br/>/srv/foldersync/blobs"]
    API --> MYSQL[("MySQL metadata")]
    API --> Q[("Redis queue")]
    Q --> W["Horizon workers"]
    W --> P
    W --> S3[("S3-compatible bucket")]
    W --> MYSQL
    S3 -.->|"read fallback"| API
```

- Primary volume is the hot path: SHA-256-addressed, zstd-compressed chunks and compressed manifests.
- S3 is the offsite durability tier: verifiable replicas plus nightly metadata DB dumps and binlogs. It is not exposed to clients.
- Writes are temp file → verify → fsync → atomic rename; never overwrite an existing object.
- Chunk refcounts are incremented in the same transaction as snapshot commit. GC deletes only after refcount zero and a grace period, with dry-run and reconciliation.
- Subscription expiry freezes retention; it never triggers purge. Legal hold overrides all purge paths.
- Full layout, lifecycle, and DR procedures are in [storage-architecture.md](storage-architecture.md).

## 10. Monitoring, audit, and operations

- Structured logs with `request_id`, `tenant_id`, `device_id`, and `run_id` where available. Never log tokens, passwords, or full customer paths beyond what is needed for support and consented to.
- `audit_logs` is append-only. Record: auth events, tenant/member/invitation changes, device registration/revocation, backup-set changes, run start/commit/failure, snapshot purge, restore start/completion/failure, billing changes, staff access, and GC deletions.
- Horizon dashboard for queue health; alerts for failed jobs, disk usage, low replica ratio, GC drift, backup failures, and webhook processing failures.
- Health checks: HTTP `/up`, DB connectivity, Redis connectivity, storage volume writability, replication backlog. No secrets in responses.
- Runbooks (planned in `docs/runbooks/`): restore drill, primary disk loss, S3 outage, corrupted chunk, GC dry-run review, expired subscription handling.

## 11. Delivery sequence

See [development-roadmap.md](development-roadmap.md) for phase-by-phase scope, exit criteria, and per-session implementation guidance. Summary: Phase 1 backend identity/tenancy (done), Phase 2 web auth, Phase 3 devices/backup sets, Phase 4 storage/backup protocol, Phase 5 desktop foundation, Phase 6 backup engine, Phase 7 restore, Phase 8 billing, Phase 9 web surfaces/admin, Phase 10 S3/retention/DR, Phase 11 hardening/beta, Phase 12 launch.

## 12. Technical risks

| Risk | Impact | Mitigation |
|------|--------|------------|
| Tally live-data inconsistency | Corrupt or unusable backups | VSS default, strict closed mode, documented-provenance native export only if verified, guided post-restore validation; never claim application consistency |
| Duplicate storage / runaway usage | Cost, quota errors | Per-tenant content addressing, refcounts, usage reconciliation, dry-run GC, alerts on drift |
| Interrupted uploads | Failed or partial snapshots | Resumable runs, durable chunk receipt, idempotent commit, local resume journal, idle expiry |
| Corrupted restores | Customer data loss | Hash verification at upload, storage scrub, restore staging verification, safety snapshot, automatic rollback |
| Cross-tenant access | Legal and commercial failure | Policy + scope, explicit isolation tests, no client tenant IDs, penetration test |
| Single VPS failure | Outage/data loss | S3 replication, DB dumps, tested DR runbook |
| macOS development host | Cannot build WPF/service locally | Windows VM or `windows-latest` CI; keep engine logic platform-neutral |
| Scope creep into sync | Delayed launch | Sync explicitly post-v1, separate module and ADR required |
| Laravel version drift | Support gap | Laravel 13 baseline (ADR-0003); verify package compatibility before production |
| Payment/tax compliance | Legal exposure | Explicit GST fields, signature-verified webhooks, professional review |
