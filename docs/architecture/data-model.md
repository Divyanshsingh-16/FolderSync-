# Data Model

One MySQL database. Every tenant-owned table carries `tenant_id`, indexed first in composite keys. Users are global identities linked to tenants through membership.

## Identity and tenancy

| Table | Key columns | Notes |
|-------|-------------|-------|
| `users` | id, name, email (unique), password_hash, email_verified_at, mfa_secret (encrypted), status | Global identity |
| `tenants` | id, name, slug (unique), status, timezone, settings (json), trial_ends_at | Billing/ownership boundary |
| `tenant_members` | id, tenant_id, user_id, role, accepted_at | Roles: owner, admin, operator, viewer. Unique (tenant_id, user_id) |
| `tenant_invitations` | id, tenant_id, email, role, token_hash, expires_at, accepted_at | Invite flow |
| `staff_members` | id, user_id, role | Staff roles kept separate from tenant roles |
| `devices` | id, tenant_id, name, os_version, client_version, machine_fingerprint_hash, status, last_seen_at, revoked_at, created_by | One Windows machine per row |
| `personal_access_tokens` | Sanctum table | Hashed bearer tokens |
| `audit_logs` | id, tenant_id (nullable), actor_type, actor_id, device_id, action, subject_type, subject_id, metadata (json), ip, user_agent, created_at | Append-only |
| `notifications` | Laravel notifications | Email/in-app notices |

## Billing

| Table | Key columns |
|-------|-------------|
| `plans` | code, name, storage_bytes, max_devices, max_backup_sets, retention_days, price, currency, interval, features (json), active |
| `subscriptions` | tenant_id, plan_id, status, provider, provider_subscription_id, current_period_start/end, trial_ends_at, cancel_at_period_end |
| `billing_profiles` | tenant_id, legal_name, gstin, address fields, country |
| `invoices` | tenant_id, subscription_id, number, subtotal, tax, total, currency, status, provider_invoice_id, issued_at, paid_at |
| `payments` | invoice_id, provider, provider_payment_id, amount, currency, status, method, paid_at |
| `payment_events` | provider_event_id (unique), type, payload, processed_at | Idempotent webhook processing |

Subscription status: `trialing`, `active`, `past_due`, `canceled`, `expired`. Expiry blocks new backups and freezes retention pruning; it never deletes data.

## Backup and storage

| Table | Key columns | Notes |
|-------|-------------|-------|
| `backup_sets` | id, tenant_id, device_id, name, type (`tally`/`folder`), source_path, schedule_id, retention_override_days, status | One configured source |
| `backup_schedules` | id, tenant_id, backup_set_id, cron_expression, timezone, enabled, next_run_at | |
| `backup_runs` | id, tenant_id, backup_set_id, device_id, status, idempotency_key, counters, error_code, error_message, snapshot_id, started_at, finished_at | Upload session and audit record |
| `snapshots` | id, tenant_id, backup_set_id, device_id, run_id, parent_snapshot_id, manifest_sha256, manifest_path, total_bytes, file_count, chunk_count, status, expires_at, legal_hold, created_at | Immutable after commit |
| `snapshot_entries` | id, tenant_id, snapshot_id, path, type, size, mtime, file_sha256 | Searchable index, built asynchronously |
| `chunks` | id, tenant_id, sha256, plain_size, stored_size, compression, ref_count, verified_at | Unique (tenant_id, sha256) |
| `chunk_locations` | id, chunk_id, location (`primary`/`s3`), path_or_key, state, last_verified_at | One row per replica |
| `upload_parts` | id, tenant_id, backup_run_id, part_number, size, path, checksum, state | Resumable manifest/multipart state |
| `restores` | id, tenant_id, snapshot_id, device_id, requested_by, mode (`full`/`selective`), selection (json), status, bytes_sent, verification_result, error_code, started_at, completed_at | |
| `storage_usage` | tenant_id, used_bytes, snapshot_count, computed_at | Materialized accounting |
| `retention_policies` | id, tenant_id, backup_set_id (nullable), daily/weekly/monthly counts, max_age_days | Effective policy resolved by specificity |

## Invariants

1. `tenant_id` is always set on tenant-owned rows and is never accepted from request input as authority.
2. `(tenant_id, sha256)` is unique for chunks: deduplication is per tenant only.
3. Snapshot content fields never change after commit. Only operational fields (`expires_at`, `legal_hold`, purge state) may change, and every change is audited.
4. A chunk with `ref_count > 0` is never deleted.
5. Every snapshot references only chunks owned by the same tenant.
6. Restores and downloads validate snapshot ownership at issuance and at use.
7. `audit_logs` are append-only; the application has no update/delete path.
8. Payment webhook events are stored before processing and processed idempotently.
