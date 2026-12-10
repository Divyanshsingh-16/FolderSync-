# Backup Protocol

## Goals

- Resumable across network failures and machine reboots.
- Content-addressed deduplication per tenant.
- Server-side integrity verification.
- Immutable snapshots: a run either commits completely or not at all.
- No client-trusted ownership or tenant identity.

## Chunking and manifest

- **Chunker:** FastCDC, target average 1 MiB, bounded minimum/maximum (tuned against real Tally data in Phase 6).
- **Hash:** SHA-256 over the plaintext chunk.
- **Compression:** Zstandard before upload; the hash is always of the plaintext.
- **Manifest:** canonical JSON, zstd-compressed, content-addressed by its own SHA-256. Each file entry records relative path, type, size, mtime, mode where relevant, whole-file SHA-256, and an ordered list of chunk hashes with offsets. Symlinks record their target and are never followed during scan.
- **Path rules:** relative paths only, no `..` segments, no absolute paths, no Windows reserved names, no alternate data streams. Validated on the client and again on the server at commit and restore.

## Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| POST | `/api/v1/backup-sets/{set}/runs` | Start a run (requires `Idempotency-Key`, entitlement, quota, device ownership) |
| GET | `/api/v1/backup-runs/{run}` | Resume/status: committed chunks, remaining work, state |
| POST | `/api/v1/backup-runs/{run}/chunks/check` | Batch hash existence check; returns missing hashes only |
| PUT | `/api/v1/backup-runs/{run}/chunks/{sha256}` | Upload one chunk; idempotent |
| PUT | `/api/v1/backup-runs/{run}/manifest` | Resumable manifest upload |
| POST | `/api/v1/backup-runs/{run}/commit` | Validate and atomically create the snapshot |
| POST | `/api/v1/backup-runs/{run}/abort` | Abandon the run |

## Sequence

1. **Start.** Client requests a run with the backup set, device identity, and an idempotency key. Server validates device ownership, backup-set ownership, plan entitlement, quota headroom, and schedule. Response includes run ID, limits (max chunk size, max manifest size), and expiry.
2. **Scan.** Client captures the source (VSS shadow copy for Tally or locked files), enumerates entries, and chunks file content. The manifest is built in a streaming fashion to bound memory.
3. **Check.** Client sends hashes in batches (bounded count and payload). Server returns only hashes it does not already hold for this tenant. Existing chunks are linked to the run.
4. **Upload.** Client uploads missing chunks with bounded parallelism. For each chunk the server:
   - verifies the run belongs to the device/tenant and is open;
   - enforces declared plaintext size and compression bounds;
   - streams to a temp file while hashing the decompressed plaintext;
   - rejects on hash mismatch or limit violation;
   - deduplicates within the tenant and atomically stores the chunk;
   - records the chunk as received by the run.
5. **Manifest.** Client uploads the compressed manifest in resumable parts. Server verifies the manifest hash, parses within limits, validates every entry path and every referenced chunk (owned by tenant, received or already stored by this run), and stores it content-addressed.
6. **Commit.** In one transaction: re-check quota, create the immutable snapshot row, increment refcounts, update storage usage, mark the run complete. Repeating commit with the same idempotency key returns the same snapshot.
7. **Post-commit.** Horizon replicates chunks to S3, verifies replicas, computes retention, builds the entry index, and emits notifications.

## Failure and resume

- A run has states: `open`, `uploading`, `committing`, `completed`, `failed`, `aborted`, `expired`.
- Chunks received are durable before the upload request returns success.
- After a crash, the client re-queries the run and skips already-received chunks.
- Runs expire after a configured idle window. Their orphaned chunks are collected after the GC grace period.
- Commit is never partial: validation failures leave the run open or failed with a specific error code.
- Server errors include retryable hints (`retry_after`, `retryable` boolean).

## Integrity

- Every chunk is verified on receipt; stored chunks are re-verified by a background scrub job.
- Manifests are verified against their content hash on write and on read.
- Restore re-verifies chunk and whole-file hashes before applying.
- A snapshot's manifest is immutable; its chunk set is fixed at commit.

## Client responsibilities

- Bound memory when scanning and chunking large files (streaming).
- Persist upload state locally for resume after reboot.
- Never upload a chunk whose hash does not match the bytes it is sending.
- Detect source changes during a run and either retry the affected file from the shadow copy or fail the run with a clear message; never mix inconsistent file versions.
