# Development Progress — End-to-End Completion

## Session 2026-12-13 (second pass) — completed

- **Admin retention management:** editable `PATCH /api/v1/admin/retention-policies/{policy}` with admin-only authorization, plan-limit validation, audit logging, and an editable admin web page. `RetentionService` now caps effective retention by the plan's `retention_days` and protects snapshots referenced by active/pending restores.
- **Rename/move detection:** `FolderSyncService` now detects unambiguous content-hash renames between local and remote manifests (`plan.moves`), skips the corresponding deletion and upload, and treats ambiguous hashes safely as delete+add. Tests added for both cases.
- **Byte-offset resume:** `FolderSyncApiClient.DownloadChunkRangeAsync` issues HTTP Range requests and validates 206/Content-Range; `RestoreRunner` persists offsets and partial bytes in SQLite (`restore_downloads`), resumes after restart, and clears state after success. Tests for range parsing and offset persistence.
- **Source capture abstractions:** `ISourceCapture`, `PlainFolderSourceCapture`, and a Windows `WindowsVssSourceCapture` using `vssadmin` with guaranteed cleanup; `TallyCompanyDiscovery` with `Tally.ini` parsing and safe non-Windows behavior. Tests added.
- **Original-location restore:** restore requests derive `source_path` from the Tally company when mode is `original`, require closed attestation, and reject unavailable original paths. Tests added.
- **Hosted checkout:** Stripe checkout URL exposed; Razorpay payment-link URL created through the gateway abstraction; missing credentials produce `provider_not_configured` without simulated success. Web plans page links to the hosted URL. Tests added.
- **WPF themes:** light/dark brush palette applied via `ThemeService`, persisted in local SQLite, with a settings toggle.
- **Frontend component tests:** added LoginPage and FolderConfigsPage rendering/workflow tests (13 web tests total). Folder path column now shows the real path.
- **Worker-level tests:** added `FolderSyncRunner` and `RestoreRunner` integration tests using a fake HTTP handler (74 macOS-compatible desktop tests total).

## Still genuinely requiring Windows/external validation

1. Windows service install/start/stop/reboot, named-pipe ACL with a second user, DPAPI, long paths.
2. Real VSS shadow creation and cleanup on Windows with elevation; real Tally datasets and locked-file behavior.
3. Tally company discovery against actual TallyPrime/ERP9 installations.
4. Live Razorpay/Stripe checkout, webhook delivery and signature verification with real credentials.
5. MySQL 8.4/TiDB compatibility (tests use MariaDB 12.3.2).

## Estimated remaining effort

Manual Windows validation: 8–12 h. Live external integration validation: 6–10 h. No remaining macOS-implementable feature work is known.

## Verification after this session

- Backend: 204 tests / 952 assertions passed; Pint clean.
- Web: 13 tests passed; TypeScript clean; production build succeeds; lint 0 errors, 6 pre-existing warnings.
- Desktop: build succeeds; 74 macOS-compatible tests passed; 7 Windows-only tests still fail on macOS by design.
- `git diff --check` clean. No commits, pushes, merges, deployments or infrastructure changes.
