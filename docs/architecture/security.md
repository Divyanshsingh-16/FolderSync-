# Security Model

## Trust boundaries

- The Windows client is untrusted: it may be modified, its local state read, or its token stolen.
- The web browser is untrusted in the same way; the API enforces all authorization.
- Storage backends are internal infrastructure, never exposed to clients.
- Payment provider webhooks are authenticated by signature.

## Tenant isolation

- `tenant_id` is derived from the authenticated principal (membership or device binding), never from request input.
- Tenant-owned models use global scopes plus policies. Cross-tenant access requires an explicit, audited staff path.
- Every resource route performs an ownership policy check in addition to route binding.
- Deduplication is per tenant to avoid cross-tenant data side channels.
- Automated tests attempt cross-tenant access for every tenant-owned resource type.

## Authentication

| Surface | Mechanism |
|---------|-----------|
| Web | Sanctum session cookie + CSRF, optional TOTP MFA |
| Desktop | Bearer device token, tenant + device bound, scoped abilities, expiring and revocable |
| Staff | Session/token plus staff role, separate from customer roles |

- Passwords: Argon2id, minimum length checks against breached-password lists where feasible.
- Tokens are hashed at rest; plaintext exists only on the client, stored via DPAPI/Credential Manager.
- Login, password reset, and token endpoints are rate limited and generate audit entries.
- Email verification and password reset use signed, expiring tokens.

## Authorization roles

Tenant roles: `owner` (billing + all), `admin` (all except ownership transfer), `operator` (backup/restore operations), `viewer` (read-only). Staff roles are separate and least privilege.

## Transport and cryptography

- TLS 1.2+ everywhere; HSTS on web and API.
- SHA-256 for content addressing and integrity.
- Zstandard compression is not encryption. At-rest protection comes from disk encryption and S3 server-side encryption; per-tenant envelope encryption is an open decision (see ADR-0006).
- Secrets live in environment configuration or a secret manager; `.env` is never committed.

## Input and file safety

- Manifests are parsed with strict size limits and schema validation.
- Restore paths are canonicalized and must remain inside the target directory; `..`, absolute paths, Windows reserved names, and alternate data streams are rejected.
- Chunk decompression uses bounded window and output sizes to prevent bombs.
- Uploads enforce declared plaintext size, compressed size, and hash.
- SQL uses parameter binding; no raw interpolation from client input.

## Device security

- Device tokens are revocable per device and visible in the tenant portal.
- Heartbeats record version and last-seen; anomalies (impossible travel is not applicable, but multiple devices sharing a fingerprint) are flagged.
- Local credentials never appear in logs; Serilog sinks redact tokens and paths where configured.
- Auto-update artifacts are signed; the service verifies the signature before applying updates.

## Abuse and availability

- Per-IP, per-user, and per-device rate limits.
- Upload concurrency and storage quotas per tenant.
- Request size limits at Nginx and Laravel.
- Queue jobs are idempotent and retried with backoff; poison messages go to `failed_jobs` with alerts.
- Health endpoints expose no secrets.

## Auditing

Append-only `audit_logs` record: authentication events, device registration/revocation, backup-set changes, run start/commit, snapshot deletion, restore start/completion, billing changes, staff access, and GC deletions. The application has no update or delete path for audit rows.

## Threat highlights

| Threat | Control |
|--------|---------|
| Cross-tenant access via guessed IDs | Tenant context + policies + isolation tests |
| Stolen device token | Revocation, expiry/rotation, scoped abilities, audit |
| Malicious manifest path traversal | Canonicalization + allow-list on server and client |
| Chunk hash spoofing | Server recomputes SHA-256 after bounded decompression |
| Decompression bomb | Size and window limits |
| Signed URL reuse | Short TTL, scope, single-use where practical |
| Payment webhook forgery/replay | Signature verification + idempotent event store |
| GC data loss | Refcounts + mark-and-sweep + grace period + dry-run + drills |
| Staff insider access | Least privilege, audited actions, no unlogged access paths |

## Open security decisions

- Per-tenant encryption keys vs disk/S3 encryption only (ADR-0006).
- MFA enforcement for owners/admins.
- Password breach-list integration.
- Third-party penetration test before launch.
