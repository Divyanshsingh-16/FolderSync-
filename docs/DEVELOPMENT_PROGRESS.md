# Development Progress — Final Web Test Closure

## Completed in this session

- **Remaining web tests:** added `SecondaryPages.test.tsx` (Tally History, Backup Schedules, Payments, Storage, Settings, Admin Customers/Plans/Overview/Audit/Devices/Failed Jobs/Subscriptions) and `RemainingPages.test.tsx` (Plans, Subscription, Folder History, Register success/API failure). Tests verify rendering, loading, empty, error states, payloads and user actions. Web suite: **36 tests / 6 files**.
- **Backend subscription enforcement:** Tally company creation now respects plan `max_backup_sets`; regression test added.
- **Desktop security hardening:** RestoreAssembler rejects symlinks in the restore destination; regression test uses a real symlink. Added a test for interrupted restore resume from a persisted partial file with HTTP Range.
- No new bugs remain from these tests; TypeScript, lint and builds are clean.

## Previously completed and committed

Restore, backup scheduling, sync rename/conflict handling, admin retention, hosted checkout, account lifecycle, Tally discovery/VSS abstractions, desktop workers/IPC/themes, earlier web and desktop tests.

## Remaining validation (not implementable on macOS)

1. Windows service lifecycle, named-pipe ACL with a second user, DPAPI, real VSS, real TallyPrime/ERP9, WPF rendering.
2. Live Razorpay/Stripe checkout and webhook validation with real credentials.
3. MySQL 8.4/TiDB compatibility verification.
4. Registry discovery against installed Tally versions.

## External requirements

Razorpay (`RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`), Stripe (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`), Supabase S3 credentials, Redis and MySQL 8.4/TiDB. None were used or exposed.

## Verification after this session

- Backend: 205 tests / 956 assertions passed; Pint clean.
- Web: 36 tests passed; TypeScript clean; build succeeds; lint 0 errors, 4 pre-existing warnings.
- Desktop: Release build succeeds; 84 macOS-compatible tests pass; full suite 85 passed / 7 failed / 92 total — the 7 failures are Windows-only ACL/pipe/path tests.
- `git diff --check` clean.

## Estimated remaining effort

Windows validation: 8–12 h. Live external integration validation: 6–10 h. No macOS-implementable feature work remains.
