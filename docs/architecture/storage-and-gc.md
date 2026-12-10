# Storage and Garbage Collection

## Layout

Primary disk (hot path):

```
/srv/foldersync/
├── blobs/{tenant_shard}/{aa}/{bb}/{sha256}.zst
├── manifests/{tenant_shard}/{aa}/{bb}/{sha256}.json.zst
├── uploads/{run_id}/{temp files}
└── restores/{restore_id}/{staging}
```

S3-compatible (offsite):

```
foldersync-prod/
├── tenants/{tenant_uuid}/chunks/{aa}/{bb}/{sha256}.zst
├── tenants/{tenant_uuid}/manifests/{sha256}.json.zst
├── db-backups/{date}/...
└── restores/... (short-lived restore artifacts only if needed)
```

Tenant-scoped paths make forensic ownership checks possible. Server-side encryption is enabled on the bucket.

## Chunk lifecycle

`pending` → `stored` (primary verified) → `replicated` (S3 copy verified) → `unreferenced` → `deleted`

- Writes: temp file → hash verify → fsync → atomic rename. Never overwrite an existing chunk.
- `ref_count` is incremented in the same transaction as snapshot commit.
- When a snapshot is purged, its manifest is streamed and each referenced chunk's refcount is decremented.
- A chunk is eligible for deletion only when `ref_count = 0`, it is older than the grace period (default 14 days), no legal hold applies, and no open run references it.

## Garbage collection

Two layers:

1. **Daily incremental GC** using refcounts and grace period. Deletes in small batches, records every deletion in the audit log, and supports dry-run.
2. **Periodic deep GC** (weekly/monthly): walks all retained manifests, rebuilds the authoritative reference set, reports and reconciles refcount drift, and only then deletes candidates. Runs dry-run first and pages results to an operator if the drift exceeds a threshold.

Safety invariants:

- GC never touches chunks referenced by any retained manifest.
- GC is paused for a tenant with a legal hold.
- Subscription expiry freezes retention pruning; it never triggers deletion.
- Deletion is soft in the database first (`state = unreferenced`, timestamp), physical unlink happens after the grace period.
- GC jobs are idempotent and crash-safe: a missing file with a recorded deletion is not an error.

## Retention

- Retention resolves from plan defaults, backup-set override, then tenant override.
- Supports simple age-based and GFS (daily/weekly/monthly) policies.
- `snapshots.expires_at` is computed at commit and may be recomputed only by policy changes, never shortened silently. Changes are audited and notified.
- A snapshot is purged only when expired, not under legal hold, and after a notification window (default 30 days) for the final snapshot of a backup set.
- Customer-requested deletion is explicit, confirmed, and audited; it still respects legal holds.
- Data is never deleted merely because a subscription expired. Expired tenants are read-only for new backups; restore remains available.

## S3 replication

- Horizon job copies each chunk after commit, verifies checksum and size, then marks the replica `replicated`.
- Retries with backoff; failures are alerted.
- Reads fall back to S3 if the primary copy is missing or fails verification.
- The bucket has versioning enabled; lifecycle rules never expire current objects automatically.
- Metadata database dumps and binlogs are uploaded nightly.

## Quota and usage

- `storage_usage.used_bytes` counts deduplicated, compressed stored bytes attributable to the tenant.
- It is updated transactionally at commit and reconciled by a scheduled job from chunks and manifests.
- Quota is enforced before accepting new chunks and again at commit. Over-quota blocks new backups, never restores or access to existing data.

## Disaster recovery

- Primary disk loss: restore metadata DB from S3 dump, point storage at S3 replica, rebuild local cache on demand.
- S3 loss: primary disk remains authoritative; re-replication after bucket recovery.
- Corrupted chunk: detect by scrub, restore from the other replica, quarantine the corrupt copy.
- Restore drills are scheduled and their results recorded in `docs/runbooks/`.
