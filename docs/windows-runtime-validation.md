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
| Service name | SCM name `FolderSyncWorker` (`WorkerOptions.WindowsServiceName`); display name `FolderSync Background Service` is set by the install command |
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
4. DPAPI `LocalMachine` is machine-scoped, not user-scoped (see P2-07). This is intentional
   so the worker is independent of the interactive user profile, but it means any user
   who can read the SQLite file on that machine can decrypt the token. File ACLs are the
   compensating control.

## 3. Evidence template (copy for each item)

Use `docs/windows-test-evidence.md` to record results. It contains one section for each
test P2-01 through P2-15. A test without a matching evidence section is not complete.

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

This is a **manual registration used only for isolated service validation**. It is not the
production installation path. P2-13/P2-14 validate registration performed by the chosen
installer, which is the authoritative deployment method.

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

The pipe exists only while the worker is running. Use the exact `FolderSync:PipeName`
value from the worker configuration (default `foldersync-worker`).

```cmd
:: enumerate active pipes while the service is running
pipelist.exe | findstr foldersync

:: inspect the pipe's security descriptor (note the \pipe\ prefix)
accesschk.exe -accepteula -l \\.\pipe\foldersync-worker

:: effective access for a specific account
accesschk.exe -accepteula "DOMAIN\StandardUser" \\.\pipe\foldersync-worker
```

`accesschk.exe -p` inspects a **process**, not a named pipe and must not be used here.
The `-l` switch shows the full DACL/SACL; `-v` adds integrity levels. An alternative
programmatic check is `Get-NtNamedPipeFile "\Device\NamedPipe\foldersync-worker"` from
the NtObjectManager PowerShell module.

Record the Windows identity and SID for each test principal:

```powershell
whoami /user
Get-LocalUser | Select-Object Name,SID,Enabled
```

Then attempt an IPC `ping` from WPF as:
- the service's configured user — expected allowed;
- a standard user who is **intentionally** in the ACL — expected allowed;
- a standard user who is not in the ACL — expected denied.

Actual connection evidence must include, for every attempt: the account name and SID,
the client process (`FolderSync.App`), the pipe path `\\.\pipe\<PipeName>`, the timestamp,
the result (allowed/denied), and the exact error text when denied. A screenshot of the
WPF result or a test-client output is required. Do not add `Everyone`,
`Authenticated Users` or Anonymous logon to the pipe.

Pass: only intended identities connect; no ACL weakened. If an intended standard user
is denied (for example because the service runs as LocalSystem and
`WindowsIdentity.GetCurrent()` yields SYSTEM), record defect P2-D01 with the ACL output
and add an automated test before fixing.

### P2-07 — DPAPI credential protection

1. Sign in via WPF so the worker stores the token.
2. Inspect the SQLite setting row **without printing the full value**:

```powershell
sqlite3 C:\ProgramData\FolderSync\worker.db "SELECT substr(value,1,8) || '…[' || length(value) || ' chars]' FROM settings WHERE key='access_token';"
```

3. Classify the stored value by format and length only. Confirm it is not plaintext
   (for example, it does not contain the token prefix or a readable email/password).
   Do not copy the token or the complete ciphertext into notes, tickets or screenshots.
4. Reboot and confirm the worker can still call the API; record only the success/failure
   result, never the token.

**Security implications to record:** `DataProtectionScope.LocalMachine` derives the
DPAPI master key from the machine account, not from the interactive user. Consequences:

- The worker can decrypt the token regardless of which user is logged on — this is why
  it works independently of the WPF user profile.
- Any process running as any user on that machine that can read the SQLite database can
  decrypt the token. Therefore the database file ACL must restrict readers to the
  service account and Administrators (see P2-15).
- The ciphertext is not portable to another machine and is unrecoverable after a machine
  rebuild unless the DPAPI machine key was backed up.
- Changing the service account does not invalidate the ciphertext, because the scope is
  machine-wide.
- On a domain-joined machine DPAPI may use a domain backup key; record whether that is
  acceptable in the target environment.
- `LocalUser` scope would be more restrictive but would tie the token to one user profile,
  contradicting the current architecture. Do not change scope without a documented
  design decision.

Pass: no plaintext token on disk; worker decrypts after reboot under LocalMachine;
database ACL restricts decryptability to intended principals.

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
3. **Capture a Tally baseline before backup:** in TallyPrime / Tally ERP 9, record the
   exact product version, company name, financial year, trial balance totals, a sample
   ledger balance, voucher count and a screenshot of each. This is the authority for
   restore correctness — file counts and hashes alone are not sufficient.
4. Restore into an **alternate** directory using the signed download token.
5. Compare hashes, then start Tally with the restored company path and open the company.
6. Verify the restored company against the baseline: same version opens the data, trial
   balance totals, sampled ledger balance and voucher count match. Use Tally's own
   documented data verification/repair utility where one exists for that version and
   record its output. Tally must be closed before any original-location restore.
7. Confirm the original data directory is unchanged (hashes and Tally view).
8. Record the restore record's `verification_result` and `original_preserved`.

```powershell
Get-FileHash <original> -Algorithm SHA256
Get-FileHash <restored> -Algorithm SHA256
```

Record the two verification layers separately:

- **File-integrity verification:** original and restored SHA-256 values, `X-Restored-Sha256`
  header, chunk/file counts and snapshot UUID.
- **Tally application-level recovery verification:** Tally version, company opened,
  trial balance, sampled ledger balance, voucher count, verification utility output and
  screenshots. A matching hash alone is not application-level recovery.

Pass: both layers pass; original untouched; Tally opens the restored company and all
baseline values match; restore record shows `verification_result = passed` and
`original_preserved = true` for alternate-location restore.

### P2-13 — Self-contained installer

No installer project exists. Choose and document the technology (MSIX/WiX/advanced installer),
then produce a signed installer containing both published applications and **installer-owned**
service registration. This differs from P2-03: P2-03 uses `New-Service` manually only to
validate the worker in isolation; P2-13 validates the production registration path.

Start from a clean service-registration state:

```powershell
sc.exe qc FolderSyncWorker    # must report not found before running the installer
```

If a service already exists (for example from P2-03), remove it with the documented
uninstall procedure and record the `sc qc` output before installing.

Verify and record:

```powershell
Get-AuthenticodeSignature C:\FolderSync\publish\FolderSync-Setup.exe | Format-List *
Get-FileHash C:\FolderSync\publish\FolderSync-Setup.exe -Algorithm SHA256
```

Evidence fields: signature status, signing certificate subject, certificate thumbprint,
timestamp/signing time, timestamp authority, installer SHA-256, and the pre-install
`sc qc` result.

Pass: signature status `Valid`, trusted certificate with recorded thumbprint and
timestamp; silent install succeeds from a clean registration state; binaries and service
are registered by the installer.

### P2-14 — Installation, upgrade and uninstallation

0. Confirm clean service-registration state with `sc.exe qc FolderSyncWorker` (not found).
   If present, remove it first with the documented uninstall procedure.
1. Install v1 via the installer → configure folder/token → upgrade to v2 → verify service
   and SQLite state.
2. Uninstall → verify service removed, binaries removed, customer data intentionally retained.

Pass: upgrade preserves configuration; uninstall is clean and does not destroy backups.

### P2-15 — Service-account filesystem permissions

Determine the service identity:

```powershell
sc.exe qc FolderSyncWorker
(Get-CimInstance Win32_Service -Filter "Name='FolderSyncWorker'").StartName
```

Verify ACLs for:

```powershell
icacls C:\ProgramData\FolderSync
icacls C:\ProgramData\FolderSync\worker.db
icacls C:\ProgramData\FolderSync\appsettings.json
icacls C:\ProgramData\FolderSync\logs
icacls "C:\TallyData\Accounts"        # configured backup folder
```

Required outcomes:

- Service identity has **write** access to `worker.db`, `logs` and the SQLite directory.
- Service identity has **read** access to `appsettings.json`.
- Standard users cannot write `appsettings.json` (would allow redirecting `ApiBaseUrl`
  or `PipeName`).
- Only the service identity and Administrators can read `worker.db` (DPAPI token
  decryptability depends on read access — see P2-07).
- Service identity has read access to configured backup folders; write access is not
  required for backup-only folders.

Negative test (do not weaken permissions to avoid the failure):

1. Remove the service identity's read permission on one configured folder.
2. Queue a job for that folder.
3. Confirm the job **fails** with an access-denied error in the worker log and API
   `error_code`; confirm no success is reported.
4. Restore the permission and confirm the same job then succeeds.

Record `icacls` output before and after, the failing job UUID and the log excerpt.

Pass: positive and negative permission tests behave as above.

## 5. Installer selection criteria

No installer project exists in the repository. Choose the packaging technology before
P2-13 and record the decision here.

| Criterion | Requirement |
|---|---|
| Signature | Signed with a controlled code-signing certificate; signature status `Valid`; certificate thumbprint and RFC3161 timestamp recorded |
| Payload | Self-contained .NET 10 output for `win-x64` (and `win-arm64` if supported) |
| Service registration | Creates `FolderSyncWorker` with the reviewed account and `Automatic` start; no ACL weakening |
| Configuration | Writes `appsettings.json` with reviewed `ApiBaseUrl`, `DatabasePath`, `PipeName`; no secrets in the installer |
| Upgrade | In-place upgrade preserves SQLite state, logs and custom configuration; defined rollback |
| Uninstall | Removes service, binaries and shortcuts; preserves customer backup data by default |
| Silent install | Supports unattended install for managed deployment |
| Repair | Can reinstall damaged binaries without deleting `ProgramData\FolderSync` |
| Determinism | Installer hash recorded per release; reproducible build |
| Logging | Installer writes a log to a known location for evidence |
| Data protection | Installer does not grant `Everyone` or standard users write access to config/DB |

Recommended: **WiX Toolset MSI** for classic Windows Service deployment with explicit
service account, ACL and upgrade control. MSIX is acceptable only if the chosen service
and ProgramData model can be expressed without relaxing permissions; record the
decision and rationale before implementation.

## 6. Sign-off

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
| P2-15 | NOT RUN | | | |

**Installer decision:** NOT SELECTED

**Overall:** NOT VALIDATED. macOS compile success does not satisfy any item above.
Production readiness cannot be claimed until this table is completed with real evidence.
