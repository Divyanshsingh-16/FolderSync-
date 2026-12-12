# Security Architecture

**Status:** Authoritative design for security controls. Version 1.0 — 2026-12-10.
**Related:** [system-architecture.md](system-architecture.md), [api-specification.md](api-specification.md), [desktop-architecture.md](desktop-architecture.md), [storage-architecture.md](storage-architecture.md), [database-design.md](database-design.md).

## 1. Trust boundaries

```mermaid
flowchart LR
    subgraph Untrusted["Untrusted"]
        W["WPF client"]
        S["Windows service binary"]
        B["Browser"]
        P["Payment webhook input"]
    end

    subgraph Trusted["Trusted server side"]
        A["Laravel API<br/>auth + policy + validation"]
        M[("MySQL")]
        K[("Redis")]
        F["Storage volume"]
        Q["Horizon workers"]
    end

    W -->|"IPC (local ACL)"| S
    S -->|"HTTPS + device token"| A
    B -->|"HTTPS + session cookie"| A
    P -->|"signature verified"| A
    A --> M
    A --> K
    A --> F
    A --> K
    K --> Q
    Q --> M
    Q --> F
```

- The desktop client is untrusted even though it is ours: it can be modified, its token stolen, or its local state read by malware.
- The browser is untrusted; only the server enforces authorization.
- Storage backends are internal; clients never reach them.
- Webhook payloads are untrusted until the signature is verified.

## 2. Authentication and authorization

### Authentication

| Surface | Mechanism | Notes |
|---------|-----------|-------|
| Web SPA | Sanctum stateful cookie + CSRF | `EnsureFrontendRequestsAreStateful`, `statefulApi` middleware |
| Desktop | Scoped bearer device tokens | Bound to tenant + device; hashed at rest; short lifetime and rotation |
| Staff | Separate staff role + session/token | Never derived from tenant membership |
| Webhooks | Provider signature via provider SDK | No bearer auth |

Rules:
- Passwords hashed with Argon2id; minimum 12 chars with mixed case and numbers.
- Login throttled per IP and per email+IP; lockout events emitted.
- Email verification required before sensitive tenant actions where policy dictates.
- TOTP MFA planned in Phase 11; schema reserves encrypted `mfa_secret`.
- Password reset tokens signed, expiring, single-use; reset revokes all existing tokens for the user.
- Device tokens are issued via a bootstrap token with only `device:register` ability. Bootstrap is deleted after registration.

### Authorization

- Roles: `owner`, `admin`, `operator`, `viewer`. Owner alone manages billing; admin cannot modify owner role; viewer is read-only.
- `Gate::authorize` runs before data access, not after.
- Tenant route binding + `ResolveTenant` middleware sets `TenantContext` only after a policy check.
- `BelongsToTenant` global scope adds a second layer; it is intentionally inactive in console/queue contexts, so jobs must resolve ownership explicitly.
- Child resources (`member`, `invitation`, `device`, `snapshot`, `restore`, `backup_set`) are checked against the parent tenant ID.
- Snapshot metadata (`index`, `show`) is visible to any tenant member; file listings, downloads and raw chunks require `restoreData` (non-viewer session or `restore:read` device token).
- Never accept `tenant_id` from a request body/query/header as authority.

## 3. Multi-tenant isolation controls

1. Database: `tenant_id` on every tenant-owned table, indexed first in composite indexes.
2. Query: global scope active whenever `TenantContext` is set.
3. Policy: explicit ownership check per endpoint.
4. Storage: tenant-derived shard/path prefix; no client-controlled path component.
5. Dedupe scope: per tenant, avoiding cross-tenant side channels.
6. Tests: every new tenant-owned resource must have a feature test where tenant A cannot read or modify tenant B's resource.
7. Staff access: separate role, audited, no direct storage browsing without a ticket trail.

## 4. Cryptography and key management

- In transit: TLS 1.2+; HSTS on web/API; no plaintext HTTP in production.
- At rest (v1, per ADR-0006): encrypted VPS volume + S3 server-side encryption. Per-tenant envelope encryption is a proposed future change; storage layer must allow adding it without changing the chunk format.
- Content integrity: SHA-256 for chunks, manifests, and whole files in restore.
- Passwords: Argon2id. Sanctum tokens: one-way hashes.
- Application-encrypted fields: `users.mfa_secret`, provider credentials, `backup_sets.source_path` (paths can reveal business structure). Encryption keys live in environment/secret manager, never in the repository.
- No secrets in `.env.example`, logs, error messages, or crash reports. Rotate keys via documented procedure.

## 5. API security

- All state-changing routes require authentication; mutations additionally require policy checks.
- `Idempotency-Key` on run creation, commit, restore creation, and payment mutations protects against replay/double execution.
- CSRF protection on stateful web routes; bearer routes are exempt by design because they do not use cookies.
- CORS restricted to the configured frontend origin; credentials enabled only for that origin.
- Strict JSON validation with allow-listed filters/sorts. Unknown parameters rejected.
- Rate limits per IP/user/device with standard headers.
- Request size limits at Nginx and Laravel; chunk bodies bounded by declared size.
- Problem details never include stack traces in production or secret values.
- Signed URLs for restore downloads: short TTL (default 5 min), bound to `restore_id` + `chunk_id`, single-use where practical.

## 6. File and path safety

- `RelativePathRules`: reject absolute/rooted paths, `..` segments, Windows reserved names, alternate data stream syntax (`:`), UNC paths, and excessive length. Applied on client before upload and again on server at commit and restore.
- Symlinks recorded but never followed during scan; symlink targets are treated as data, not traversal instructions.
- Restore target must be inside an allowed destination chosen for the restore; no path from a manifest may escape it.
- Decompression: bounded zstd window and maximum plaintext/output size at upload, manifest parsing, and restore. Decompression bombs are rejected.
- Declare and enforce plaintext size and hash on every chunk; the server recomputes rather than trusting client claims.
- Never overwrite existing restore targets silently; explicit conflict policy always.

## 7. Device and desktop security

- Device registration binds a token to tenant + device; revocation deletes tokens and takes effect on the next API call.
- Token stored with DPAPI / Windows Credential Manager, never in SQLite plaintext, IPC messages, or logs.
- Pipe ACL allows only the interactive user and service account; caller identity from the pipe is authoritative.
- Service runs with minimum privileges required for VSS; document account choice.
- Serilog redacts `Token`, `Password`, `Authorization`, `MachineFingerprint`, and full customer paths by default.
- Signed installer and signed auto-update artifacts; verify hash and signature before applying.
- On token revocation, clear local credential and require re-authentication.

## 8. Audit logging

`audit_logs` is append-only. Add an entry for:

| Event | Timing |
|-------|--------|
| Registration, login, logout, password reset, email verification | On success (and failures for auth where useful) |
| Tenant/member/invitation changes | In the same transaction as the change |
| Device registration/revocation/heartbeat anomalies | On action |
| Backup set create/update/delete/pause | On action |
| Run start, commit, failure, abort | On transition |
| Snapshot retention/legal hold/purge | On transition |
| Restore create, completion, failure, verification result | On transition |
| Billing and subscription changes, webhook events | On processing |
| Staff actions | Always |
| GC deletions and corruption findings | On action |

Implementation rules:
- Action codes come from `App\Modules\Auditing\Enums\AuditAction`; no free-form strings.
- `AuditLogger` records actor (user/device/staff), subject, tenant, IP, user agent, and bounded metadata.
- Never put tokens, passwords, raw file contents, or sensitive paths in metadata.
- No application code path updates or deletes audit rows.

## 9. Monitoring and alerting

- Structured JSON logs with `request_id`, `tenant_id`, `device_id`, `run_id`, `restore_id` where available.
- Health endpoint reports app/DB/Redis/storage readiness without secrets.
- Alerts: failed jobs, sustained queue backlog, disk usage thresholds, low S3 replica ratio, GC drift, backup failure spike, webhook signature failures, corrupted chunks, token revocation spikes, unusual device registrations.
- Horizon dashboard for queue inspection and failed-job control; access restricted to privileged staff roles (`admin` and `support`). `analyst` and unknown staff roles are denied.
- Support workflow always starts from `request_id` or `run_id` from the UI.

## 10. Threat model

| Threat | Control |
|--------|---------|
| Cross-tenant access via guessed IDs | Policy + scope + child ownership checks + isolation tests |
| Stolen device token | Scoping, revocation, expiry/rotation, audit, fingerprint anomalies |
| Malicious manifest path traversal | Canonicalization + allow-list on client and server |
| Chunk hash spoofing | Server recomputes SHA-256 after bounded decompression |
| Decompression bomb | Window/output limits and declared sizes |
| Signed URL reuse | Short TTL, scope, single-use |
| Webhook forgery/replay | Signature verification + unique event ID + idempotent processing |
| GC data loss | Refcount + mark-and-sweep + grace period + dry-run + legal hold + drills |
| Corrupted restore | Multi-stage verification, staging, safety snapshot, rollback |
| Insider/staff misuse | Least privilege, separate role, mandatory audit |
| Secret leakage | Env/secret manager, redaction, no secrets in repo or logs |
| Supply chain | Signed artifacts, dependency scanning, pinned lock files |

## 11. Compliance and privacy

- Data residency and retention terms must be configured per deployment region; no data is moved between regions without explicit policy.
- Customer data may include personal information; the privacy policy, consent, and Data Protection Board obligations must be reviewed by counsel for the target market.
- GSTIN and billing address are collected only for invoicing and validated by format.
- Customers can request deletion of specific snapshots, subject to legal hold and retention terms; deletions are audited.
- Subscription expiry never deletes customer data.

## 12. Security acceptance criteria before beta

- All isolation tests pass against MySQL.
- Dependency and secret scanning clean.
- Penetration test completed with no critical/high findings outstanding.
- Restore drill with real Tally data succeeds with verification.
- GC dry-run shows zero unintended deletions.
- Token revocation tested end-to-end: desktop client is blocked on next call.
- Webhook replay and forged signature tests pass.
- Monitoring/alerting verified by deliberate failure injection.
