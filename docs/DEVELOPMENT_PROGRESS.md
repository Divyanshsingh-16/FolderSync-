# Development Progress — Final Closure Pass

## Completed in this pass

- **Frontend coverage:** added a shared mock harness and workflow tests for Dashboard, Devices, Restores, Sync Conflicts, Admin Retention, Registration validation, and loading/error states (20 web tests total). Discovered and fixed a genuine dashboard defect: a null subscription caused `TypeError` when rendering subscription/storage stats; stats now degrade safely. Sync Conflicts now renders an explicit empty state when no sync folders exist.
- **Desktop worker/IPC coverage:** added tests for login payload validation, logout credential clearing, `refresh_restores`, malformed resolve-conflict payloads, and Worker start/stop with cancellation (82 macOS-compatible desktop tests total).
- **Tally discovery:** added registry-based discovery via `reg.exe` with a platform-independent parser (`ParseRegistryOutput`), guarded to fail safe on non-Windows. Tests cover parser output and non-Windows safety.
- **Lint cleanup:** removed newly introduced React effect warnings by replacing auto-accept/auto-verify effects with explicit user actions; four pre-existing lint warnings remain.

## Completed earlier (already committed)

Restore workflow with file selection and original paths, scheduled folder backups, sync rename detection, admin retention management, hosted checkout, web account lifecycle and conflict pages, desktop restore/sync/capture/theme support, component and worker tests.

## Remaining implementation gaps

1. Component tests for the remaining secondary web pages (Tally history, schedules, payments, storage, settings, all admin pages except retention).
2. IPC authorization tests for the Windows-only named-pipe ACL path and DPAPI-backed credential flow.
3. Worker recovery tests for interrupted downloads with real partial files (range logic is tested at API and offset level).
4. Registry discovery against real TallyPrime/ERP9 installations.
5. VSS consistency semantics and cleanup on real Windows with elevation.
6. Live Razorpay/Stripe checkout and webhook validation with real credentials.

## Windows-only requirements

Windows 10/11 with administrator access, a second standard user for ACL tests, TallyPrime or ERP9 installed with representative company data, and signed service/installer validation. None of this has been validated on macOS.

## External provider requirements

Razorpay (`RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`), Stripe (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`), Supabase S3 credentials, and a MySQL 8.4/TiDB connection. No production credentials were used or exposed.

## Verification after this pass

- Backend: 204 tests / 952 assertions passed; Pint clean.
- Web: 20 tests passed; TypeScript clean; production build succeeds; lint 0 errors, 4 pre-existing warnings.
- Desktop: Release build succeeds; 82 macOS-compatible tests passed; 7 Windows-only tests remain excluded on macOS.
- `git diff --check` clean.

## Estimated remaining effort

Web secondary-page component tests: 6–10 h. Windows validation: 8–12 h. Live external integration validation: 6–10 h. No known macOS-implementable feature work remains.
