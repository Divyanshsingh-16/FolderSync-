# Current Project Audit

**Date:** 2026-12-10
**Scope:** read-only repository inspection plus re-execution of all automated suites.
**Method:** inspected source, routes, migrations, configuration and Git state; reran PHP,
Node and .NET commands. Application code was **not** modified during this audit. The
working tree was clean before and after the audit.

## 1. Repository state

- Branch: `main`
- Latest commits:
  - `c7520b7` Register staff:assign command and add regression test
  - `7b2521e` Add role-based admin portal and production deployment runbook
  - `4aded4f` Implement general folder backup and conflict-aware two-way sync
  - `26b19f7` Add React customer portal with live Laravel API integration
  - `e7c8756` Implement subscription billing with Razorpay and Stripe integration
  - `94d7651` Add .NET 10 Windows worker service and WPF desktop application
  - `6a74bf1` Complete Tally backup backend with restore safety and scheduling
- No uncommitted changes.

## 2. Actually implemented modules

| Module | Location | Status |
|---|---|---|
| Identity / tenancy / devices | `app/Modules/Identity`, `Tenancy`, `Devices` | Implemented and tested |
| Storage engine (chunks, snapshots, GC, restore) | `app/Modules/Storage` | Implemented and tested |
| Tally backup / restore | `app/Modules/Tally` | Implemented and tested |
| Billing / subscriptions | `app/Modules/Billing` | Implemented and tested |
| General folders / sync | `app/Modules/Folders` | Implemented and tested |
| Admin API + staff RBAC | `app/Modules/Admin` | Implemented and tested |
| Audit logging | `app/Modules/Auditing` | Implemented |
| Shared .NET library | `desktop/src/FolderSync.Core` | Implemented, builds |
| Windows Worker Service | `desktop/src/FolderSync.Worker` | Implemented, builds; runtime unverified |
| WPF desktop app | `desktop/src/FolderSync.App` | Implemented, builds; runtime unverified |
| React customer portal | `web/src/pages` (12 pages) | Implemented, builds |
| React admin portal | `web/src/pages/admin` (8 pages) | Implemented, builds |

## 3. Backend API endpoint status

`php artisan route:list --path=api/v1 --except-vendor` reports **90 routes**.

| Group | Routes | Notes |
|---|---:|---|
| `admin` | 16 | Full staff RBAC; read endpoints allow all staff roles, mutations require `admin` |
| `tally` | 14 | Companies, schedules, backups, history, restores, signed download tokens |
| `folders` | 12 | CRUD, backup, versions, sync runs, conflicts, deletions |
| `auth` | 11 | Register, login, logout, token, profile, email verification, password reset |
| `tenants` | 10 | Tenant CRUD, members, invitations, subscription |
| `devices` | 7 | Register, list, show, update, heartbeat, revoke, pending jobs |
| `billing` | 6 | Checkout, cancel, resume, payments, events, webhooks |
| `backup-jobs` | 6 | Create, show, chunk check/upload, whole-file upload, complete |
| `snapshots` | 5 | List, show, files, download, chunk |
| `subscription` / `plans` / `invitations` | 3 | Read endpoints |

Evidence: no route stubs were found in controllers; all listed endpoints map to implemented
methods. Webhook route is public by design but verifies provider signatures.

**Stale documentation:** `docs/api/openapi.yaml` still states that backup upload,
snapshots and restores are "not implemented yet". It does not match the current API.

## 4. Frontend page-to-API integration status

### Customer portal (12 pages)

| Page | Backend dependency | Status |
|---|---|---|
| Login / Register | `/auth/login`, `/auth/register`, CSRF cookie | Integrated |
| Dashboard | subscription, devices, companies, histories, snapshots, restores, payments | Integrated, live metrics |
| Plans | `/plans`, `/billing/checkout` | Integrated |
| Subscription | `/subscription`, cancel/resume | Integrated |
| Payments | `/billing/payments` | Integrated |
| Devices | `/devices`, revoke | Integrated |
| Tally history | `/tally/companies` + per-company backup history | Integrated |
| Folder history | `/snapshots` | Integrated but uses generic snapshots, not `/folders` |
| Restores | `/restores`, `/snapshots`, create restore | Integrated |
| Storage | `/subscription`, `/snapshots` | Integrated |
| Settings | `/auth/me`, PATCH `/auth/me`, `/billing/events` | Integrated |

### Admin portal (8 pages)

All eight pages call real `/admin/*` endpoints. Verified pages: overview, customers,
subscriptions, plans, devices, failed jobs, audit, retention.

### Integration gaps in the frontend

Evidence from `web/src/lib/api.ts`:

- No `/folders` API methods — folder configuration cannot be managed from the portal.
- No `/tally/companies/{uuid}/schedules` methods — schedule management is WPF-only.
- No manual backup trigger against `/tally/companies/{uuid}/backups` in the web portal.
- No signed restore-download-token flow.
- `/admin/customers/{uuid}` detail endpoint exists but is not consumed by the UI.
- Admin retention page is read-only; backend has no retention update endpoint.
- Admin cannot create customers or plans; only edit plan limits.

### Local integration status — RESOLVED

- `web/.env.local` now exists with `VITE_API_BASE_URL=http://localhost:8001`.
- Laravel runs on port 8001; port 8000 is still occupied by an unrelated Python
  `uvicorn` process but is no longer used by the portal.
- `config/cors.php` still uses the exact `allowed_origins` value from `FRONTEND_URL`
  (`http://localhost:5173`), which matches the actual browser origin, so no regex
  pattern change was required. `SANCTUM_STATEFUL_DOMAINS` includes `localhost:5173`,
  which is the stateful origin Sanctum checks.
- The user confirmed that login now works end-to-end in the browser.
- Recommended P0 CORS wildcard patterns remain **unnecessary for this setup** and must
  not be used in production.

## 5. Windows Worker Service status

Files in `desktop/src/FolderSync.Worker`: `Program.cs`, `Worker.cs`, `JobRunner.cs`,
`FolderReconciler.cs`, `WorkerIpcServer.cs`.

Implemented:
- `AddWindowsService` lifetime, polling loop, startup recovery of interrupted jobs.
- Local SQLite store (`FolderSync.Core/Persistence/LocalDatabase.cs`).
- FileSystemWatcher hints plus periodic reconciliation as source of truth.
- File stability sampling before capture; rejects actively changing files.
- API client with retry/backoff, resumable upload state, cancellation.
- DPAPI credential protection on Windows.
- Named-pipe IPC with ACL restricted to current user, SYSTEM and Administrators.

Status: **compiles cleanly**, but no Windows runtime execution has occurred. The
acceptance criteria (auto-start, continue after WPF closes, survive reboot/network loss)
are implemented but unverified.

## 6. WPF screen status

Twelve XAML pages exist and compile:
Dashboard, Login, Tally backup configuration, Tally folder selection, General folder
backup, Backup schedules, Backup history, Restore management, Device information,
Subscription/storage usage, Application settings, Activity logs.

MVVM with CommunityToolkit.Mvvm, DI, Serilog and real API calls are present. No runtime
verification on Windows has occurred.

## 7. Database migration status

`php artisan migrate:status` reports **39 migrations, all Ran**, including:
- billing fields, webhook events, subscription events;
- restore download tokens;
- folder configs, sync runs, sync conflicts, folder deletions, job folder link.

No pending migrations were found. Down-migration safety for some added-column migrations
was not exercised.

## 8. Authentication and authorization status

- Laravel Sanctum: stateful SPA cookies for the web portal, bearer tokens with abilities
  (`backup:write`, `restore:read`, `device:heartbeat`, `device:read`) for desktop clients.
- Tenant scoping: `BelongsToTenant` global scope plus explicit `tenant_id` filters;
  tenant isolation tests pass.
- Gates: `accessAdmin`, `supportAdmin`, `manageAdmin`; `TenantPolicy`, `DevicePolicy`,
  `SubscriptionPolicy`.
- Tally mutations require `operateBackups`; restore endpoints require `restoreData`.
- Admin endpoints are behind `auth:sanctum` + `staff`; mutations require admin role.
- `php artisan staff:assign --help` now works (registration fix committed). At audit time
  no staff user had been created yet — `staff:assign divyanshpratapsingh2004@gmail.com admin`
  returned "No user with that email address exists." After the login fix the user should
  rerun the command and verify with the staff-role tinker query.

## 9. Test results obtained by rerunning commands

| Command | Actual result |
|---|---|
| `php artisan test --compact` | **115 passed, 554 assertions** |
| `composer audit` | No security vulnerability advisories |
| `php -m \| grep -i zstd` | `zstd` present |
| `php artisan migrate:status` | 39 Ran, 0 Pending |
| `php artisan route:list --path=api/v1 --except-vendor` | 90 routes |
| `php artisan staff:assign --help` | Command registered with `email`, `role` |
| `npm run build` | Succeeded: 52 modules; JS 308.62 kB (92.73 kB gzip); CSS 15.89 kB |
| `npm test` | **4 passed, 0 failed** |
| `npm run lint` | **0 errors**, 4 warnings |
| `~/.dotnet/dotnet build -c Release` | Build succeeded, **0 warnings, 0 errors** |
| `~/.dotnet/dotnet test --no-build -c Release` | **20 passed, 0 failed** |

Test coverage includes 24 PHP test files and 6 .NET test files. Notable feature tests:
tenant isolation, billing webhooks (success/failure/duplicate/renewal/cancellation),
Tally provenance and restore token single-use, folder conflicts/deletion/large-file/
interrupted-run recovery, admin RBAC and audit logging.

## 10. Security issues and observations

1. Local development CORS is not configured for arbitrary ports, and the frontend is
   pointing at the wrong service on port 8000. This is an integration defect, not a
   backend vulnerability.
2. `config/cors.php` uses exact origins; if wildcard `*` were used with
   `supports_credentials`, browsers would reject it. Use regex patterns in development.
3. No production HTTPS/HSTS configuration has been applied or verified.
4. No security header policy (CSP, X-Frame-Options via web server) is configured in the
   application; this belongs to the Nginx deployment runbook.
5. `CredentialStore` falls back to base64 off Windows for development/tests; on Windows
   it uses DPAPI. Production must run on Windows for the secure path.
6. Billing webhook endpoints are public but signature-verified and idempotent; no
   additional rate limiter is configured on them.
7. Restore download tokens are returned in URLs; URLs may be captured in browser history
   or proxy logs. Tokens are short-lived and single-use, limiting exposure.
8. Admin endpoints return metadata only — no customer file paths or file contents were
   found in admin resources.
9. No plaintext credentials were found in source. Environment-based secrets are used.

## 11. Production readiness gaps

- No VPS provisioning, Nginx, PHP-FPM, HTTPS or certificate configuration executed.
- Redis and Horizon supervisors not configured or observed in production mode.
- S3 replication not exercised; no outage drill performed.
- No database restore drill; RPO/RTO not measured.
- No Windows runtime validation, service install, auto-start or reboot recovery test.
- No signed Windows installer; `dotnet publish` was not executed during this audit.
- No representative Tally dataset backup/restore validation.
- No real Windows filesystem sync integration test.
- No live Razorpay/Stripe payment or webhook drill.
- Webhook timestamps rely on host clock synchronisation, which is not verified.
- `docs/api/openapi.yaml` is stale and contradicts the implemented API.
- Four non-blocking React lint warnings remain.
- Folder conflict policies `new_folder` and `replace_after_confirmation` are declared but
  only `fail` plus explicit resolution is enforced.

## 12. Prioritized next-step implementation plan

### P0 — Fix local integration — COMPLETED
1. ~~Apply development CORS patterns~~ — not needed: exact origin `http://localhost:5173`
   matches the browser and `SANCTUM_STATEFUL_DOMAINS` already includes it.
2. ~~Create `web/.env.local`~~ — done: `VITE_API_BASE_URL=http://localhost:8001`.
3. ~~Restart Vite / start Laravel on 8001~~ — done.
4. ~~Verify CSRF and login~~ — confirmed working by the user.
5. Remaining verification: assign staff via `php artisan staff:assign <email> admin`
   and exercise the admin portal end-to-end.

### P1 — Close frontend feature gaps — COMPLETED (items 7, 8, 10)
7. ~~Web API methods and pages~~ — done: `FolderConfigsPage`, `BackupSchedulesPage`,
   manual Tally backup trigger in `TallyHistoryPage`, signed restore-download token
   flow in `RestoresPage`, plus folder/schedule/backup API methods in `web/src/lib/api.ts`.
   A partial-update request (`UpdateFolderConfigRequest`) was added to the backend so
   enable/disable works with a PATCH containing only `enabled`.
8. ~~Consume `/admin/customers/{uuid}`~~ — done: Details action in `AdminCustomersPage`.
9. Retention update endpoint and UI remain optional/not implemented.
10. ~~Refresh `docs/api/openapi.yaml`~~ — done: stale "not implemented" claim replaced
    with the current scope and a pointer to `route:list` and this audit.

### P2 — Windows validation
11. Run WPF and Worker on a real Windows 10/11 machine.
12. Install/register the service, verify auto-start and named-pipe ACLs.
13. Test real filesystem monitoring, interrupted uploads and reboot recovery.
14. Produce and sign self-contained installers; test clean uninstall.

### P3 — Tally and recovery validation
15. Back up and restore representative TallyPrime and ERP 9 datasets.
16. Validate consistency labeling, activity detection and strict mode.
17. Perform corrupt-chunk, primary disk loss, S3 outage and database restore drills.

### P4 — Production release
18. Provision VPS; configure Nginx, PHP-FPM, MySQL 8.4, Redis, Horizon, HTTPS.
19. Configure private storage, S3 replication, monitoring and encrypted DB backups.
20. Execute every item in `docs/release-checklist.md`; only then claim production readiness.

## 13. Conclusion

The codebase contains implemented source for all ten priority areas and passes all
automated suites that were rerun. The local port/CORS integration issue is resolved and
browser login is confirmed working. The dominant remaining risk is **lack of real
environment verification** (Windows runtime, Tally datasets, production infrastructure,
recovery drills), plus the frontend feature gaps listed in P1. No production readiness
claim is made.
