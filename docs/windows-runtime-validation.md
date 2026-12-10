# Windows Runtime Validation Plan (P2)

**Status:** Not executed. This is a validation plan, not evidence of Windows runtime success.
**Environment required:** physical or virtual Windows 10/11 with administrator access.
**Rule:** results from the macOS build machine are compile-time evidence only. No item below
may be marked passed until it has been executed on Windows with recorded evidence.

## 1. Scope and rules

This plan validates the .NET 10 WPF application and Windows Worker Service that already
exist in `desktop/src`. It does not redesign them.

- Do not weaken service permissions, named-pipe ACLs or DPAPI scope to make a test pass.
- Do not mark an operation successful before its verification step has been executed.
- Do not change application code until a specific defect is reproduced and recorded.
- For every reproduced defect, add an automated test before applying the fix.
- Preserve existing architecture and configuration keys.

## 2. Prerequisites

### Machine

- Windows 10/11 (or Windows Server 2019+) with administrator access.
- A second **standard (non-admin) user account** for IPC ACL testing.
- Ability to disable a network adapter or block egress mid-test.
- PowerShell plus `sc.exe`, Event Viewer / `Get-WinEvent`.
- Sysinternals `pipelist` and `accesschk`, or an equivalent tool to inspect named-pipe ACLs.
- Screenshot capture tool.

### Backend

- Laravel API reachable from the Windows machine. For local validation use
  `http://<api-host>:8001` (port 8000 may be occupied by unrelated software on development machines).
- A registered user with credentials.
- At least one Tally company and one general folder configuration created through the
  web portal.
- The worker `appsettings.json` must set:
  - `FolderSync:ApiBaseUrl` = actual API URL
  - `FolderSync:DatabasePath` = absolute writable path, e.g. `C:\ProgramData\FolderSync\worker.db`
  - `FolderSync:PipeName` = agreed pipe name (default `foldersync-worker`)
  - `FolderSync:PollIntervalSeconds` = 30 for tests
  - `FolderSync:ReconcileIntervalMinutes` = 1 for tests

### Code facts to keep in mind

| Area | Fact |
|---|---|
| Solution | `desktop/FolderSync.slnx` — Core (net10.0), Worker (net10.0), App (net10.0-windows), Core.Tests |
| Service lifetime | `builder.Services.AddWindowsService(...)` in `Worker/Program.cs` |
| Hosted services | `WorkerIpcServer` and `Worker` |
| IPC ACL | Current user of the service process, SYSTEM, Administrators (`WorkerIpcServer.CreatePipe`) |
| Credentials | DPAPI `LocalMachine` in `Core/Security/CredentialStore.cs`; base64 fallback off Windows |
| Monitoring | `FileSystemWatcher` hints + periodic reconciliation (`FolderReconciler`) |
| Retry | `FolderSync:RetryBackoffSeconds` = `[5,20,60,180,600]` |
| Logs | Serilog file sink path `%PROGRAMDATA%/FolderSync/logs/worker-.log` |
| Default API | `https://api.foldersync.cloud` — must be overridden |
| Installer | **No installer project exists** — technology must be chosen before item 13 |

### Potential defects to verify, not assume

1. **Pipe ACL and service account:** if the service runs as LocalSystem,
   `WindowsIdentity.GetCurrent()` is SYSTEM. The ACL then contains SYSTEM and
   Administrators but not the standard interactive user, so WPF run as a standard user
   may be denied. If reproduced, grant the intended interactive user SID or run the
   service as that user — do not grant Everyone.
2. `%PROGRAMDATA%` expansion in the Serilog configuration may not occur; verify the log
   file is actually created at the desired path.
3. The service account needs write access to `ProgramData\FolderSync` and to every
   configured backup folder.

## 3. Evidence template (copy for each item)

```text
Test ID:            P2-01
Date / time:
Windows version:
User account:
Command(s) executed:
Exit code:
Log excerpt (worker-*.log):
Event Viewer entry:
Screenshot file:
Result:             PASS / FAIL / BLOCKED
Defect ID (if any):
Automated test added (if defect):
```

## 4. Validation procedure

### P2-01 — Publish WPF application

```powershell
cd C:\src\FolderSync\desktop
dotnet publish src\FolderSync.App\FolderSync.App.csproj -c Release -r win-x64 `
  --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\app
Get-ChildItem C:\FolderSync\publish\app | Select Name,Length
Get-FileHash C:\FolderSync\publish\app\FolderSync.App.exe -Algorithm SHA256
```

Pass: executable produced and launches on Windows.

### P2-02 — Publish Worker Service

```powershell
dotnet publish src\FolderSync.Worker\FolderSync.Worker.csproj -c Release -r win-x64 `
  --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\worker
Get-FileHash C:\FolderSync\publish\worker\FolderSync.Worker.exe -Algorithm SHA256
```

For ARM64 devices repeat with `-r win-arm64`.

### P2-03 — Install and uninstall the service

```powershell
$service = "FolderSyncWorker"
$path = (Resolve-Path C:\FolderSync\publish\worker\FolderSync.Worker.exe).Path
New-Service -Name $service -DisplayName "FolderSync Background Service" `
  -BinaryPathName $path -StartupType Automatic
Start-Service -Name $service
Get-Service -Name $service
sc.exe qc $service
```

Uninstall:

```powershell
Stop-Service -Name $service
Remove-Service -Name $service
sc.exe qc $service   # should report not found
```

Pass: install, start and clean removal succeed; service name and start type are correct.

### P2-04 — Verify auto-start

```powershell
Restart-Computer -Force
# after reboot
Get-Service FolderSyncWorker | Format-List Name,Status,StartType
Get-WinEvent -FilterHashtable @{LogName='System'; Id=7036} -MaxEvents 20
```

Pass: `Status = Running`, `StartType = Automatic`, event log records the start.

### P2-05 — Worker continues after WPF closes

1. Sign in with WPF; confirm `get_status` IPC response shows `authenticated = true`.
2. Register a folder and start a backup from WPF.
3. Close WPF completely.
4. Wait for the poll/reconcile interval and observe worker log and API job history.

```powershell
Get-Content C:\ProgramData\FolderSync\logs\worker-*.log -Tail 100
Get-Service FolderSyncWorker
```

Pass: job transitions to completed with WPF closed.

### P2-06 — Named Pipe communication and ACL

```powershell
# from administrator account
pipelist | findstr foldersync
accesschk.exe -accepteula -p foldersync-worker
```

Then attempt an IPC `ping` from WPF as:
- administrator user — expected allowed;
- standard user — expected denied if not in ACL.

Record both outcomes and the ACL output.

Pass: only intended identities connect; no ACL weakened. If the standard user is denied
but should be allowed, record defect P2-D01 and add a test before fixing.

### P2-07 — DPAPI credential protection

1. Sign in via WPF so the worker stores the token.
2. Locate the SQLite setting row:

```powershell
sqlite3 C:\ProgramData\FolderSync\worker.db "SELECT value FROM settings WHERE key='access_token';"
```

3. Confirm the value is base64 ciphertext, not plaintext.
4. Reboot and confirm the worker can still call the API.

Pass: no plaintext token on disk; worker decrypts after reboot under LocalMachine.

### P2-08 — Folder monitoring and periodic reconciliation

1. Configure a folder with `ReconcileIntervalMinutes = 1`.
2. Create and modify a file in that folder; check watcher-driven job in logs.
3. Stop the service, change a file while stopped, start the service.
4. Confirm reconciliation queues work without a watcher event.

Pass: both watcher hints and periodic reconciliation produce jobs.

### P2-09 — Large file upload

Create a 2–5 GB representative file in a configured folder, queue a backup and observe:

```powershell
Get-Content C:\ProgramData\FolderSync\logs\worker-*.log -Wait
```

Record API job `uuid`, byte count, chunk count and final SHA-256.

Pass: upload completes and restore hash matches the manifest.

### P2-10 — Network disconnection during upload

1. Start a large upload.
2. Disable the network adapter mid-transfer.

```powershell
Disable-NetAdapter -Name "Wi-Fi" -Confirm:$false
# wait for retry backoff entries
Enable-NetAdapter -Name "Wi-Fi"
```

3. Inspect retry logs and local SQLite `uploads` rows.

```powershell
sqlite3 C:\ProgramData\FolderSync\worker.db "SELECT relative_path,sha256,uploaded FROM uploads;"
```

Pass: retries with configured backoff, resumes, no duplicate uploads.

### P2-11 — Reboot recovery

Start a long job, reboot mid-flight, then after boot check:

```powershell
Get-Content C:\ProgramData\FolderSync\logs\worker-*.log -Tail 200
sqlite3 C:\ProgramData\FolderSync\worker.db "SELECT job_uuid,status FROM jobs;"
```

Pass: interrupted job requeued and completed from local state.

### P2-12 — Backup and restore workflow

1. Create a Tally company backup from WPF or portal.
2. Confirm snapshot provenance and `X-Restored-Sha256`.
3. Restore into an **alternate** directory.
4. Compare hashes and confirm original data unchanged.

```powershell
Get-FileHash <original> -Algorithm SHA256
Get-FileHash <restored> -Algorithm SHA256
```

Pass: hashes equal; original untouched; restore record shows `original_preserved = true`.

### P2-13 — Self-contained installer

No installer project exists. Choose and document the technology (MSIX/WiX/advanced installer),
then produce a signed installer containing both published applications and service
registration steps.

Pass: silent install succeeds on a clean Windows machine; binaries and service are present.

### P2-14 — Installation, upgrade and uninstallation

1. Install v1 → configure folder/token → upgrade to v2 → verify service and SQLite state.
2. Uninstall → verify service removed, binaries removed, customer data intentionally retained.

Pass: upgrade preserves configuration; uninstall is clean and does not destroy backups.

## 5. Sign-off

| Item | Result | Evidence ref | Tester | Date |
|---|---|---|---|---|
| P2-01 | NOT RUN | | | |
| P2-02 | NOT RUN | | | |
| P2-03 | NOT RUN | | | |
| P2-04 | NOT RUN | | | |
| P2-05 | NOT RUN | | | |
| P2-06 | NOT RUN | | | |
| P2-07 | NOT RUN | | | |
| P2-08 | NOT RUN | | | |
| P2-09 | NOT RUN | | | |
| P2-10 | NOT RUN | | | |
| P2-11 | NOT RUN | | | |
| P2-12 | NOT RUN | | | |
| P2-13 | NOT RUN | | | |
| P2-14 | NOT RUN | | | |

**Overall:** NOT VALIDATED. macOS compile success does not satisfy any item above.
Production readiness cannot be claimed until this table is completed with real evidence.
