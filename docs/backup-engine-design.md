# Backup Engine Design

**Status:** Authoritative design for capture, upload, and restore. Version 1.0 — 2026-12-10.
**Scope:** `FolderSync.Core` (platform-neutral logic) and `FolderSync.Service` (Windows capture).
**Related:** [desktop-architecture.md](desktop-architecture.md), [storage-architecture.md](storage-architecture.md), [api-specification.md](api-specification.md), [database-design.md](database-design.md).

This document defines how data moves from a Windows machine into immutable server snapshots and back again. Backup is one-way with on-demand restore. Two-way synchronization is explicitly out of scope.

## 1. Engine pipeline

```mermaid
flowchart TD
    A["Trigger<br/>schedule / manual"] --> B["Validate entitlement + quota<br/>(API start run)"]
    B --> C["Acquire source<br/>VSS / strict-closed / plain folder"]
    C --> D["Scan entries<br/>streaming async enumerable"]
    D --> E["Chunk content<br/>FastCDC + SHA-256 + zstd"]
    E --> F["Manifest builder<br/>canonical JSON"]
    F --> G["Chunk check (batches)"]
    G --> H["Upload missing chunks<br/>parallel, bounded"]
    H --> I["Upload manifest<br/>resumable parts"]
    I --> J["Commit snapshot<br/>server transaction"]
    J --> K["Post-commit workers<br/>S3, retention, index"]
```

Failure at any stage leaves the run resumable or failed with a specific code. A failed run never produces a visible snapshot.

## 2. Source acquisition strategies

`ISourceCapture` implementations return a stable path from which scanning occurs, plus provenance metadata.

| Implementation | Used for | Consistency | Availability |
|----------------|----------|-------------|--------------|
| `PlainFolderCapture` | `backup_sets.type = folder` | Filesystem-level; locked files skipped and reported | v1 |
| `VssVolumeCapture` | `type = tally`, default live mode | Point-in-time **crash-consistent** volume image unless writer participation is proven | v1 |
| `StrictClosedCapture` | `type = tally`, strict mode | Requires Tally closed; consistent file set | v1 |
| `VerifiedNativeExportCapture` | Tally, only after per-version verification | Whatever the documented export guarantees | Beta gate; not assumed |

### Hard rules for Tally

- No Tally API, CLI command, COM automation, or vendor integration is invented. The engine does not claim capabilities that have not been verified against a specific Tally version.
- A documented native export mechanism may be used only when:
  1. it is documented for the detected Tally version,
  2. its command and outputs have been recorded in an ADR,
  3. it is enabled by configuration per tenant, and
  4. the resulting artifact is hash-verified and its provenance recorded.
- The default for a running Tally system is VSS. The UI must state that VSS without proven writer participation yields a crash-consistent image, not an application-consistent one.
- "Strict mode" requires Tally to be closed. If Tally processes are detected, the run fails with `tally.running_strict_mode_required` and a clear message.
- Snapshot provenance fields (`capture_method`, `consistency_note`) are mandatory and must be truthful. `verified_native_export` may only be written when the conditions above are met.

### VSS workflow

1. Resolve the volume containing the configured Tally data directory.
2. Create a shadow copy of that volume (non-persistent backup context, or client-accessible context if required by the copy method).
3. Enumerate and read files from the shadow device path. Do not read the live directory during this phase.
4. Release the shadow copy after scanning/chunking completes. Do not hold it for the entire upload.
5. If shadow creation fails, fail the run with `vss.snapshot_failed`. Do not silently fall back to live copying.

### Locked files and change detection

- A locked file under `PlainFolderCapture` is skipped, counted in `skipped_locked`, and reported in the run result. It is never silently omitted.
- During capture, if a source file's size or last-write time changes after it has been read, the run retries that file from the same stable source once; if it still changes, the run fails with `source.changed_during_capture`.
- The engine never mixes versions of the same file within one snapshot.

## 3. General folder workflow

1. Validate `source_path` locally (exists, readable, not the restore target, not a reparse point loop).
2. Apply include/exclude rules from the backup set. Rules are normalized and validated server-side when saved.
3. Use `PlainFolderCapture`; no VSS required.
4. Skip locked files with explicit reporting.
5. Follow the same chunking, manifest, upload, and commit pipeline as Tally.

Exclude defaults should cover common temporary/cache patterns, but the effective rule set must be visible in the UI so users know what is not protected.

## 4. Chunking

- Algorithm: FastCDC, target average 1 MiB, bounded min/max (configure in one place; tune with real Tally data during Phase 6).
- Hash: SHA-256 over **plaintext** chunk bytes. Compression never changes the content address.
- Compression: Zstandard with bounded window and output size, applied before upload.
- Each chunk carries `(sha256, plain_size, compressed_size)` in the manifest.
- Streaming: files are read in bounded buffers; a large file never loads fully into memory.
- Deduplication: identical plaintext chunks within a tenant collapse to one physical object. This is effective across Tally snapshots because small changes shift only a few chunks with content-defined chunking.
- Golden tests pin chunk boundaries for fixed byte patterns so dedupe behavior is stable across releases.

## 5. Upload state machine (local view)

```mermaid
stateDiagram-v2
    [*] --> queued: schedule/manual trigger
    queued --> acquiring: source capture start
    acquiring --> scanning: stable source ready
    scanning --> chunking
    chunking --> checking: batch hashes
    checking --> uploading: missing hashes returned
    uploading --> manifest: all chunks stored
    manifest --> committing
    committing --> completed: server commit OK
    committing --> retrying: transient failure
    retrying --> uploading: resume via GET run
    acquiring --> failed: capture error
    scanning --> failed
    chunking --> failed
    uploading --> canceled: user cancel
    failed --> [*]
    canceled --> [*]
    completed --> [*]
```

Resume rules:
- After a process kill or reboot, read `RunQueue` from SQLite, call `GET /backup-runs/{run}`, and skip chunks the server already has.
- Upload state keys are `(run_uuid, sha256)`; re-uploading is idempotent on the server.
- A run that exceeds its idle expiry cannot be resumed; start a new run with a new idempotency key.
- Cancellation is checked at chunk boundaries; a partial run is aborted through the API.

### Concurrency and bandwidth

- Bounded parallelism (default 4 concurrent chunk uploads, configurable per device).
- Per-device bandwidth ceiling configurable in the UI; implemented with a token-bucket throttle in `ApiClient`.
- Backoff with jitter on 429/5xx using `Retry-After` when provided.
- Never retry on validation or policy errors (`422/403`); surface them immediately.

## 6. Manifest schema and validation

Canonical JSON (keys sorted, no insignificant whitespace), zstd-compressed. Schema version 1 is defined in [desktop-architecture.md](desktop-architecture.md), section 3.

Client-side validation before upload:
- Every `path` passes `RelativePathRules`.
- Every chunk hash is 64 lowercase hex characters.
- Chunk `plain_size` values sum to file `size`.
- `file_sha256` is computed over reconstructed plaintext and matches.
- `capture_method` is one of the allowed values and matches what actually happened.

Server-side validation at manifest completion and commit:
- Manifest hash matches bytes.
- Uncompressed size within configured bound (default 50 MB).
- Schema version supported.
- Every path passes the same rules.
- Every referenced chunk exists for the same tenant and is attached to the run or already stored for the tenant.
- Quota re-check and transactional refcount updates.

## 7. Restore pipeline

```mermaid
flowchart TD
    A["User selects snapshot + paths"] --> B["Server creates restore job<br/>ownership + device checks"]
    B --> C["Client downloads chunks<br/>short-lived scoped URLs"]
    C --> D["Verify each chunk SHA-256"]
    D --> E["Reconstruct into staging directory"]
    E --> F["Verify whole-file SHA-256<br/>against manifest"]
    F -->|passed| G{"Conflict policy"}
    F -->|failed| H["Fail restore, keep staging for diagnosis"]
    G -->|fail| I["Abort if target exists"]
    G -->|restore_to_new_folder| J["Apply into new folder"]
    G -->|replace_after_confirmation| K["Move existing data to rollback folder"]
    J --> L["Tally: guided data validation"]
    K --> L
    L --> M["Report verification result + audit"]
    K -->|validation failed| N["Automatic rollback"]
```

Rules:
- Never silently overwrite. `conflict_policy = fail` is the default.
- Staging is a separate directory on the target machine; verification happens before any write to the destination.
- Whole-file hashes are verified against the manifest, not just per-chunk hashes.
- On any failure after destination writes begin, restore from the safety snapshot/rollback folder and report `verification_result = failed`.
- For Tally: require Tally to be stopped, take a safety snapshot of the current data directory, restore, verify, then run the documented validation procedure for that Tally version. Do not declare success based only on file counts.
- A failed restore leaves the original data intact or restored. There is no acceptable outcome where the customer loses their current data because a restore failed.

## 8. Integrity and error taxonomy

Integrity checkpoints:
1. Client hashes plaintext chunk before upload.
2. Server decompresses with bounds and re-hashes before storing.
3. Storage scrubber periodically re-verifies stored chunks against their hash.
4. Restore verifies each chunk and every whole file.
5. Manifest hash verified on write and read.

Stable local error codes (add to code enum, do not use free-form strings):

| Code | Meaning | Retryable |
|------|---------|-----------|
| `vss.snapshot_failed` | Shadow copy creation failed | Yes, after operator action |
| `tally.running_strict_mode_required` | Tally running in strict mode | No |
| `source.changed_during_capture` | Source changed mid-scan | Yes, new run |
| `source.file_locked` | File locked; skipped and counted | No |
| `path.invalid` | Path rejected by rules | No |
| `manifest.invalid` | Manifest validation failed | No |
| `chunk.hash_mismatch` | Local hash mismatch before upload | No |
| `upload.transient` | Network/5xx failure | Yes |
| `restore.verification_failed` | Hash verification failed during restore | No |
| `restore.conflict` | Target exists under `fail` policy | No |

## 9. Two-way synchronization boundary

No sync logic exists in v1. Specifically, the engine does not:
- watch for changes and push them back automatically,
- maintain per-file version vectors or tombstones,
- propagate deletes between machines,
- suppress echo loops from its own writes,
- resolve conflicting edits from two machines.

Those features require a separate module, schema, and ADR. Adding any of them implicitly through "restore then upload" behavior is prohibited.

## 10. Testing strategy

- Unit: FastCDC boundaries, path rules, manifest schema, planners, state transitions, error mapping.
- Golden files: fixed byte patterns produce identical chunks and hashes across releases.
- Integration (Windows): VSS capture from a test volume, locked file handling, IPC-triggered run.
- Failure injection: kill process mid-upload, corrupt one chunk, truncate manifest, expire run mid-flight, simulate 429/500, fill disk, revoke token mid-run.
- Protocol: headless console client completes backup and restore against a local API without WPF.
- Performance: large synthetic folder and Tally-like data set to tune chunk size and concurrency.

## 11. Risks

| Risk | Impact | Mitigation |
|------|--------|------------|
| Tally live-data inconsistency | Unusable backup | VSS default, strict mode, provenance, guided validation; no invented Tally APIs |
| Duplicate storage | Cost/quota errors | Content-defined chunking, per-tenant dedupe, refcounts, usage reconciliation |
| Interrupted upload | Failed run | Durable server receipt, local journal, idempotent commit, idle expiry |
| Corrupted restore | Customer data loss | Multi-stage hash verification, staging, safety snapshot, rollback |
| Source changed during capture | Mixed-version snapshot | Detect and retry once from stable source, then fail |
| Locked files | Silent data gap | Explicit skip count and UI visibility |
| Sync creep | Architectural drift | Explicit boundary; separate ADR required |
