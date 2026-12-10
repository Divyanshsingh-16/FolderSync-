# Storage Architecture

**Status:** Authoritative design for primary and offsite storage. Version 1.0 — 2026-12-10.
**Related:** [database-design.md](database-design.md), [backup-engine-design.md](backup-engine-design.md), [system-architecture.md](system-architecture.md).

This document defines how bytes are stored, deduplicated, versioned, replicated, retained, and collected. MySQL holds metadata; the storage volume and S3 hold bytes. The desktop client never accesses either directly.

## 1. Storage tiers

| Tier | Technology | Role | Access |
|------|------------|------|--------|
| Hot | VPS local disk (encrypted volume) | Authoritative primary copy, upload target, restore source | Laravel API only |
| Offsite | S3-compatible object storage | Verifiable replica, disaster recovery, DB dumps | Horizon workers only |
| Local client | SQLite + temp files | Resume journal and restore staging | Windows service only |

## 2. Layout

Primary volume:

```
/srv/foldersync/
├── blobs/{tenant_shard}/{aa}/{bb}/{sha256}.zst
├── manifests/{tenant_shard}/{aa}/{bb}/{sha256}.json.zst
├── uploads/{run_id}/...
├── staging/{restore_id}/...      # server-side temporary only if needed
└── quarantine/{tenant_shard}/{sha256}.zst
```

`tenant_shard` is derived from the tenant UUID (first two hex characters), not from a client-supplied value. `aa`/`bb` are the first four hex characters of the SHA-256 split for directory fanout.

S3 bucket:

```
foldersync-prod/
├── tenants/{tenant_uuid}/chunks/{aa}/{bb}/{sha256}.zst
├── tenants/{tenant_uuid}/manifests/{sha256}.json.zst
├── db-backups/{date}/...
└── quarantine/...
```

Bucket settings: versioning enabled, server-side encryption, TLS-only policy, no public access, lifecycle rules that never expire current object versions automatically.

## 3. Content addressing and deduplication

- A chunk's address is `SHA-256(plaintext)`. The stored object is zstd-compressed bytes under that address.
- Uniqueness is `(tenant_id, sha256)`. Two tenants with identical data store separate physical objects. This is intentional: global dedupe leaks information and complicates ownership and deletion.
- Within a tenant, identical chunks across files and snapshots share one physical object. `chunks.ref_count` counts distinct snapshot references (not file occurrences within one snapshot unless the same chunk appears multiple times; the manifest is the authority on multiplicity).
- Manifests are also content-addressed by SHA-256 of their compressed bytes and stored once per tenant.
- File versioning is snapshot-based: each snapshot's manifest lists the complete file set and chunk references at a point in time. There is no mutable "current version" pointer; the UI derives the latest snapshot per backup set.

```mermaid
flowchart LR
    F1["File version 1"] --> C1["chunk A"]
    F1 --> C2["chunk B"]
    F2["File version 2"] --> C1
    F2 --> C3["chunk C"]
    C1 --> P["Primary object A"]
    C2 --> P2["Primary object B"]
    C3 --> P3["Primary object C"]
    P --> S["S3 replica A"]
```

## 4. Write path (upload)

1. API authenticates device, validates run ownership, state, quota, size limits.
2. Stream request body to a temp file under `uploads/{run_id}/`.
3. Decompress with bounded zstd window and maximum plaintext size.
4. Compute SHA-256 over plaintext; compare with declared hash and size. On mismatch: delete temp file, return `chunk_hash_mismatch`, audit.
5. If `(tenant_id, sha256)` already exists: delete temp file, return `deduplicated: true`, link run to existing chunk.
6. Otherwise: `fsync` temp file, atomic rename to final path. Never overwrite an existing object (rename with no-clobber semantics).
7. Insert/update `chunks`, `chunk_locations(primary, available)`, and `backup_run_chunks` in a transaction. Return success only after DB commit.

Crash safety: partial temp files are harmless and cleaned by a sweeper. A chunk is visible only after atomic rename and DB commit.

## 5. Snapshot commit and reference counting

`POST /backup-runs/{run}/commit` performs:

```mermaid
sequenceDiagram
    participant C as Client
    participant A as Laravel API
    participant M as MySQL
    participant F as Filesystem

    C->>A: commit(manifest_sha256, Idempotency-Key)
    A->>M: BEGIN TRANSACTION
    A->>F: Verify manifest bytes vs hash
    A->>F: Parse manifest with size/schema limits
    A->>M: Validate every chunk hash owned by tenant and attached to run
    A->>M: Re-check quota
    A->>M: INSERT snapshot (immutable fields)
    A->>M: Increment chunks.ref_count for distinct referenced hashes
    A->>M: UPDATE storage_usage
    A->>M: UPDATE run -> completed
    A->>M: INSERT audit_logs
    A->>M: COMMIT
    A-->>C: snapshot uuid
```

Idempotency: the key is stored with a request fingerprint. Replay returns the same snapshot; a different payload with the same key returns `409 idempotency_conflict`. A failure before COMMIT leaves no snapshot; a failure after COMMIT is replayed safely.

## 6. Retention

Resolution order: backup-set override → tenant override → plan default.

Supported policy shapes:
- Age-based: keep snapshots for N days.
- GFS: keep N daily, M weekly, K monthly snapshots, with max age.
- Legal hold: any snapshot with `legal_hold = true` is never purged.

Rules:
- `snapshots.expires_at` is computed at commit. Policy changes may recompute it but never silently shorten it without notification and an audit entry.
- Purge requires: expired, no legal hold, not the final remaining snapshot of a backup set unless the user explicitly requested it, and a notification window (default 30 days) for final snapshots.
- Subscription expiry freezes retention pruning. It never purges data.
- Customer-requested deletion is explicit, confirmed in the UI, audited, and still blocked by legal hold.

## 7. Garbage collection

Two layers, both idempotent and dry-runnable.

### Incremental GC (daily)

Candidates: `chunks` with `ref_count = 0`, `state = unreferenced`, and unchanged for longer than the grace period (default 14 days), with no open run referencing them and no legal hold affecting them.

Steps:
1. Mark candidates in a bounded batch.
2. Verify again that `ref_count = 0`.
3. Set `state = deleting` with timestamp.
4. Delete primary object if present; delete S3 object after verification of intent. A missing object is treated as success.
5. Set `state = deleted`, write audit entries, adjust `storage_usage` reconciliation queue.

### Deep GC (weekly/monthly)

1. Walk all retained manifests (active + legal hold, excluding purging/purged).
2. Rebuild the true reference set per tenant.
3. Compare with `chunks.ref_count`; report drift.
4. If drift exceeds a configured threshold, page an operator and stop before deletion.
5. Otherwise reconcile counts and then run incremental GC.

Safety invariants:
- A chunk referenced by any retained manifest is never deleted.
- GC never runs inside a user-facing request; it is a queue job with bounded batch size.
- Dry-run mode is the default in staging and available in production via an artisan command.
- Legal hold and subscription expiry both block deletion.
- Every deletion is auditable with tenant, hash, reason, and job ID.

## 8. S3 replication

```mermaid
flowchart LR
    API["API commit"] --> Q[("Redis queue")]
    Q --> R["ReplicateChunk job"]
    R --> P["Read primary"]
    R --> S3["PutObject<br/>SSE + versioning"]
    R --> V["Verify size + checksum"]
    V --> DB[("chunk_locations.state = available")]
    R -.->|"retry with backoff"| Q
```

- One job per chunk (batched where efficient), dispatched after commit.
- Read primary, upload to S3 with server-side encryption, verify size and checksum, then mark replica `available`.
- Failures retry with exponential backoff; exhausted jobs go to `failed_jobs` and alert.
- Reads fall back to S3 only when the primary object is missing or fails verification. The fallback is recorded and alerted.
- Replication backlog is monitored; a stale replica ratio triggers alerting before DR is needed.
- Nightly MySQL dumps and binlogs go to the same bucket under `db-backups/`.

## 9. Integrity scrub

- A scheduled job samples or walks chunks, re-reads the primary object, decompresses with bounds, and verifies SHA-256.
- On corruption: mark `chunks.corrupt_at`, quarantine the bad object (move, never delete in place), attempt repair from S3, and re-verify. If neither copy verifies, alert and mark the affected snapshots for operator review. Never silently serve corrupt bytes.
- Scrub results are audited and included in health metrics.

## 10. Quota accounting

- `storage_usage.used_bytes` = sum of `chunks.stored_size` for chunks reachable from non-purged, non-expired-purging snapshots of that tenant.
- Updated transactionally at commit and at purge; reconciled nightly from manifests.
- Quota is checked before accepting a run and again at commit.
- Over-quota blocks new backups only. Restores, browsing, and access to existing data are never blocked.
- Alerts at 80/90/95% usage; notification emails are transactional and audited.

## 11. Disaster recovery

| Scenario | Response |
|----------|----------|
| Primary disk loss | Restore MySQL from S3 dump/binlogs, re-point storage to S3 replicas, rebuild primary lazily on demand, verify with a restore drill |
| S3 outage | Primary remains authoritative; pause replication jobs with backoff; resume replication after recovery |
| Corrupted chunk | Quarantine, repair from other replica, re-verify; alert if both copies fail |
| Accidental snapshot purge | Legal hold / audit review; recovery from S3 versioned objects where available |
| MySQL loss | Restore from dump + binlogs; reconcile usage and replication state from storage |

DR procedures belong in `docs/runbooks/` and must be exercised: quarterly metadata restore drill, quarterly end-to-end restore drill with real Tally data, and at least one primary-disk-loss simulation before launch.

## 12. Risks

| Risk | Mitigation |
|------|------------|
| Duplicate storage | Per-tenant content addressing, refcounts, usage reconciliation, drift alerts |
| GC deletes live data | Refcount + mark-and-sweep + grace period + dry-run + legal hold + drills |
| Interrupted upload | Temp files, atomic rename, DB commit ordering, idempotent retry |
| Corrupted restore | Verify at every stage, quarantine, repair from replica |
| Replica drift | Checksum verification, backlog monitoring, periodic sweep |
| Single VPS failure | S3 replication, DB dumps, tested DR |
| Quota miscount | Transactional updates plus nightly reconciliation |
