# Development Roadmap

**Status:** Authoritative delivery plan. Version 1.0 — 2026-12-10.
**Related:** [system-architecture.md](system-architecture.md), [database-design.md](database-design.md), [api-specification.md](api-specification.md), [desktop-architecture.md](desktop-architecture.md), [backup-engine-design.md](backup-engine-design.md), [storage-architecture.md](storage-architecture.md), [security-architecture.md](security-architecture.md).

This roadmap expands `docs/roadmap.md` into implementable work packages. A phase is not complete until its exit criteria are met, tested, and documented. Do not start a later phase early; do not delete or rewrite working code without a clear reason.

## 1. Phase dependency chain

```mermaid
flowchart LR
    P0["0 Architecture"] --> P1["1 Identity + tenancy"]
    P1 --> P2["2 Web auth"]
    P1 --> P3["3 Devices + backup sets"]
    P3 --> P4["4 Storage + backup protocol"]
    P2 --> P9["9 Web surfaces"]
    P4 --> P5["5 Desktop foundation"]
    P5 --> P6["6 Backup engine + Tally"]
    P4 --> P7["7 Restore"]
    P6 --> P7
    P4 --> P8["8 Billing"]
    P7 --> P9
    P8 --> P9
    P9 --> P10["10 S3 + durability"]
    P10 --> P11["11 Hardening + beta"]
    P11 --> P12["12 Installer + launch"]
```

Milestones: **M1 Platform** (1–4), **M2 Client & Recovery** (5–7), **M3 Commercial SaaS** (8–9), **M4 Durability & Launch** (10–12).

## 2. Phase 0 — Architecture and foundations ✅ complete

Delivered: `docs/` architecture set, ADRs, API conventions, roadmap, root README, `.gitignore`, `.editorconfig`, `infra/dev/docker-compose.yml`, git history.

Exit criteria met: decisions documented, repository initialized, no application code written before design.

## 3. Phase 1 — Backend identity, tenancy, API foundation ✅ complete

Delivered: Laravel 13 application in `server/folder-sync-api`, MySQL 8.4 + Redis dev services, Sanctum, Horizon (staff-gated dashboard), modular monolith structure, structured JSON API logging, centralized exception handling with problem details, environment-based configuration (`config/foldersync.php`), request IDs, CORS, auth/API rate limiting.

Identity and tenancy: registration (user + workspace + owner membership + trial subscription + usage record), session login/logout, desktop bootstrap tokens, bearer token revocation, profile read/update, email verification, password reset, workspace creation, members and invitations. All tenant resources are policy-protected with `TenantContext`, `BelongsToTenant`, and `ResolveTenant`; cross-tenant access returns 403/404.

Devices: registration with bootstrap-token exchange, device-bound scoped tokens, duplicate-fingerprint and device-limit checks, subscription gating, heartbeat, rename, and revocation. Device tokens can only view/heartbeat their own device.

Billing foundation: plans, subscriptions, payments, and storage usage migrations/models; plan seeder; plan listing; active-tenant and tenant-scoped subscription endpoints.

Verification: 69 feature tests / 304 assertions passing against MySQL; Pint clean; `composer audit` clean; OpenAPI 3.1 contract at `docs/api/openapi.yaml`.

Follow-ups that belong to later phases, not Phase 1: MFA, payment provider integration and webhooks, invoice generation, staff console screens, backup sets/schedules, storage uploads, snapshots, restores.

## 4. Phase 2 — Web foundation and auth

**Goal:** Customer can register, verify, log in, and land in a usable shell.

Work packages:
1. Scaffold `web/folder-sync-web`: Vite + React + TypeScript + Tailwind CSS, React Router, TanStack Query, react-hook-form + Zod, testing libraries (Vitest, RTL, Playwright).
2. Establish design tokens, typography, spacing, and a minimal component set (button, input, form field, card, table, status badge, dialog) with accessibility semantics. No decorative gradients/glass/AI visuals.
3. API client with cookie credentials, CSRF bootstrap (`/sanctum/csrf-cookie`), typed errors from problem details, and generated types from OpenAPI once available.
4. Screens: register, login, verify email, forgot/reset password, accept invitation, onboarding (company name, timezone), tenant switcher, account settings shell.
5. Playwright tests for register → verify (mailpit or test hook) → login → onboarding.

Files: `web/folder-sync-web/**`, `docs/api/openapi.yaml` (initial subset), CI workflow for web.

**Exit criteria:** Playwright onboarding flow passes; generated API types compile; accessibility smoke check passes; no placeholder success UI.

**Risks:** CSRF/origin mismatch; email verification in automated tests. Mitigate with fixed `FRONTEND_URL` and Mailpit.

## 5. Phase 3 — Devices and backup configuration

Devices are already implemented in Phase 1; this phase adds configuration and the web UI.

Work packages:
1. `backup_sets`, `backup_schedules` tables + models + policies + controllers per section 4 and [database-design.md](database-design.md) section 4.
2. Wire backup-set creation to `PlanCatalog` entitlements (`max_backup_sets`) and subscription status.
3. Web screens: devices list/rename/revoke, backup set list/editor, schedule editor, heartbeat status.
4. Tests: backup-set CRUD, cross-tenant set access, per-role restrictions, schedule validation.

**Exit criteria:** Device lifecycle and backup-set CRUD work with tenant isolation; a device token with `backup:write` can read its own sets and cannot read another tenant's.

**Risks:** Token ability design mistakes. Mitigate with explicit ability tests.

## 6. Phase 4 — Storage engine and backup protocol

Work packages:
1. `chunks`, `chunk_locations`, `backup_runs`, `backup_run_chunks`, `snapshots`, `snapshot_entries`, `upload_parts`, `storage_usage`, `retention_policies` migrations and models.
2. `ChunkStore` service: temp write, bounded zstd decompression, SHA-256 verification, no-clobber atomic rename, dedupe, DB transaction.
3. `ManifestValidator`: schema, size, path rules, chunk ownership and run attachment checks.
4. Backup protocol endpoints (section 5) with idempotency, run state machine, and quota re-check at commit.
5. Snapshot commit transaction + refcount updates + `storage_usage` + audit.
6. GC dry-run command and incremental GC job (no S3 yet; replication phase comes later).
7. Headless console test client implementing the protocol against a local API.
8. Failure-injection tests: truncated manifest, wrong hash, duplicate commit, corrupt chunk, expired run.

**Exit criteria:** Simulated client completes a backup; duplicate data stored once; GC dry-run never selects referenced chunks; crash/corruption tests pass; commit is atomic and idempotent.

**Risks:** Duplicate storage from chunker drift; partial commits. Mitigate with golden chunk tests and transaction tests.

## 7. Phase 5 — Windows client foundation

Work packages:
1. `desktop/FolderSync.sln` and six projects per [desktop-architecture.md](desktop-architecture.md) section 2.
2. `FolderSync.Core` path rules, scan DTOs, manifest model, planners; xUnit golden tests.
3. `FolderSync.ApiClient` with HttpClientFactory, Polly, auth handler, redaction.
4. `FolderSync.LocalStore` EF Core SQLite schema and migrations.
5. `FolderSync.Ipc` DTOs and named-pipe server/client with ACL and caller identity checks.
6. `FolderSync.Service` generic host with scheduler/heartbeat workers and Serilog.
7. WPF shell with login, device registration (via service), dashboard, and backup set list; MVVM structure.
8. Windows CI workflow (`windows-latest`) building and testing the solution.

**Exit criteria:** Install/login/register device/view backup sets works; service runs with UI closed; IPC unauthorized caller rejected; Core tests pass on non-Windows CI where possible.

**Risks:** macOS cannot build WPF. Use Windows runner and keep Core platform-neutral.

## 8. Phase 6 — Backup engine and Tally source

Work packages:
1. `PlainFolderCapture`, `VssVolumeCapture`, `StrictClosedCapture` behind `ISourceCapture`.
2. FastCDC chunker and zstd compressor with streaming and bounded memory.
3. Manifest builder, chunk check/upload workers, resume logic from SQLite, cancellation, bandwidth throttle.
4. Scheduler with missed-run catch-up; file watcher with debounce if desired (backup direction only).
5. Tally process/path detection with configurable registry; UI shows actual `capture_method` and consistency note.
6. Tests: VSS integration on Windows runner, locked file handling, source changed during capture, resume after kill, bandwidth limits.
7. ADR for any Tally native export mechanism only if documented and verified for a specific version. **Do not invent or assume Tally APIs.**

**Exit criteria:** Backup completes while Tally is running via VSS with truthful crash-consistent labeling; strict mode fails clearly if Tally is running; interrupted run resumes; manifest verifies.

**Risks:** Tally consistency (top risk). Mitigate with provenance, strict mode, beta validation. See [backup-engine-design.md](backup-engine-design.md) section 2 and [system-architecture.md](system-architecture.md) section 12.

## 9. Phase 7 — Restore and recovery

Work packages:
1. `restores`, `restore_download_tokens` tables; restore endpoints and state machine.
2. Scoped short-lived download URLs with ownership checks at issue and use.
3. Client restore planner, chunk download with verification, staging directory, whole-file hash verification.
4. Conflict policies (`fail`, `restore_to_new_folder`, `replace_after_confirmation`), safety snapshot, rollback.
5. Tally-safe guided restore workflow with validation step; no claim of success from file counts alone.
6. Web and desktop restore history UI.
7. Failure tests: corrupt chunk, verification failure, canceled restore, conflict at target, automatic rollback.

**Exit criteria:** Full and selective restores hash-verified; failed restore leaves original data intact; web/desktop can initiate and monitor restores; audit records complete.

**Risks:** Corrupted restores. Mitigate with multi-stage verification and rollback drills.

## 10. Phase 8 — Plans, quotas, billing

Work packages:
1. `plans`, `billing_profiles`, `subscriptions`, `invoices`, `payments`, `payment_events` tables and models.
2. Entitlement service replacing Phase 3 stub; enforce storage/devices/sets/retention per plan.
3. Payment provider adapter interface; choose provider by config; implement one adapter after decision is made.
4. Webhook signature verification, idempotent event processing, invoice generation with GST fields.
5. Web screens: plans, checkout, subscription status, upgrade/downgrade, invoices, billing profile.
6. Dunning/status transition jobs; expiry disables new runs and retention pruning only.
7. Tests: webhook replay, forged signature, upgrade/downgrade, quota block with restore still allowed, expiry never deletes data.

**Exit criteria:** Webhook idempotency; upgrade/downgrade flows; quota blocks new backups but never deletes or blocks restore; invoices include correct tax fields.

**Open decision:** Payment provider (Razorpay/Stripe) and billing region. Do not hardcode provider choice in domain code.

## 11. Phase 9 — Web product surfaces and staff console

Work packages:
1. Dashboard with storage usage, recent runs, upcoming schedules, alerts.
2. Snapshot list and file-entry browser with cursor pagination and search.
3. Restore initiation and progress UI.
4. Team/roles, audit log browser, notifications, profile/security settings.
5. Staff console under `/admin/v1`: tenant lookup, suspend, legal hold, device revoke, failed jobs, audit review.
6. Accessibility pass: keyboard, focus, contrast, labels; Playwright coverage for core workflows.

**Exit criteria:** All core workflows operable without developer intervention; accessibility checks pass; staff actions audited.

## 12. Phase 10 — S3 replication, retention, durability

Work packages:
1. S3 disk/config, provider adapter, bucket policy (versioning, SSE, no public access).
2. `ReplicateChunk` and `VerifyReplica` jobs with backoff and alerts; replica status per chunk.
3. Read fallback from S3 with verification and alerting.
4. Retention/purge jobs, deep GC with dry-run and drift threshold.
5. Nightly DB dumps + binlogs to S3.
6. Runbooks: restore drill, primary disk loss, S3 outage, corrupt chunk, GC review.
7. DR drills and results documentation.

**Exit criteria:** Primary disk loss recovered from S3 in a drill; purge safety tests pass; replication backlog monitored; GC dry-run clean.

## 13. Phase 11 — Security hardening and beta

Work packages:
1. TOTP MFA for owners/admins; token rotation; session hardening.
2. Rate limit tuning, abuse tests, dependency/secret scanning.
3. Penetration test; remediate critical/high findings.
4. Load testing (API throughput, large uploads), failure injection, monitoring verification.
5. Legal/privacy documents review for target market (GST, data protection).
6. Pilot customers with real Tally data; capture consistency feedback; validate restored data.
7. Documentation finalization: API, runbooks, support process.

**Exit criteria:** Beta SLA targets met; no critical security findings; successful restore drill with real Tally data; truthful Tally consistency messaging verified in UI.

## 14. Phase 12 — Installer, update, launch

Work packages:
1. Signed MSI/MSIX installer for WPF + service, service registration, pipe ACL, VSS privileges.
2. Signed auto-update with verification and rollback.
3. Release pipeline, production deployment, DNS/TLS, monitoring, backups.
4. Pricing/support onboarding, first customer provisioning.
5. Post-launch observation window.

**Exit criteria:** First paying customer completes backup and restore end-to-end.

## 15. Post-v1 (not in launch scope)

- Two-way folder synchronization with conflict detection, version vectors, tombstones, and loop prevention. Requires a new module and ADR; do not implement implicitly.
- Browser-based desktop login (loopback/OAuth-style flow).
- Mobile monitoring app.
- Web ZIP export for small snapshots.
- Additional storage regions and per-tenant envelope encryption (ADR-0006).

## 16. Cross-phase working rules for AI coding sessions

1. Inspect the repo before changing anything. Never overwrite unfamiliar user work.
2. Read the relevant document in `docs/` before implementing; update it in the same change if reality differs.
3. Use dependency injection; follow existing module/namespace conventions.
4. No fake functionality or placeholder success responses. A method that claims to verify must verify.
5. Every new tenant-owned table/endpoint needs migrations, policies, and a cross-tenant test.
6. Every state machine transition needs a test and an audit entry where listed in [security-architecture.md](security-architecture.md) section 8.
7. Document env variables in `.env.example` and component READMEs. Never commit secrets.
8. Run the relevant test suite before reporting completion; report incomplete work honestly.
9. Architectural or destructive changes require explicit authorization.
10. Do not claim Tally application consistency or vendor integration that has not been verified and recorded in an ADR.
