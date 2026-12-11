# FolderSync test report

**Date:** 2026-12-12. Commands were run from `C:\Users\keshav\FolderSYnc\FolderSync-\desktop`. Raw logs: `C:\FolderSync\evidence\`.

## Build and unit tests

| Command | Exit | Result |
|---|---|---|
| `dotnet restore FolderSync.slnx` | 0 | restored |
| `dotnet build FolderSync.slnx -c Release --no-restore` | 0 | 0 warnings, 0 errors |
| `dotnet test FolderSync.slnx -c Release --no-build --logger "trx;LogFileName=core-final-report.trx"` | 0 | **51 passed, 0 failed, 0 skipped** |

Coverage added in this pass: IPC framing (round-trip, fragmentation, invalid/oversized/empty lengths, truncation), client sequential requests, worker malformed/empty/disconnect handling, folder CRUD and duplicate rejection, auth endpoint/token/device-registration/logout, chunk batching, machine fingerprint, failed-job retry.

## Real Windows IPC test (published worker process)

Test config used environment overrides only: pipe `foldersync-ipc-test`, API `http://localhost:8001`, isolated DB. No production API.

```text
ping#1: success=True data={"status":"running"} elapsed_ms=142
ping#2: success=True data={"status":"running"} elapsed_ms=1
ping#3: success=True data={"status":"running"} elapsed_ms=7
invalid_json: success=False error=Invalid JSON request.
empty_request: success=False error=The request was empty.
after_disconnect: success=True
worker_still_alive=True
CLIENT_EXITCODE=0
```

SCM-hosted service IPC was **not** verified: `Stop-Service FolderSyncWorker` failed with `Cannot open FolderSyncWorker service on computer '.'` (shell not elevated), so `C:\FolderSync\ServiceTest\FolderSync.Worker.exe` still contains the pre-framing binary. A client against `foldersync-service-test` timed out as expected for that old binary.

## Publish artifacts

| Artifact | Size (bytes) | SHA-256 |
|---|---:|---|
| `C:\FolderSync\publish\app\FolderSync.App.exe` (win-x64 self-contained single file) | 133,493,207 | `233723A1251A370E3F97B2DE641F1A54D4AA47F2FF6C7BF1529CE1A6F6BB9447` |
| `C:\FolderSync\publish\worker\FolderSync.Worker.exe` (win-x64 self-contained single file) | 79,371,825 | `C08B749CAE7FD10437B5A7DA55B6DF8F6D1F9BB88202F97792A1F89F295E8701` |
| `C:\FolderSync\publish\FolderSync-Setup.msi` (version 1.0.0) | 81,674,240 | `7B0597E2813FA994B11C9867AAF853BD1847E3937148E929D25814320339DE75` |

## Installer

Build command:
```powershell
& 'C:\Program Files\WiX Toolset v7.0\bin\wix.exe' build -acceptEula wix7 `
  -d 'PublishApp=C:\FolderSync\publish\app' `
  -d 'PublishWorker=C:\FolderSync\publish\worker' `
  'C:\Users\keshav\FolderSYnc\FolderSync-\installer\FolderSync.wxs' `
  -out 'C:\FolderSync\publish\FolderSync-Setup.msi'
```
Exit 0. Silent install attempt (`msiexec /i ... /qn`) exited 1603 with **Error 1925: insufficient privileges**. Installation, launch, upgrade and uninstall were therefore **not verified**.

## Not run / blocked

- Authentication against a live Laravel API: no PHP/Composer/MySQL/Redis, no dev user credentials. API behaviour is covered only by mock-handler tests.
- Cloud file synchronisation, restore, network interruption and reboot recovery: require the live API and storage.
- Unauthorized IPC access test: requires a second standard user account.
- SCM service start/stop/auto-start verification: requires elevation.
- Installer lifecycle: requires elevation and a disposable VM.
- TallyPrime / Tally ERP 9 application-level restore verification: requires Tally and customer data (not performed).
