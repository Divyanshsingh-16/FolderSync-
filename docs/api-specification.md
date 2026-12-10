# API Specification

**Status:** Authoritative REST contract for v1. Version 1.0 — 2026-12-10.
**Base URL:** `https://<host>/api/v1`
**Related:** [system-architecture.md](system-architecture.md), [database-design.md](database-design.md), [security-architecture.md](security-architecture.md), [backup-engine-design.md](backup-engine-design.md).

This document defines the HTTP contract between the React SPA, the Windows client, and the Laravel API. OpenAPI 3.1 is generated from this contract and stored in `docs/api/openapi.yaml` when Phase 3 begins. TypeScript types are generated from it; the C# client is hand-written and validated against it in integration tests.

## 1. General rules

- Transport: HTTPS only. TLS 1.2+.
- Content type: `application/json; charset=utf-8`. Binary chunk bodies: `application/octet-stream`.
- Field names: `snake_case`. Timestamps: ISO 8601 UTC (`2026-01-31T12:00:00Z`).
- Resource IDs in JSON are the public `uuid` values, not internal auto-increment IDs.
- Unknown query parameters are rejected with `422 validation_failed`.
- Cursor pagination: `?cursor=<opaque>&limit=<n>` (max 100), response `{ data: [...], next_cursor: ...|null }`.
- `Idempotency-Key` header is required on the mutations marked below. Keys are scoped to `(tenant_id, endpoint)`. Reuse with a different request fingerprint returns `409 idempotency_conflict`.
- Every response includes `X-Request-Id`. Problem details include `request_id`.

### Authentication matrix

| Endpoint group | Auth | Extra requirement |
|----------------|------|-------------------|
| `auth/register`, `auth/login`, `auth/token`, `auth/forgot-password`, `auth/reset-password` | None | Stateful browser endpoints require Origin + session; desktop uses `auth/token` |
| `auth/me`, `auth/logout`, `auth/email/*`, `invitations/*/accept` | User (session or bearer) | |
| `tenants/*` (web) | User session | Tenant policy via `ResolveTenant`; bearer users may be denied stateful routes |
| `devices/*`, `backup-sets/*`, `backup-runs/*`, `snapshots/*`, `restores/*`, `usage` | Device token or user session | Device-scoped actions must match `device_id` from token |
| `admin/v1/*` | Staff role in addition to auth | Separate route group, always audited |
| `webhooks/*` | Provider signature | No user auth |

### Problem detail format

```json
{
  "type": "https://api.foldersync.cloud/problems/storage_quota_exceeded",
  "title": "Storage quota exceeded",
  "status": 422,
  "code": "storage_quota_exceeded",
  "detail": "The backup would exceed the tenant storage quota.",
  "request_id": "01JPM8..."
}
```

Validation errors add `"errors": { "field": ["message"] }`.

### Stable error codes

| Code | HTTP | Meaning |
|------|------|---------|
| `validation_failed` | 422 | Request failed validation |
| `unauthenticated` | 401 | Missing/invalid credentials |
| `forbidden` | 403 | Policy denied the action |
| `not_found` | 404 | Resource missing or not owned |
| `idempotency_conflict` | 409 | Key reused with different payload |
| `invalid_state` | 409 | Resource state does not allow action |
| `storage_quota_exceeded` | 422 | New backup would exceed quota |
| `device_limit_reached` | 422 | Plan device limit reached |
| `subscription_inactive` | 403 | New backup/device registration blocked by subscription state |
| `chunk_hash_mismatch` | 422 | Uploaded bytes do not match declared SHA-256 |
| `manifest_invalid` | 422 | Manifest schema, path, or reference validation failed |
| `retryable_conflict` | 409 | Concurrent modification; client may retry |
| `too_many_requests` | 429 | Rate limit exceeded |
| `internal_error` | 500 | Unexpected failure; report `request_id` |

Every error response with `retryable` semantics includes a `retryable` boolean and optional `retry_after` seconds in `details`.

## 2. Implemented in Phase 1

These routes exist in `routes/api.php` and are covered by tests in `tests/Feature/`. The machine-readable contract is [openapi.yaml](openapi.yaml). Tenant routes use the public UUID (`{tenant:uuid}`), not the internal numeric ID.

| Method | Path | Purpose | Auth |
|--------|------|---------|------|
| POST | `/auth/register` | Create user + tenant + owner membership + trial subscription + usage record | Stateful |
| POST | `/auth/login` | Session login | Stateful |
| POST | `/auth/token` | Bootstrap token for desktop (`device:register` ability) | None |
| POST | `/auth/forgot-password` | Send reset link | None |
| POST | `/auth/reset-password` | Reset with signed token | None |
| GET | `/auth/me` | Profile, tenants, active tenant | User |
| PATCH | `/auth/me` | Update name/email | User |
| POST | `/auth/logout` | Session logout or current-token revoke | User |
| DELETE | `/auth/tokens/current` | Revoke the current bearer token | Bearer |
| GET | `/auth/email/verify/{id}/{hash}` | Signed email verification | User |
| POST | `/auth/email/verification-notification` | Resend verification | User |
| POST | `/invitations/{token}/accept` | Accept invitation | User |
| POST | `/tenants` | Create an additional workspace | User |
| GET | `/tenants/{tenant}` | Tenant detail | User + policy |
| PATCH | `/tenants/{tenant}` | Update tenant | User + policy |
| GET | `/tenants/{tenant}/members` | List members | User + policy |
| PATCH | `/tenants/{tenant}/members/{member}` | Change role | User + policy |
| DELETE | `/tenants/{tenant}/members/{member}` | Remove member | User + policy |
| GET | `/tenants/{tenant}/invitations` | List pending invitations | User + policy |
| POST | `/tenants/{tenant}/invitations` | Invite member | User + policy |
| DELETE | `/tenants/{tenant}/invitations/{invitation}` | Revoke invitation | User + policy |
| POST | `/devices/register` | Exchange bootstrap token for device + scoped token | Bootstrap token |
| GET | `/devices` | List active devices in the active tenant | User/device token |
| GET | `/devices/{device}` | Device detail | User/device token |
| PATCH | `/devices/{device}` | Rename device | Owner/admin session |
| POST | `/devices/{device}/heartbeat` | Update last_seen_at and version | Device token or operator |
| DELETE | `/devices/{device}` | Revoke device and delete its tokens | Owner/admin session |
| GET | `/plans` | List available plans | User |
| GET | `/subscription` | Active tenant subscription, plan, and usage | User |
| GET | `/tenants/{tenant}/subscription` | Subscription for a specific tenant | User + policy |

`POST /auth/register` example:

```json
{
  "name": "Divyansh Sharma",
  "email": "divyansh@example.com",
  "password": "StrongPass123",
  "password_confirmation": "StrongPass123",
  "company_name": "Acme Traders",
  "timezone": "Asia/Kolkata"
}
```

Response `201`: `{ "data": { "id": "...", "name": "...", "email": "...", "tenants": [{ "id": "...", "role": "owner" }] } }`.

`POST /auth/token` response `200`: `{ "token": "<plaintext once>", "user": { ... } }`. The returned token has only `device:register` ability and must be exchanged at device registration.

## 3. Devices

Implemented in Phase 1. Device tokens carry abilities `backup:write`, `restore:read`, `device:heartbeat`, and `device:read`. A device token may only view and heartbeat its own device; rename and revoke require an owner/admin session.

| Method | Path | Purpose |
|--------|------|---------|
| POST | `/devices/register` | Exchange bootstrap token for device + scoped token |
| GET | `/devices` | List tenant devices (device token sees only itself) |
| GET | `/devices/{device}` | Device detail |
| POST | `/devices/{device}/heartbeat` | Update version/last_seen |
| PATCH | `/devices/{device}` | Rename device |
| DELETE | `/devices/{device}` | Revoke device and delete its tokens |

`POST /devices/register` request:

```json
{
  "device_name": "Office-PC-01",
  "machine_fingerprint_hash": "<64 hex chars>",
  "os_version": "Windows 11 23H2",
  "client_version": "1.0.0.0"
}
```

Sent with the bootstrap bearer token. Response `201`:

```json
{
  "device": { "uuid": "...", "name": "Office-PC-01", "status": "active" },
  "token": "<plaintext once>",
  "abilities": ["backup:write", "restore:read", "device:heartbeat"]
}
```

Rules:
- The server validates tenant membership from the token; no `tenant_id` in the body.
- Enforce plan `max_devices` before creating the device.
- The bootstrap token is deleted after successful registration.
- Re-registration of the same fingerprint is allowed only by an explicit user action and revokes the old token.

## 4. Backup sets and schedules (Phase 3)

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/devices/{device}/backup-sets` | List sets for a device |
| POST | `/devices/{device}/backup-sets` | Create set (type `tally` or `folder`) |
| GET | `/backup-sets/{set}` | Detail |
| PATCH | `/backup-sets/{set}` | Update configuration |
| POST | `/backup-sets/{set}/pause` | Pause |
| DELETE | `/backup-sets/{set}` | Delete configuration only; never deletes snapshots |
| PUT | `/backup-sets/{set}/schedule` | Create/update schedule |
| DELETE | `/backup-sets/{set}/schedule` | Remove schedule |

Create request (folder):

```json
{
  "name": "Accounts Documents",
  "type": "folder",
  "source_path": "D:\\Shared\\Accounts",
  "include_rules": ["**/*.pdf", "**/*.xlsx"],
  "exclude_rules": ["**/temp/**"]
}
```

Create request (Tally):

```json
{
  "name": "TallyPrime Company Data",
  "type": "tally",
  "source_path": "C:\\Users\\Public\\Tally Data",
  "tally_metadata": { "detected_version": "unknown", "preferred_capture_method": "vss" }
}
```

Rules:
- `source_path` is encrypted at rest and never echoed to other tenants.
- Server validates path syntax only. It cannot verify that the path exists on the customer machine; the desktop service reports existence and accessibility through a local IPC check.
- `preferred_capture_method` is a preference, not a promise; the service may fall back and must report the method actually used.
- No field may claim or imply a Tally vendor API integration.

## 5. Backup protocol (Phase 4)

| Method | Path | Idempotency | Purpose |
|--------|------|-------------|---------|
| POST | `/backup-sets/{set}/runs` | Required | Start a run |
| GET | `/backup-runs/{run}` | — | Status + resume information |
| POST | `/backup-runs/{run}/chunks/check` | — | Batch existence check |
| PUT | `/backup-runs/{run}/chunks/{sha256}` | — | Upload one chunk (idempotent by hash) |
| PUT | `/backup-runs/{run}/manifest` | Required | Upload compressed manifest (resumable parts) |
| POST | `/backup-runs/{run}/commit` | Required | Atomically create snapshot |
| POST | `/backup-runs/{run}/abort` | Required | Abandon run |

### Start run

Request:

```json
{ "captured_at": "2026-12-10T09:00:00Z", "capture_method": "vss", "estimated_files": 12000 }
```

Response `201`:

```json
{
  "run": { "uuid": "...", "status": "open", "expires_at": "2026-12-10T12:00:00Z" },
  "limits": { "max_chunk_bytes": 1048576, "max_manifest_bytes": 52428800, "check_batch_size": 500 }
}
```

Server checks (in order): device ownership of set, device token matches `device_id`, subscription entitlement, quota headroom, tenant status, run idempotency. Failure codes: `subscription_inactive`, `storage_quota_exceeded`, `device_limit_reached`, `forbidden`.

### Chunk check

Request: `{ "sha256": ["<64 hex>", "..."] }` (max 500). Response: `{ "missing": ["<64 hex>", "..."] }`. Hashes already held by the tenant are not returned. The server never reveals whether another tenant holds a hash.

### Chunk upload

Headers:

```
Content-Type: application/octet-stream
X-Chunk-Plain-Size: 84213
X-Chunk-Compression: zstd
X-Chunk-Plain-Sha256: <64 hex>
```

Body: compressed bytes. Server streams to a temp file, decompresses with bounded window/output, hashes the plaintext, verifies declared size and hash, then atomically renames into the tenant shard. Success `200/201` with `{ "stored": true, "deduplicated": false }`. A duplicate hash returns success with `deduplicated: true` and does not write bytes.

### Manifest upload

Resumable parts:

```
PUT /backup-runs/{run}/manifest?part=1   body: compressed part bytes
PUT /backup-runs/{run}/manifest?part=2   ...
PUT /backup-runs/{run}/manifest/complete  body: { "sha256": "...", "parts": 2 }
```

The manifest schema is defined in [backup-engine-design.md](backup-engine-design.md), section 6. Server validates canonical JSON, size bounds, relative paths, and that every chunk hash belongs to this tenant and is either newly received by the run or already stored for the tenant.

### Commit

Request: `{ "manifest_sha256": "<64 hex>" }`. In one transaction: re-check quota, create snapshot, increment refcounts for each distinct chunk referenced, update `storage_usage`, mark run `completed`, write audit entry. Repeating with the same idempotency key returns the original snapshot. Any validation failure returns `manifest_invalid` or `invalid_state` and leaves no partial snapshot.

### Run state machine

```mermaid
stateDiagram-v2
    [*] --> open: POST run
    open --> uploading: first chunk/manifest part
    uploading --> committing: POST commit
    committing --> completed: transaction success
    committing --> failed: validation / quota failure
    uploading --> aborted: POST abort
    uploading --> expired: idle timeout
    failed --> [*]
    aborted --> [*]
    expired --> [*]
    completed --> [*]
```

## 6. Snapshots and browsing (Phase 4/9)

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/snapshots?backup_set_id=&cursor=&limit=` | List snapshots (cursor) |
| GET | `/snapshots/{snapshot}` | Detail + provenance |
| GET | `/snapshots/{snapshot}/entries?path=&cursor=` | File index browser |
| DELETE | `/snapshots/{snapshot}` | Explicit customer deletion (audited, respects legal hold) |
| PATCH | `/snapshots/{snapshot}/retention` | Legal hold / retention override (staff or owner) |

A snapshot response includes `capture_method`, `consistency_note`, `file_count`, `total_bytes`, `stored_bytes`, `created_at`, and whether it is under legal hold. It must not overstate Tally consistency.

## 7. Restores (Phase 7)

| Method | Path | Idempotency | Purpose |
|--------|------|-------------|---------|
| POST | `/snapshots/{snapshot}/restores` | Required | Create restore job |
| GET | `/restores/{restore}` | — | Status |
| POST | `/restores/{restore}/cancel` | — | Cancel queued/running job |
| POST | `/restores/{restore}/complete` | — | Client reports final verification result (server re-verifies record invariants) |
| GET | `/restores/{restore}/chunks/{sha256}/download` | — | Short-lived scoped redirect / signed URL |

Create request:

```json
{
  "device_id": "<uuid>",
  "mode": "selective",
  "selection": ["Company/Data/*.tally"],
  "conflict_policy": "restore_to_new_folder",
  "target_path": "D:\\Restore\\2026-12-10"
}
```

Rules:
- The server validates snapshot ownership, device ownership, and target path syntax. It never writes to the customer machine.
- `conflict_policy` defaults to `fail`. Silent overwrite is not an allowed value.
- Download URLs expire quickly (default 5 minutes), are bound to `restore_id` + `chunk_id`, and are single-use where practical.
- The client reports verification result; the server records it and audits. The server does not claim verification it did not perform.

### Restore state machine

```mermaid
stateDiagram-v2
    [*] --> queued: POST restore
    queued --> downloading: client begins
    downloading --> staging: all chunks received
    staging --> verifying: hash checks
    verifying --> applying: verification passed
    verifying --> failed: verification failed
    applying --> completed: apply + validation passed
    applying --> failed: apply failed (rollback attempted)
    queued --> canceled: cancel
    downloading --> canceled: cancel
    failed --> [*]
    completed --> [*]
    canceled --> [*]
```

## 8. Usage and billing (Phase 8)

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/usage` | Current used bytes, quota, snapshot/chunk counts, computed_at |
| GET | `/plans` | Available plans |
| GET | `/subscription` | Current subscription + entitlement |
| POST | `/subscription/checkout` | Create checkout session (idempotent) |
| POST | `/subscription/cancel` | Cancel at period end |
| GET | `/invoices?cursor=` | Invoice history |
| GET | `/invoices/{invoice}` | Invoice detail |
| POST | `/billing-profile` | Create/update GST and address details |
| POST | `/webhooks/payments/{provider}` | Provider-signed webhook |

Webhook processing: verify signature using provider SDK, insert `payment_events` with unique provider event ID, then update subscription/invoice/payment in a transaction, then audit. Duplicate events return `200` without side effects. Invalid signatures return `401` and are audited as security events.

## 9. Staff admin (Phase 9)

All routes under `/admin/v1`, guarded by `staff` role in addition to `auth:sanctum`.

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/admin/v1/tenants?cursor=` | Tenant search |
| GET | `/admin/v1/tenants/{tenant}` | Tenant detail + usage |
| POST | `/admin/v1/tenants/{tenant}/suspend` | Suspend new backups (never delete data) |
| POST | `/admin/v1/tenants/{tenant}/legal-hold` | Apply/remove legal hold |
| POST | `/admin/v1/devices/{device}/revoke` | Revoke a device |
| GET | `/admin/v1/jobs/failed` | Failed queue jobs |
| GET | `/admin/v1/audit-logs?cursor=` | Audit search |

Every staff action writes an audit entry with `actor_type = staff member`.

## 10. Rate limits and headers

| Group | Limit |
|-------|-------|
| `auth/*` | 10/min per IP, plus lockout after 5 failed logins per email+IP |
| Chunk upload | Throughput-oriented per device; configurable, defaults 120/min |
| General API | 300/min per tenant/device |
| Webhook | No user limit; signature verification required |

Standard response headers: `RateLimit-Limit`, `RateLimit-Remaining`, `RateLimit-Reset`, `Retry-After` when limited, `X-Request-Id` always.

## 11. Contract discipline

- Additive fields are allowed in v1. Renaming/removing fields requires `/api/v2`.
- Any endpoint that changes state must be idempotent or explicitly documented as non-idempotent.
- No endpoint may return a success status without performing the action.
- No endpoint may accept `tenant_id` from the client as authority.
- Contract changes must update this document, `docs/api/openapi.yaml`, generated types, and at least one feature test in the same change.
