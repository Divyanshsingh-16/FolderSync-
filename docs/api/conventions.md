# API Conventions

## Versioning

- Base path: `/api/v1`.
- Breaking changes require a new major path version. Additive changes are allowed within a version.
- OpenAPI 3.1 is the contract source of truth. TypeScript types are generated; the C# client is hand-written and checked against the contract in integration tests.

## Authentication

| Client | Mechanism |
|--------|-----------|
| Web SPA | Sanctum stateful cookie session with CSRF protection |
| Windows client | Bearer device token (scoped, revocable, expiring) |
| Payment provider | Webhook signature, not bearer auth |
| Staff | Session/token plus staff role policy |

Device tokens are bound to a tenant and device. The server never accepts a tenant ID from the client as authorization.

## Request and response bodies

- JSON with `Content-Type: application/json`, field names in `snake_case`.
- Binary chunk uploads use `application/octet-stream` with headers for compression and declared plaintext size.
- Timestamps are ISO 8601 UTC (`2026-01-31T12:00:00Z`).
- IDs are opaque strings or UUIDs as defined per resource; never inferred for ownership.

## Errors

Use RFC 9457-style problem details:

```json
{
  "type": "https://api.foldersync.cloud/problems/quota-exceeded",
  "title": "Storage quota exceeded",
  "status": 422,
  "code": "storage_quota_exceeded",
  "detail": "The backup would exceed the tenant storage quota.",
  "request_id": "01J..."
}
```

Validation errors include a `errors` object keyed by field. Every response carries a `request_id` for support correlation.

## Pagination

- Cursor pagination for large, append-only collections (snapshots, runs, audit logs, entries): `?cursor=...&limit=...`, response includes `next_cursor`.
- Page pagination for small administrative lists where total counts matter.
- Maximum `limit` is 100 unless documented otherwise.

## Idempotency

`Idempotency-Key` is required on:

- Backup run creation.
- Snapshot commit.
- Restore creation.
- Payment/checkout mutations.

Keys are scoped per tenant and endpoint, stored with the request fingerprint and response for replay. Reuse with a different payload returns `409`.

## Filtering and sorting

- Explicit allow-listed filters per endpoint.
- Sorting is allow-listed (`-created_at` means descending).
- Unknown parameters are rejected with a validation error rather than silently ignored.

## Rate limits

Limits are applied per IP, user, and device. Responses return:

```
RateLimit-Limit, RateLimit-Remaining, RateLimit-Reset, Retry-After
```

Limits: authentication endpoints are strictest; chunk uploads are throughput-oriented but capped per device.

## Upload and download semantics

- Chunk uploads are idempotent: re-uploading an existing hash returns success without writing data.
- Downloads use short-lived signed URLs or scoped streaming endpoints; ownership is checked at issuance and use.
- Server validates declared sizes, hashes, and decompression bounds.

## Security headers

TLS only, HSTS, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and a restrictive content security policy for the web app.

## Health

`GET /health` reports application, database, Redis, and storage readiness without exposing secrets. It is not part of the versioned customer API.
