# Database Design

**Status:** Authoritative schema design. Version 1.0 — 2026-12-10.
**Engine:** MySQL 8.4 LTS, InnoDB, `utf8mb4_unicode_ci`.
**Related:** [system-architecture.md](system-architecture.md), [api-specification.md](api-specification.md), [storage-architecture.md](storage-architecture.md).

This document defines the authoritative relational model. MySQL holds metadata, ownership, and transactional state only. Chunk bytes and manifests live on the storage volume and in S3, never in tables.

## 1. Conventions

- Every tenant-owned table has `tenant_id BIGINT UNSIGNED NOT NULL` and a composite index whose first column is `tenant_id`.
- Primary keys are `BIGINT UNSIGNED AUTO_INCREMENT`. Public API identifiers may be UUIDs stored in a separate `uuid` column with a unique index; never expose sequential IDs as authorization tokens.
- Timestamps: `created_at`, `updated_at` as `DATETIME(6)` stored in UTC. Soft deletes only where explicitly stated.
- Monetary values: `DECIMAL(18,2)` plus a `currency CHAR(3)`. Byte counts: `BIGINT UNSIGNED`.
- JSON columns use MySQL native `JSON` with application-side schema validation.
- Foreign keys are enforced in MySQL. Queue/worker code that runs without tenant context still resolves ownership explicitly.
- Application-level tenant scoping (`BelongsToTenant` + `TenantContext`) is defense in depth; it does not replace policies.
- Sensitive values (`mfa_secret`, provider tokens) are encrypted at the application layer before storage. Passwords use Argon2id. Sanctum token hashes are one-way.

## 2. Domain map

```mermaid
erDiagram
    USERS ||--o{ TENANT_MEMBERS : "membership"
    TENANTS ||--o{ TENANT_MEMBERS : "members"
    TENANTS ||--o{ TENANT_INVITATIONS : "invitations"
    TENANTS ||--o{ DEVICES : "devices"
    TENANTS ||--o{ BACKUP_SETS : "backup sets"
    BACKUP_SETS ||--o{ BACKUP_SCHEDULES : "schedules"
    BACKUP_SETS ||--o{ BACKUP_RUNS : "runs"
    BACKUP_RUNS ||--o| SNAPSHOTS : "commits"
    SNAPSHOTS ||--o{ SNAPSHOT_ENTRIES : "file index"
    TENANTS ||--o{ CHUNKS : "chunks"
    CHUNKS ||--o{ CHUNK_LOCATIONS : "replicas"
    SNAPSHOTS ||--o{ RESTORES : "restores"
    TENANTS ||--o| SUBSCRIPTIONS : "subscription"
    PLANS ||--o{ SUBSCRIPTIONS : "plan"
    SUBSCRIPTIONS ||--o{ INVOICES : "invoices"
    INVOICES ||--o{ PAYMENTS : "payments"
    TENANTS ||--o{ AUDIT_LOGS : "audits"
```

## 3. Identity and tenancy

### `users`
Global identity. Not tenant-scoped.

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | Public identifier |
| `name` | VARCHAR(255) | |
| `email` | VARCHAR(255) UNIQUE | Stored lowercase |
| `email_verified_at` | DATETIME(6) NULL | |
| `password` | VARCHAR(255) | Argon2id hash |
| `mfa_secret` | VARCHAR(255) NULL | Application-encrypted; Phase 11 |
| `status` | ENUM('active','suspended') DEFAULT 'active' | |
| `remember_token` | VARCHAR(100) NULL | Web sessions |
| `created_at`, `updated_at` | DATETIME(6) | |

### `tenants`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | Used in S3 key prefixes |
| `name` | VARCHAR(255) | |
| `slug` | VARCHAR(255) UNIQUE | URL-safe |
| `status` | ENUM('active','suspended','closed') DEFAULT 'active' | Suspension blocks new runs, not restore |
| `timezone` | VARCHAR(64) DEFAULT 'UTC' | Schedule evaluation |
| `settings_json` | JSON NULL | Non-authoritative preferences |
| `trial_ends_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

### `tenant_members`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED FK → tenants | ON DELETE CASCADE |
| `user_id` | BIGINT UNSIGNED FK → users | ON DELETE CASCADE |
| `role` | ENUM('owner','admin','operator','viewer') | Role enum in `App\Modules\Tenancy\Enums\TenantRole` |
| `accepted_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Constraints: `UNIQUE (tenant_id, user_id)`, `INDEX (user_id, tenant_id)`.
Roles: owner manages billing and all settings; admin manages all except ownership transfer/billing; operator runs backup/restore; viewer is read-only.

### `tenant_invitations`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `invited_by` | BIGINT UNSIGNED NULL FK → users | |
| `email` | VARCHAR(255) | Stored lowercase |
| `role` | ENUM('admin','operator','viewer') | Owner role cannot be invited |
| `token_hash` | CHAR(64) UNIQUE | SHA-256 of random plaintext token |
| `expires_at` | DATETIME(6) | Default now + 7 days |
| `accepted_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Indexes: `(tenant_id, email)`, `(tenant_id, accepted_at)`.

### `staff_members`
`id`, `user_id` UNIQUE FK, `role` ENUM('support','billing','admin'), timestamps. Deliberately separate from tenant roles; a staff member is not implicitly a tenant member.

### `personal_access_tokens`
Laravel Sanctum default table. Token hash stored, plaintext never stored. `abilities` JSON contains scoped grants. Device tokens must include `device_id` via `tokenable` or an explicit column added in the Devices phase.

## 4. Devices and configuration

### `devices`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | Public identifier |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `name` | VARCHAR(255) | User-provided machine name |
| `os_version` | VARCHAR(100) NULL | |
| `client_version` | VARCHAR(50) NULL | |
| `machine_fingerprint_hash` | CHAR(64) | Hash of a stable local machine identifier; never raw hardware IDs |
| `status` | ENUM('active','revoked') DEFAULT 'active' | |
| `last_seen_at` | DATETIME(6) NULL | Heartbeat |
| `registered_by` | BIGINT UNSIGNED FK → users | |
| `revoked_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Indexes: `(tenant_id, status)`, `(tenant_id, machine_fingerprint_hash)`.
A device token is bound to `device_id` and `tenant_id`. Revoking a device deletes all its tokens.

### `backup_sets`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `device_id` | BIGINT UNSIGNED FK → devices | Owning machine |
| `name` | VARCHAR(255) | |
| `type` | ENUM('tally','folder') | Determines acquisition strategy |
| `source_path` | VARCHAR(1024) | Encrypted at rest (path may reveal business structure) |
| `include_rules_json` | JSON NULL | Folder type only; validated allow-list |
| `exclude_rules_json` | JSON NULL | Folder type only |
| `tally_metadata_json` | JSON NULL | Version, data path, capture method preference, provenance |
| `retention_override_json` | JSON NULL | Per-set retention override |
| `status` | ENUM('active','paused','error') DEFAULT 'active' | |
| `created_at`, `updated_at` | DATETIME(6) | |

Indexes: `(tenant_id, device_id)`, `(tenant_id, type, status)`.

### `backup_schedules`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `backup_set_id` | BIGINT UNSIGNED FK | |
| `cron_expression` | VARCHAR(100) | Five-field cron; validated server-side |
| `timezone` | VARCHAR(64) | Per-schedule timezone |
| `enabled` | BOOLEAN DEFAULT TRUE | |
| `next_run_at` | DATETIME(6) NULL | Computed by server or service with server-provided reference time |
| `last_run_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Index: `(tenant_id, enabled, next_run_at)`.

## 5. Backup runs and snapshots

### `backup_runs`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | Public ID |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `backup_set_id` | BIGINT UNSIGNED FK | |
| `device_id` | BIGINT UNSIGNED FK | Must match token device |
| `status` | ENUM('open','uploading','committing','completed','failed','aborted','expired') | State machine in api-specification.md |
| `idempotency_key` | VARCHAR(255) | Scoped to tenant + endpoint |
| `request_fingerprint` | CHAR(64) | Detects key reuse with different payload |
| `manifest_sha256` | CHAR(64) NULL | |
| `manifest_path` | VARCHAR(1024) NULL | Storage path |
| `counters_json` | JSON NULL | files, bytes, chunks, skipped_locked |
| `error_code` | VARCHAR(100) NULL | Stable code from error taxonomy |
| `error_message` | TEXT NULL | Safe, non-secret message |
| `snapshot_id` | BIGINT UNSIGNED NULL FK → snapshots | Set at commit |
| `started_at`, `finished_at`, `expires_at` | DATETIME(6) | |
| `created_at`, `updated_at` | DATETIME(6) | |

Indexes: `(tenant_id, status, created_at)`, `(tenant_id, idempotency_key)` UNIQUE, `(tenant_id, backup_set_id, created_at)`.
Chunks received by a run are tracked in `backup_run_chunks` (`backup_run_id`, `chunk_id`, PRIMARY KEY pair) so commit can validate the exact reference set.

### `snapshots`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | Public ID |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `backup_set_id` | BIGINT UNSIGNED FK | |
| `device_id` | BIGINT UNSIGNED FK | |
| `run_id` | BIGINT UNSIGNED FK | |
| `parent_snapshot_id` | BIGINT UNSIGNED NULL FK | lineage for differential UI only |
| `manifest_sha256` | CHAR(64) | Content address of compressed manifest |
| `manifest_path` | VARCHAR(1024) | |
| `manifest_size_bytes` | BIGINT UNSIGNED | |
| `total_bytes` | BIGINT UNSIGNED | Logical file bytes |
| `stored_bytes` | BIGINT UNSIGNED | Deduplicated compressed bytes attributable |
| `file_count`, `chunk_count` | INT UNSIGNED | |
| `capture_method` | ENUM('strict_closed','vss','verified_native_export','plain_folder') | Provenance; no unverified Tally API |
| `consistency_note` | VARCHAR(255) NULL | e.g. 'crash-consistent VSS image' |
| `status` | ENUM('active','expired','legal_hold','purging','purged') | |
| `expires_at` | DATETIME(6) NULL | Retention |
| `legal_hold` | BOOLEAN DEFAULT FALSE | Blocks purge |
| `purged_at` | DATETIME(6) NULL | |
| `created_at` | DATETIME(6) | Immutable after commit except operational fields |

Indexes: `(tenant_id, backup_set_id, created_at)`, `(tenant_id, status, expires_at)`, `(tenant_id, manifest_sha256)`.

### `snapshot_entries`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `snapshot_id` | BIGINT UNSIGNED FK | |
| `path` | VARCHAR(2048) | Normalized relative path; validated |
| `entry_type` | ENUM('file','directory','symlink') | |
| `size_bytes` | BIGINT UNSIGNED | 0 for directory |
| `modified_at` | DATETIME(6) NULL | |
| `file_sha256` | CHAR(64) NULL | Whole-file hash |
| `chunk_count` | INT UNSIGNED | |
| `attributes_json` | JSON NULL | Read-only flag, symlink target, etc. |

Indexes: `(tenant_id, snapshot_id, path)` with prefix length for `path`, `(tenant_id, file_sha256)`. Built asynchronously from the manifest; a missing index never blocks a restore.

## 6. Chunks, replicas, and usage

### `chunks`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `sha256` | CHAR(64) | Hash of plaintext content |
| `plain_size` | BIGINT UNSIGNED | |
| `stored_size` | BIGINT UNSIGNED | Compressed bytes on disk |
| `compression` | ENUM('zstd') DEFAULT 'zstd' | |
| `state` | ENUM('pending','stored','replicated','unreferenced','deleting','deleted') | Lifecycle |
| `ref_count` | INT UNSIGNED DEFAULT 0 | |
| `verified_at` | DATETIME(6) NULL | Last successful scrub |
| `corrupt_at` | DATETIME(6) NULL | Quarantine marker |
| `created_at`, `updated_at` | DATETIME(6) | |

Constraints: `UNIQUE (tenant_id, sha256)`. Indexes: `(tenant_id, state, ref_count, created_at)`, `(tenant_id, corrupt_at)`.

### `chunk_locations`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `chunk_id` | BIGINT UNSIGNED FK | |
| `tenant_id` | BIGINT UNSIGNED FK | Denormalized for isolation checks |
| `location` | ENUM('primary','s3') | |
| `path_or_key` | VARCHAR(1024) | Relative path / bucket key |
| `state` | ENUM('pending','available','verifying','failed','deleted') | |
| `size_bytes` | BIGINT UNSIGNED NULL | |
| `last_verified_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Constraint: `UNIQUE (chunk_id, location)`.

### `upload_parts`

Resumable manifest upload state: `id`, `tenant_id`, `backup_run_id`, `part_number`, `size_bytes`, `checksum`, `path`, `state ENUM('pending','complete')`, timestamps. Unique `(backup_run_id, part_number)`.

### `storage_usage`

`tenant_id` PK, `used_bytes BIGINT UNSIGNED`, `snapshot_count`, `chunk_count`, `computed_at DATETIME(6)`. `used_bytes` counts deduplicated compressed bytes currently referenced by active + legal-hold snapshots. Updated transactionally at commit/purge and reconciled nightly by a job.

### `retention_policies`

`id`, `tenant_id`, `backup_set_id NULL`, `daily_count`, `weekly_count`, `monthly_count`, `max_age_days`, `created_at`, `updated_at`. Resolution order: backup set → tenant → plan default. A null `backup_set_id` means tenant-level default.

## 7. Restores

### `restores`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `uuid` | CHAR(36) UNIQUE | |
| `tenant_id` | BIGINT UNSIGNED FK | |
| `snapshot_id` | BIGINT UNSIGNED FK | |
| `device_id` | BIGINT UNSIGNED FK | Target machine |
| `requested_by` | BIGINT UNSIGNED FK → users | |
| `mode` | ENUM('full','selective') | |
| `selection_json` | JSON NULL | Normalized path allow-list for selective restore |
| `conflict_policy` | ENUM('fail','restore_to_new_folder','replace_after_confirmation') | Never silent overwrite |
| `status` | ENUM('queued','downloading','staging','verifying','applying','completed','failed','canceled') | |
| `bytes_sent` | BIGINT UNSIGNED DEFAULT 0 | |
| `verification_result` | ENUM('pending','passed','failed') | |
| `error_code`, `error_message` | VARCHAR / TEXT NULL | |
| `idempotency_key` | VARCHAR(255) | Scoped to tenant + endpoint |
| `started_at`, `completed_at` | DATETIME(6) NULL | |
| `created_at`, `updated_at` | DATETIME(6) | |

Indexes: `(tenant_id, status, created_at)`, `(tenant_id, idempotency_key)` UNIQUE.
`restore_download_tokens` (planned): `id`, `restore_id`, `token_hash`, `chunk_id`, `expires_at`, `used_at` — scoped, short-lived, single-use where practical.

## 8. Billing

### `plans`
`id`, `code` UNIQUE, `name`, `storage_bytes`, `max_devices`, `max_backup_sets`, `retention_days`, `price DECIMAL(18,2)`, `currency CHAR(3)`, `interval ENUM('monthly','yearly')`, `features_json`, `active BOOLEAN`, timestamps.

### `billing_profiles`
`id`, `tenant_id` UNIQUE FK, `legal_name`, `gstin VARCHAR(15) NULL`, `address_json`, `country CHAR(2)`, timestamps. GSTIN is validated by format and stored only when supplying country requires it.

### `subscriptions`

| Column | Type | Notes |
|--------|------|------|
| `id` | BIGINT UNSIGNED PK | |
| `tenant_id` | BIGINT UNSIGNED UNIQUE FK | One active subscription per tenant |
| `plan_id` | BIGINT UNSIGNED FK | |
| `status` | ENUM('trialing','active','past_due','canceled','expired') | |
| `provider` | ENUM('razorpay','stripe','manual') NULL | Configuration-selected adapter |
| `provider_subscription_id` | VARCHAR(255) NULL | |
| `current_period_start`, `current_period_end` | DATETIME(6) NULL | |
| `trial_ends_at` | DATETIME(6) NULL | |
| `cancel_at_period_end` | BOOLEAN DEFAULT FALSE | |
| `created_at`, `updated_at` | DATETIME(6) | |

### `invoices`
`id`, `tenant_id`, `subscription_id NULL`, `number` UNIQUE, `subtotal`, `tax`, `total DECIMAL(18,2)`, `currency`, `status ENUM('draft','open','paid','void')`, `provider_invoice_id NULL`, `issued_at NULL`, `paid_at NULL`, `created_at`, `updated_at`.

### `payments`
`id`, `tenant_id`, `invoice_id`, `provider`, `provider_payment_id`, `amount DECIMAL(18,2)`, `currency`, `status`, `method`, `paid_at NULL`, timestamps. Unique `(provider, provider_payment_id)`.

### `payment_events`
`id`, `provider`, `provider_event_id`, `event_type`, `payload_json`, `signature_valid BOOLEAN`, `processed_at NULL`, `error_message NULL`, `created_at`. Unique `(provider, provider_event_id)`. Webhook handler inserts first, then processes; duplicate insert is a no-op.

## 9. Audit and operations

### `audit_logs`
`id`, `tenant_id NULL`, `actor_type`, `actor_id`, `device_id NULL`, `action VARCHAR(100)`, `subject_type NULL`, `subject_id NULL`, `metadata_json NULL`, `ip_address NULL`, `user_agent NULL`, `created_at DATETIME(6)`. No `updated_at`; no update/delete path in application code. Indexes: `(tenant_id, created_at)`, `(action, created_at)`, `(actor_type, actor_id)`.

Action codes are centralized in `App\Modules\Auditing\Enums\AuditAction`. Add new codes there; never free-form strings from controllers.

### Laravel infrastructure tables
`cache`, `jobs`, `job_batches`, `failed_jobs`, `sessions` remain in MySQL/Redis per framework defaults. Redis holds queue and rate-limit keys; no business data resides only in Redis.

## 10. Data lifecycle and invariants

1. `tenant_id` is set on every tenant-owned row; the application never trusts a client-supplied value.
2. `(tenant_id, sha256)` unique for chunks. Dedupe is per tenant.
3. Snapshot content fields are immutable after commit. Only `expires_at`, `legal_hold`, `status`, `purged_at` change, and each change is audited.
4. `ref_count > 0` means a chunk must not be deleted.
5. A snapshot may reference only chunks with the same `tenant_id`. Commit validates this in a transaction.
6. Restores validate snapshot ownership when created and when each download token is issued.
7. `audit_logs` is append-only.
8. Subscription expiry affects `backup_runs` admission and retention pruning only. It never deletes rows representing customer data.
9. Physical deletion is two-phase: logical `unreferenced` state, then physical unlink after grace period. A job that finds an already-missing file records success.
10. Usage is recomputed nightly from `chunks` + `snapshots` and reconciled with `storage_usage`.

## 11. Migration strategy

- One migration per table, named `YYYY_MM_DD_NNNNNN_create_<table>_table.php` in `server/folder-sync-api/database/migrations/`.
- Migrations are forward-only in production; rollbacks are provided for local development only.
- Never change a migration that has shipped. Add a new migration.
- Large-table changes use `ALTER TABLE ... ALGORITHM=INPLACE, LOCK=NONE` where possible and are scheduled in a maintenance window.
- Every migration adding a tenant-owned table must also add its `tenant_id` index and a feature test verifying scope behavior.
- Seeders: `PlanSeeder` for default plans, `StaffSeeder` only in non-production via explicit command. No default customer credentials.

## 12. Implementation map

| Phase | Tables created |
|-------|----------------|
| 1 (done) | users, tenants, tenant_members, tenant_invitations, staff_members, personal_access_tokens, audit_logs, devices, plans, subscriptions, payments, storage_usage, cache/jobs framework tables |
| 3 | backup_sets, backup_schedules |
| 4 | backup_runs, backup_run_chunks, snapshots, snapshot_entries, chunks, chunk_locations, upload_parts, retention_policies |
| 7 | restores, restore_download_tokens |
| 8 | billing_profiles, invoices, payment_events |
| 11 | mfa columns/recovery codes as needed |

Phase 1 note: `payments` uses `subscription_id` plus a nullable `invoice_number` because `invoices` and webhook processing are Phase 8 work. A later migration adds the invoice relation without losing recorded payments.

Do not create later-phase tables early with empty models; implement them with their policies and tests in their phase.
