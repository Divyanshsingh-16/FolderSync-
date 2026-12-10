# Desktop Architecture

**Status:** Authoritative design for the Windows client. Version 1.0 — 2026-12-10.
**Stack:** C#, .NET 10, WPF, MVVM (CommunityToolkit.Mvvm), Windows Worker Service, Microsoft.Extensions.Hosting/DI, SQLite + EF Core, HttpClientFactory, Serilog, DPAPI / Windows Credential Manager.
**Related:** [system-architecture.md](system-architecture.md), [api-specification.md](api-specification.md), [backup-engine-design.md](backup-engine-design.md), [database-design.md](database-design.md).

## 1. Process model

Two processes. The service is the authority on the machine; the UI is a client.

```mermaid
flowchart LR
    subgraph UIProc["FolderSync.Desktop.exe (interactive user)"]
        VM["ViewModels<br/>CommunityToolkit.Mvvm"]
        V["Views (XAML)"]
        IPCClient["IpcClient"]
        VM --- V
        VM --> IPCClient
    end

    subgraph SvcProc["FolderSync.Service.exe (Windows Service)"]
        Host["Generic Host<br/>Microsoft.Extensions.Hosting"]
        Scheduler["SchedulerWorker"]
        Backup["BackupWorker"]
        Restore["RestoreWorker"]
        Heartbeat["HeartbeatWorker"]
        IpcServer["NamedPipeServer"]
        Store["SQLite / EF Core"]
        Engine["FolderSync.Core"]
        Api["FolderSync.ApiClient"]
        Host --- Scheduler
        Host --- Backup
        Host --- Restore
        Host --- Heartbeat
        Host --- IpcServer
        Backup --> Engine
        Restore --> Engine
        Backup --> Store
        Restore --> Store
        Engine --> Api
    end

    IPCClient -->|"JSON over ACL-protected named pipe"| IpcServer
```

Rules:
- Closing the WPF app must not stop a running backup or restore.
- The service starts on machine boot (Automatic, delayed start acceptable) and runs even when no user is logged in.
- VSS requires appropriate privileges; run under LocalSystem or a dedicated account granted the required rights. Document the choice in the installer runbook.
- The service never launches the UI. The UI may offer to start the service if it is stopped, subject to OS permissions.

## 2. Solution structure

```
desktop/
├── FolderSync.sln
├── Directory.Build.props          # shared TargetFramework, nullable, analyzers
├── src/
│   ├── FolderSync.Core/           # pure engine, no UI/Windows-service dependency
│   │   ├── Scanning/
│   │   ├── Chunking/
│   │   ├── Manifests/
│   │   ├── Upload/
│   │   ├── Restore/
│   │   └── Paths/
│   ├── FolderSync.ApiClient/      # typed HttpClient, Polly retry, auth handler
│   ├── FolderSync.LocalStore/     # EF Core SQLite DbContext + migrations
│   ├── FolderSync.Ipc/            # shared request/response DTOs + pipe protocol
│   ├── FolderSync.Service/        # hosting, VSS, workers, IPC server, Serilog
│   └── FolderSync.Desktop/        # WPF views, ViewModels, services, App.xaml
└── tests/
    ├── FolderSync.Core.Tests/     # xUnit: chunker golden tests, path rules, planners
    ├── FolderSync.Service.Tests/  # xUnit: workers, IPC contract, VSS mocks
    └── FolderSync.IntegrationTests/ # Windows-only: real service + local API
```

Dependency direction (one-way):

```
Desktop → Ipc → Core
Service → Ipc, Core, LocalStore, ApiClient
Core → (no dependency on Desktop, Service, or ApiClient)
```

`FolderSync.Core` must remain platform-neutral enough to run in Linux CI. All Windows/VSS code lives in `FolderSync.Service` behind interfaces such as `ISourceCapture` and `IVssSnapshot`.

## 3. FolderSync.Core

### Scanning model

- `IFileSystemScanner` yields `DiscoveredEntry` records (relative path, type, size, last write time UTC, attributes, optional symlink target) as `IAsyncEnumerable<T>`.
- Symlinks are recorded but never followed.
- Path validation is centralized in `RelativePathRules`: reject absolute paths, rooted paths, `..` segments, Windows reserved device names, alternate data stream syntax (`:`), UNC paths, and paths exceeding configured length. The same rules run client-side before upload and server-side at commit and restore.
- Scan results are streamed into chunking; never materialize a whole directory tree in memory.

### Chunking

- FastCDC with average target ~1 MiB, bounded min/max (tune against real Tally data in Phase 6).
- SHA-256 computed over plaintext; Zstandard compresses before upload. Declared plaintext size and hash travel with each chunk.
- Golden-file tests pin chunk boundaries for fixed inputs so a refactor cannot silently change dedupe behavior.

### Manifest format

Canonical JSON, compressed with zstd, content-addressed by SHA-256 of the compressed bytes. Field names snake_case to match the API.

```json
{
  "version": 1,
  "backup_set_uuid": "...",
  "captured_at": "2026-12-10T09:00:00Z",
  "capture_method": "vss",
  "consistency_note": "crash-consistent VSS image",
  "files": [
    {
      "path": "Company/Files/ledger.tally",
      "type": "file",
      "size": 245760,
      "modified_at": "2026-12-10T08:55:00Z",
      "file_sha256": "<64 hex>",
      "chunks": [
        { "sha256": "<64 hex>", "plain_size": 1048576 },
        { "sha256": "<64 hex>", "plain_size": 140784 }
      ]
    }
  ]
}
```

Rules:
- `chunks` order is the file reconstruction order.
- The server validates every chunk hash against its own tenant-owned chunk records.
- No field in the manifest may be treated as an ownership or authorization claim.

### Upload and restore planners

- `UploadPlanner` takes scan/chunk output and produces an ordered work queue with resumable state keys (hash + source path + offset).
- `RestorePlanner` takes a manifest and selection, produces download tasks and a staging plan, and computes the whole-file verification expected values.
- Both planners are pure and unit-testable with synthetic manifests.

## 4. FolderSync.ApiClient

- `IHttpClientFactory` with named clients: `api`, `chunk-upload`, `chunk-download`.
- `DelegatingHandler` attaches the current device token from the credential store. Tokens never appear in Serilog output; Serilog destructuring policies redact `Token`, `Password`, and `Authorization`.
- Polly policies: exponential backoff with jitter on 429/5xx and transient network errors; no retry on 4xx validation/policy errors; respect `Retry-After`.
- Timeouts: short for check endpoints, long for chunk transfers, with per-attempt cancellation.
- Responses are parsed into typed DTOs; unknown fields are ignored, missing required fields cause a typed error, never a silent default.
- 401 from the API triggers token refresh (if a refresh token flow exists) or a `DeviceTokenRevoked` event that the UI surfaces; the service stops scheduling new work but preserves local state.

## 5. FolderSync.LocalStore (SQLite / EF Core)

SQLite is a local cache and resume journal. The server remains authoritative.

Local tables:

| Table | Purpose |
|-------|---------|
| `DeviceState` | Device UUID, token metadata (not plaintext), last heartbeat |
| `SettingsCache` | Backup set definitions synced from API, last sync timestamp |
| `RunQueue` | Scheduled/pending runs, status, priority |
| `RunState` | Run UUID, phase, counters, current error |
| `UploadItem` | `(run_id, sha256, source_path, offset, state)` for resume |
| `ManifestUploadState` | Parts uploaded, expected total |
| `RestoreState` | Restore UUID, phase, staging path, verified counts |
| `OperationLog` | Local structured operation history for support |

Rules:
- All writes are idempotent by natural key (`run_id + sha256`, `part_number`, etc.).
- WAL mode enabled; single writer via a serialized EF Core DbContext factory.
- Schema migrations shipped with the installer; a failed migration must not delete the database file.
- If the local database is corrupt or missing, the service recreates it and re-queries the API for device state. A local database is never a reason to refuse a restore.
- No customer plaintext chunks are stored in SQLite; only paths, hashes, and metadata.

## 6. IPC protocol (WPF ↔ Service)

Transport: Windows named pipe, JSON messages with a length prefix and schema version.

Security:
- Pipe ACL allows only the current interactive user and the service account. Use `PipeSecurity` with explicit identities; never `Everyone`.
- The service obtains the caller identity from the pipe and treats it as authoritative. No message may carry a claimed user identity.
- Local only. No TCP listener, no HTTP endpoint on the service.

Message envelope:

```json
{
  "schema_version": 1,
  "request_id": "01JPM8...",
  "type": "StartBackup",
  "payload": { "backup_set_uuid": "..." }
}
```

Response:

```json
{
  "schema_version": 1,
  "request_id": "01JPM8...",
  "ok": true,
  "result": { "run_uuid": "..." },
  "error": null
}
```

Request types (v1):

| Type | Direction | Purpose |
|------|-----------|---------|
| `GetStatus` | UI → Service | Service health, token state, active jobs |
| `ListBackupSets` | UI → Service | Cached sets from LocalStore |
| `RefreshFromServer` | UI → Service | Pull device/backup-set state from API |
| `StartBackup` | UI → Service | Queue a run |
| `CancelRun` | UI → Service | Cancel a run (best-effort at chunk boundary) |
| `RequestRestore` | UI → Service | Queue a restore |
| `CancelRestore` | UI → Service | Cancel a restore |
| `GetRestoreHistory` | UI → Service | Local cached history |
| `SubscribeProgress` | UI → Service | Open event stream |
| `ProgressEvent` | Service → UI | Push progress with `request_id` correlation |

Rules:
- Unknown message types are rejected with an error; no forward-compatibility shortcuts that ignore arbitrary payloads.
- The UI never sends tokens, paths to upload, or file bytes over IPC. It sends an intent and a resource identifier.
- Progress events are safe to drop; the UI re-syncs with `GetStatus` on reconnect.

## 7. WPF / MVVM structure

- CommunityToolkit.Mvvm `ObservableObject`, `RelayCommand`, `AsyncRelayCommand`, `Messenger` for decoupled navigation events.
- Views: `LoginView`, `OnboardingView`, `DashboardView`, `BackupSetsView`, `BackupSetEditorView`, `ScheduleView`, `BackupProgressView`, `HistoryView`, `RestoreView`, `SettingsView`.
- ViewModels depend on `IServiceClient` (IPC abstraction) and `INavigationService`; no ViewModel calls the API or touches the file system directly.
- Design language: restrained business UI, neutral palette, consistent spacing and typography, clear information hierarchy. No gradients, glass effects, decorative icons, or AI-generated visuals.
- Accessibility: keyboard navigation, focus indicators, contrast, screen-reader labels for progress and error states.
- `App.xaml` hosts the DI container and a single long-lived `IpcClient` with reconnect logic.

## 8. Credential storage

- Device token stored via DPAPI or Windows Credential Manager, keyed by tenant UUID + device UUID.
- Bootstrap token exists only in memory during registration and is deleted after the device token is issued.
- Plaintext tokens never go to SQLite, Serilog, crash dumps (where avoidable), or IPC messages.
- On `DeviceTokenRevoked`, clear the stored credential and require the user to sign in again.

## 9. Logging and diagnostics

- Serilog with structured properties: `TenantId`, `DeviceId`, `RunId`, `RestoreId`, `CorrelationId`.
- Sinks: rolling file in `%PROGRAMDATA%\FolderSync\Logs\` with ACL restricting access to administrators and the service account. Optional forwarder to the server with explicit user consent.
- Redaction: `Token`, `Password`, `Authorization`, `MachineFingerprint`, and full source paths are removed or hashed by default.
- Local log retention: configurable, default 14 days.
- Errors include stable codes from the API taxonomy plus local codes (`ipc.unauthorized`, `vss.snapshot_failed`, `sqlite.migration_failed`).

## 10. Installation and updates (Phase 12)

- Signed MSI/MSIX installer installs both executables, registers the service, configures the pipe ACL, creates program data directories, and grants VSS privileges where required.
- Uninstall stops and removes the service but leaves local logs for support; it does not delete server data.
- Auto-update downloads a signed artifact, verifies signature and hash, stages it, and applies it when no run is active. Unsigned updates are rejected.
- Rollback on failed update keeps the previous version intact.

## 11. Testing constraints

This repository is developed on macOS. WPF and the Windows service cannot be built or run here.

- `FolderSync.Core.Tests` and `FolderSync.ApiClient` tests run on any OS in CI (`windows-latest` also runs the full solution).
- Service and IPC integration tests require a Windows runner.
- End-to-end protocol tests use a headless console client that talks to the real Laravel API; they do not require WPF.
- Every IPC contract change updates `FolderSync.Ipc` DTOs, this document, and an integration test together.

## 12. Key risks

| Risk | Mitigation |
|------|------------|
| UI assumed to own backup state | Service owns all state; IPC carries intents only |
| Pipe impersonation | Explicit ACL + caller identity check |
| VSS privileges missing | Installer checks and documents; run fails with actionable error code |
| Local SQLite loss | Treat as cache; rebuild from API |
| Token leakage | Credential Manager/DPAPI, Serilog redaction, no token in IPC |
| Platform gap on macOS | Windows CI runner from Phase 5 onward; platform-neutral core |
