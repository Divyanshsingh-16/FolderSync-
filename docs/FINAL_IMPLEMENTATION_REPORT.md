# FolderSync Windows implementation report

**Date:** 2026-12-12
**Repository:** `C:\Users\keshav\FolderSYnc\FolderSync-`
**Commit:** `188eab4` (code), installer source uncommitted at `installer/FolderSync.wxs`

> This is not a production-readiness claim. Items requiring credentials, external infrastructure or elevation remain blocked and are listed in `KNOWN_LIMITATIONS.md`.

## 1. Implemented features

- **IPC framing (Phase 1):** 4-byte big-endian length prefix, 1 MiB maximum message, exact reads, 5 s connect / 10 s request / 2 s error-response timeouts, cancellation support, controlled errors for malformed/empty/disconnected requests, no service crash, multiple sequential requests. DACL unchanged.
- **Authentication (Phase 2):** desktop now uses `POST /api/v1/auth/token` (not the stateful `/auth/login`), exchanges the bootstrap token at `POST /api/v1/devices/register`, stores the device token in DPAPI via the worker, persists device UUID, adds IPC `logout` with API token revocation and local cleanup. Passwords are no longer sent over IPC.
- **Folder management (Phase 3):** list/add/enable/disable/remove via IPC and SQLite, duplicate-configuration rejection, WPF list with enable/disable/remove controls, persistence across restart.
- **Synchronisation (Phase 4):** failed jobs are retried (below attempt limit), cancellation is checked per file, streamed file uploads replace unbounded `ReadAllBytesAsync`, files are always uploaded so the server-side manifest entry is not lost when chunks dedupe, chunk checks are batched at the API's 500-hash limit.
- **Service reliability (Phase 5):** config loads from `AppContext.BaseDirectory` regardless of working directory, environment overrides preserved, interrupted jobs requeued at startup, service name standardized to `FolderSyncWorker`.
- **Security (Phase 6/9):** named-pipe DACL remains restricted to the service identity, SYSTEM and Administrators; optional `FolderSync:AllowedClientSids` adds only explicitly configured SIDs and rejects Everyone, Authenticated Users, Anonymous, Users, Network, Interactive and Guests. No TLS verification changes, no secrets logged, no production data used.
- **Installer (Phase 8):** WiX v7 source and built MSI 1.0.0 (`FolderSync-Setup.msi`) with both apps, service registration, ProgramData directories, Start Menu shortcuts, `NeverOverwrite` config, major-upgrade support, and service stop/remove on uninstall.

## 2. Files modified or created

Application:
- `desktop/src/FolderSync.Core/Ipc/IpcFraming.cs` (new)
- `desktop/src/FolderSync.Core/Ipc/IpcProtocol.cs`
- `desktop/src/FolderSync.Core/Http/FolderSyncApiClient.cs`
- `desktop/src/FolderSync.Core/Models/ApiDtos.cs`
- `desktop/src/FolderSync.Core/Options/WorkerOptions.cs`
- `desktop/src/FolderSync.Core/Persistence/LocalDatabase.cs`
- `desktop/src/FolderSync.Core/Security/MachineIdentity.cs` (new)
- `desktop/src/FolderSync.Worker/WorkerIpcServer.cs`
- `desktop/src/FolderSync.Worker/JobRunner.cs`
- `desktop/src/FolderSync.App/ViewModels/LoginViewModel.cs`
- `desktop/src/FolderSync.App/ViewModels/SettingsViewModel.cs`
- `desktop/src/FolderSync.App/ViewModels/GeneralFolderBackupViewModel.cs`
- `desktop/src/FolderSync.App/Views/GeneralFolderBackupPage.xaml`
- `desktop/src/FolderSync.App/Services/AppState.cs`

Tests:
- `desktop/tests/FolderSync.Core.Tests/Ipc/IpcFramingTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Ipc/IpcClientTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Ipc/WorkerIpcServerProtocolTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Ipc/WorkerIpcServerFolderTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Http/FolderSyncApiClientAuthTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Security/MachineIdentityTest.cs` (new)
- `desktop/tests/FolderSync.Core.Tests/Persistence/LocalDatabaseTest.cs`

Installer/docs:
- `installer/FolderSync.wxs` (new)
- `docs/FINAL_IMPLEMENTATION_REPORT.md`, `docs/WINDOWS_INSTALLATION_GUIDE.md`, `docs/TEST_REPORT.md`, `docs/KNOWN_LIMITATIONS.md`
- `docs/windows-test-evidence.md`

## 3. Bugs discovered and fixed

| Bug | Fix |
|---|---|
| IPC timeouts: unbounded JSON streaming on a byte pipe; server waited for EOF | Length-prefixed framing plus bounded timeouts on both sides |
| Login used stateful `/auth/login`, which returns no token for desktop clients | Switched to `/auth/token` |
| No device registration; short-lived bootstrap token used for backups | Added `/devices/register` exchange for a device token |
| IPC login result ignored; password sent over the pipe | WPF checks the response; worker receives only the device token |
| No logout in worker; sign-out cleared only WPF state | Added IPC `logout`, API revocation and DB cleanup |
| Failed jobs never retried | `GetActiveJobs` includes due failed jobs below attempt limit |
| Dedupe skipped file upload, losing the server-side manifest entry | Always stream the file; server deduplicates chunks |
| Whole-file uploads loaded entire file into memory | Streamed `FileStream` upload with per-attempt rewind |
| >500 chunk hashes in one check request caused API 422 | Batched checks at 500 |
| No duplicate folder detection / no enable-disable-remove | Added SQLite methods, IPC commands and WPF UI |
| LocalSystem service could not admit the intended WPF user | Validated `AllowedClientSids` option (never broad groups) |

**Database migrations:** none. No schema or column changes were made.

## 4. Verification summary

- Release build: exit 0, 0 warnings, 0 errors.
- .NET tests: 51 passed, 0 failed, 0 skipped.
- Real Windows IPC: 3 sequential pings, invalid JSON, empty request, mid-request disconnect, then another successful ping; worker stayed alive.
- Published artifacts and hashes: see `docs/TEST_REPORT.md`.
- MSI build: succeeded. Silent install: failed with MSI Error 1925 (insufficient privileges); installer execution/upgrade/uninstall are not verified.

## 5. Remaining limitations

See `KNOWN_LIMITATIONS.md`. Most importantly: no live Laravel API/test credentials, no elevated shell, no end-to-end cloud sync, no download/restore execution, no installer lifecycle test.
