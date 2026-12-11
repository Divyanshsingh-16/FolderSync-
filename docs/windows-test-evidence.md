# Windows Test Evidence Template

**Purpose:** record actual results for `docs/windows-runtime-validation.md`.
**Status rule:** every test remains `NOT RUN` until it is executed on a real Windows
10/11 machine. Do not copy results from macOS builds, CI, or simulated runs.
This file is the evidence companion to `docs/windows-runtime-validation.md`; every test
P2-01 through P2-15 has one matching section below.

## Environment record

| Field | Value |
|---|---|
| Tester | OpenCode agent on `LAPTOP-1QC9KIVO`, user `laptop-1qc9kivo\keshav` (shell not elevated: `IsInRole(Administrator) = False`, integrity `S-1-16-8192`) |
| Date / time | 2026-12-10 23:30–23:42 UTC+05:30 |
| Windows edition / build | Microsoft Windows 11 Home Single Language, version 10.0.26300, build 26300, x64 |
| Machine / VM name | LAPTOP-1QC9KIVO (physical machine) |
| Service account | Not installed — no service exists; SCM name standardized in code and docs as `FolderSyncWorker` (`WorkerOptions.WindowsServiceName`); display name `FolderSync Background Service` is set by the install command. Actual SCM state remains unverified because service installation is out of scope for this pass. |
| Standard test user | Not provided — P2-06 and P2-15 negative tests remain NOT RUN |
| API base URL used | `http://localhost:8001` (test-only override in `C:\FolderSync\evidence\worker-run\appsettings.json`; no live API was available) |
| Worker version / commit | `b44478b3fc4fb08fe15ec0c62e12225aa1798f51` |
| WPF version / commit | `b44478b3fc4fb08fe15ec0c62e12225aa1798f51` |
| Installer version / hash | None — no installer project exists; P2-13/P2-14 NOT RUN |

Repository root used for all commands: `C:\Users\keshav\FolderSYnc\FolderSync-` (the paths in `windows-runtime-validation.md` referring to `C:\src\FolderSync` do not exist on this machine).
Raw command output is stored under `C:\FolderSync\evidence\` (outside the repository). This is execution evidence on real Windows 11, not macOS or CI.

## Evidence conventions

- Attach raw command output, not paraphrases.
- Include screenshot filenames relative to `docs/evidence/windows/`.
- Include relevant `worker-*.log` excerpts with timestamps.
- Include Event Viewer entries (source, ID, timestamp).
- A failed test must record an error code or log excerpt; "did not work" is insufficient.
- Every reproduced defect gets an ID `P2-Dnn` and an automated test reference.

## Build and automated-test evidence (Phase 3)

All commands were run from `C:\Users\keshav\FolderSYnc\FolderSync-\desktop`.

```text
dotnet --info                                            exit 0
  SDK 10.0.401, MSBuild 18.9.11, runtimes 10.0.12
  (Microsoft.NETCore.App / AspNetCore.App / WindowsDesktop.App); global.json not found
dotnet restore FolderSync.slnx                           exit 0  ("All projects are up-to-date for restore.")
dotnet build FolderSync.slnx -c Release --no-restore     exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build        exit 1  (initial run: Failed 1, Passed 19, Total 20)
  --logger "trx;LogFileName=core.trx"
```

Initial failing test (captured verbatim in `C:\FolderSync\evidence\test.log` and `testresults\core.trx`):

```text
Failed FolderSync.Core.Tests.Files.FileStabilityDetectorTest.WaitUntilStableAsync_ReturnsChangedForActivelyModifiedFile
Error Message: Assert.Equal() Failure: Values differ
Expected: Changed
Actual:   Stable
Stack Trace: ...FileStabilityDetectorTest.cs:line 47
```

The same test failed on 6/6 isolated reruns (`test-flakiness.log`). A dedicated-thread diagnostic (`stability-diagnostic.log`) showed the writer's first append landing at 24–29 ms while the detector sampled a 20 ms window at t=0 and t≈27 ms, returning `Stable`. Root cause: the test's `Task.Run` scheduling assumption, not the production 1500 ms stability interval. An automated regression test `WaitUntilStableAsync_ReturnsChangedWhenModifiedDuringSampleWindow` was added and the two tests were changed to use a dedicated writer thread that modifies the file continuously until the detector returns. No application code was changed.

```text
dotnet build FolderSync.slnx -c Release --no-restore     exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build        exit 0  (Passed 21, Failed 0, Total 21)
  --logger "trx;LogFileName=core-final.trx"
5 consecutive full-suite reruns: 21/21 passed each time (test-repeat.log)
```

### WPF execution (build output)

```text
Command: Start-Process ...\src\FolderSync.App\bin\Release\net10.0-windows\FolderSync.App.exe
Result: process stayed alive with MainWindowTitle "FolderSync", but startup aborted with an
        unhandled XamlParseException (wpf-stderr.log):
  System.Exception: Cannot find resource named 'BooleanToVisibilityConverter'. Resource names are case sensitive.
  at FolderSync.App.Views.LoginPage.InitializeComponent() in LoginPage.xaml:line 1
  at FolderSync.App.App.OnStartup(...) in App.xaml.cs:line 82
Screenshot: C:\FolderSync\evidence\wpf-launch.png (shows the desktop, not a usable FolderSync window)
Defect: P2-D02
```

### Worker console execution (build output)

```text
Working directory: C:\FolderSync\evidence\worker-run (test-only appsettings.json)
Command: Start-Process ...\src\FolderSync.Worker\bin\Release\net10.0\FolderSync.Worker.exe
Result: exit after ~0.1 s; worker-test.db and logs\worker-20261210.log were created,
        then the IPC hosted service failed (worker-stdout.log):
  System.UnauthorizedAccessException: Attempted to perform an unauthorized operation.
  at System.IO.Pipes.PipeSecurity.Persist(SafeHandle handle)
  at FolderSync.Worker.WorkerIpcServer.CreatePipe() in WorkerIpcServer.cs:line 104
  FTL: BackgroundServiceExceptionBehavior StopHost — host stopped
Defect: P2-D03
```

## Fix verification (approved fixes, 2026-12-11)

Scope: P2-D02, P2-D03, P2-D04 and service-name standardization only. No service installation or elevated permission tests were performed.

```text
dotnet restore FolderSync.slnx                          exit 0
dotnet build FolderSync.slnx -c Release --no-restore   exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build       exit 0  (Passed 22, Failed 0, Total 22)
  --logger "trx;LogFileName=core-fixed-final.trx"
  Includes new automated test WorkerIpcServerTest.BuildPipeSecurity_AllowsOnlyServiceIdentitySystemAndAdministrators
  which asserts: current service identity = ReadWrite, S-1-5-18 = FullControl,
  S-1-5-32-544 = FullControl, no Deny rules, and no S-1-1-0 / S-1-5-11 /
  S-1-5-7 / S-1-5-32-545 ACEs.
```

Publish (win-x64, self-contained, single-file):

```text
FolderSync.App.exe    C:\FolderSync\publish\app\FolderSync.App.exe
  length 133,470,167; SHA-256 2743E2EE2EAF57E797BECAAD61015953873019B22F098C6D0E0D96AF8085F08F
FolderSync.Worker.exe C:\FolderSync\publish\worker\FolderSync.Worker.exe
  length  79,352,881; SHA-256 A83ACD5A073E4307111B48CF11494BC53E89472CBFAF8B5B82017FD4D6A41804
Both publishes exit 0. Worker publish now embeds the native SQLite library
(e_sqlite3.dll is no longer a sidecar file): IncludeNativeLibrariesForSelfExtract=true.
```

WPF verification:

```text
Published EXE launched; stderr length 0; MainWindowTitle "FolderSync".
Window captured directly with PrintWindow (1180 x 760): C:\FolderSync\evidence\wpf-window.png
shows the rendered navigation rail and the "Sign in to FolderSync" LoginPage.
Both pages verified to resolve their converters:
  App.xaml resources loaded
  LoginPage.xaml: parsed as System.Windows.Controls.Page
  DashboardPage.xaml: parsed as System.Windows.Controls.Page
  BooleanToVisibilityConverter resource: BooleanToVisibilityConverter
Evidence: wpf-pages-verify3.log, wpf-window-capture2.log, wpf-fixed5-stderr.log
```

Worker verification (published single-file EXE, test-only config in `C:\FolderSync\evidence\worker-run`):

```text
Process remained alive after 12 s (no crash); worker-test.db was created.
stdout: [INF] FolderSync IPC server listening on foldersync-validation
        [INF] Recovered 0 interrupted job(s)
No DllNotFoundException, no UnauthorizedAccessException, stderr empty.
Evidence: worker-fixed.log, worker-fixed-stdout.log, worker-pipe-acl.log
Named-pipe DACL composition is verified by the automated test above (same BuildPipeSecurity()
method used by creation-time CreateNamedPipe); live ACL dump with accesschk was unavailable.
```

Service-name standardization:

```text
Code: WorkerOptions.WindowsServiceName = "FolderSyncWorker"; Program.cs uses it in
      AddWindowsService(...). Fatal log text also uses "FolderSyncWorker".
Docs: windows-runtime-validation.md, windows-service-install.md and this file use
      SCM name FolderSyncWorker; display name remains "FolderSync Background Service".
Verification: compile-time/automated inspection only. Actual SCM Name/DisplayName cannot
      be verified until service installation is performed (P2-03 remains NOT RUN).
```

## Configuration loading verification (pre-P2-03, 2026-12-11)

No service was installed and no production API was used.

```text
dotnet build FolderSync.slnx -c Release --no-restore   exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build       exit 0  (Passed 25, Failed 0, Total 25)
  3 new tests:
  - CreateBuilder_LoadsExecutableDirectoryFilesAndAppliesEnvironmentOverrides
  - BuildSerilogConfiguration_UsesBasePathAndEnvironmentOverrides
  - SerilogLogPath_ResolvesToProgramDataFolderSyncLogs
  Each test changes Directory.GetCurrentDirectory() to a different temp directory and
  verifies configuration still resolves from the supplied executable/content-root path.
```

Implementation evidence:
- Serilog now reads `WorkerConfiguration.BuildSerilogConfiguration(AppContext.BaseDirectory)`; environment variables remain the last provider.
- Host now uses `WorkerConfiguration.CreateBuilder(args, AppContext.BaseDirectory)` (`HostApplicationBuilderSettings.ContentRootPath`), preserving default env-var and command-line providers.

```text
dotnet publish src\FolderSync.Worker\FolderSync.Worker.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\worker
  exit 0
  C:\FolderSync\publish\worker\FolderSync.Worker.exe (79,352,881 bytes)
  SHA-256 28BAF8DF905FAEA56EFFC822D851110630F93DC86EDD4777AAA95C81D70789E5

Startup from a different working directory:
  exe   = C:\FolderSync\publish\worker\FolderSync.Worker.exe
  cwd   = C:\FolderSync\evidence\different-cwd
  env   : DOTNET_ENVIRONMENT=Production
          FolderSync__ApiBaseUrl=http://localhost:8001 (test-only; no production API)
          FolderSync__DatabasePath=C:\FolderSync\evidence\config-run\worker-config-test.db
          FolderSync__PipeName=foldersync-config-test
          FolderSync__PollIntervalSeconds=5
          FolderSync__ReconcileIntervalMinutes=1
  result: process stayed alive; worker DB created at the overridden path;
          stdout: "FolderSync IPC server listening on foldersync-config-test"
                  "Recovered 0 interrupted job(s)"
          no api.foldersync.cloud access in stdout
  Serilog file created: C:\ProgramData\FolderSync\logs\worker-20261211.log
          contents match the stdout lines
Evidence: worker-cwd-test.log, worker-cwd-stdout.log, worker-cwd-stderr.log,
          publish-worker-config-fix.log, publish-worker-config-fix-hash.txt
```

Service-identity IPC ACL inspection (no service installed, so not an SCM verification):
- `AddWindowsService` registers SCM name `FolderSyncWorker`. A service created with `New-Service` without `-Credential` normally runs as LocalSystem (`S-1-5-18`).
- `BuildPipeSecurity()` grants the current process identity `ReadWrite`, `S-1-5-18` `FullControl` and `S-1-5-32-544` `FullControl`; the automated test asserts no `S-1-1-0`, `S-1-5-11`, `S-1-5-7` or `S-1-5-32-545` ACEs and no Deny rules.
- The intended interactive WPF account on this machine is `laptop-1qc9kivo\keshav` (`S-1-5-21-3087710080-2335033328-664479406-1001`). If the service runs as LocalSystem, that account is not in the DACL and would be denied. This cannot be confirmed or fixed until the service account is chosen during P2-03; no ACL was weakened and no broad groups were added. This remains an open access decision, not a verified pass.

## IPC framing verification (Phase 1, 2026-12-12)

Root cause: both client and server used unbounded `JsonSerializer.SerializeAsync`/`DeserializeAsync` on a byte-mode pipe. `DeserializeAsync` waits for EOF, so the worker never Parsed a complete request and the client waited for a response that never came (`Pipe is broken`, `The input does not contain any JSON tokens`).

Fix: `FolderSync.Core.Ipc.IpcFraming` adds a 4-byte big-endian length prefix, a 1 MiB maximum message size, exact reads, and bounded connect/request timeouts (`IpcTimeouts`: 5 s connect, 10 s request, 2 s error response). `IpcClient.SendAsync` and `WorkerIpcServer.ExecuteAsync` use the same framing. `WorkerIpcServer.ReadAndHandleAsync` returns controlled errors for malformed JSON, empty/null requests, invalid length prefixes and disconnected clients. The existing pipe DACL was not changed.

```text
dotnet build FolderSync.slnx -c Release --no-restore   exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build       exit 0  (Passed 39, Failed 0, Total 39)
  13 new tests: IpcFramingTest (6 cases), WorkerIpcServerProtocolTest (6 cases),
  IpcClientTest (1 sequential-request loopback test)
dotnet publish src\FolderSync.Worker\FolderSync.Worker.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\worker
  exit 0; SHA-256 4E9DFE1AE35966B28C467509BB7B4D750F2011E5FF217A6C8D228412BF8EF4F0
```

Real Windows client-to-worker test (published worker, isolated test config via env overrides only):

```text
worker pipe = foldersync-ipc-test; API = http://localhost:8001 (test only)
ping#1: success=True data={"status":"running"} elapsed_ms=142
ping#2: success=True data={"status":"running"} elapsed_ms=1
ping#3: success=True data={"status":"running"} elapsed_ms=7
invalid_json: success=False error=Invalid JSON request.
empty_request: success=False error=The request was empty.
after_disconnect: success=True
worker_still_alive=True
CLIENT_EXITCODE=0
Evidence: ipc-e2e2.log, ipc-client2.log, ipc-worker2-stdout.log
```

Installed SCM service test: could not be performed in this shell. `Stop-Service FolderSyncWorker` failed with `Cannot open FolderSyncWorker service on computer '.'` (shell is not elevated), so the running service still uses the pre-framing binary at `C:\FolderSync\ServiceTest\FolderSync.Worker.exe`. A client against `foldersync-service-test` timed out as expected for that old binary. Updating the SCM service binary requires an elevated session; IPC is verified against the published worker process but **not yet against the SCM-hosted service**.

## Implementation verification (Phases 2–8, 2026-12-12)

```text
dotnet build FolderSync.slnx -c Release --no-restore   exit 0  (0 Warning(s), 0 Error(s))
dotnet test FolderSync.slnx -c Release --no-build       exit 0  (Passed 51, Failed 0, Skipped 0)
```

Authentication: worker/desktop now use `/api/v1/auth/token` and `/api/v1/devices/register`;
mock-handler tests assert endpoint paths, bootstrap bearer, device token, logout and token clearing.
No live API was available, so no real login was executed. Passwords are no longer sent over IPC;
logout clears both the API token and local DB settings via a new IPC command.

Folder management: duplicate rejection, list, enable/disable and remove were added to SQLite,
the IPC server and the WPF page. Automated test `WorkerIpcServerFolderTest` exercises the full
IPC → SQLite path. Folder config is stored locally only; server `/folders` endpoints are unused.

Synchronisation fixes: failed jobs are retried below the attempt limit, cancellation is checked
per file, uploads are streamed, chunk checks are batched at 500, and files are always uploaded so
the server-side manifest entry survives deduplication. Covered by `LocalDatabaseTest` and
mock API tests; no cloud synchronisation was executed.

Installer:
```text
wix.exe build -acceptEula wix7 -d PublishApp=... -d PublishWorker=... installer\FolderSync.wxs -out C:\FolderSync\publish\FolderSync-Setup.msi
  exit 0; size 81,674,240; SHA-256 7B0597E2813FA994B11C9867AAF853BD1847E3937148E929D25814320339DE75
msiexec /i FolderSync-Setup.msi /qn   exit 1603, MSI Error 1925: insufficient privileges
```
Installation, launch, upgrade and uninstall are therefore NOT VERIFIED.

Published artifacts after the final code changes:
```text
C:\FolderSync\publish\app\FolderSync.App.exe
  SHA-256 233723A1251A370E3F97B2DE641F1A54D4AA47F2FF6C7BF1529CE1A6F6BB9447
C:\FolderSync\publish\worker\FolderSync.Worker.exe
  SHA-256 C08B749CAE7FD10437B5A7DA55B6DF8F6D1F9BB88202F97792A1F89F295E8701
```

Detailed results and limitations: `docs/TEST_REPORT.md`, `docs/KNOWN_LIMITATIONS.md`,
`docs/FINAL_IMPLEMENTATION_REPORT.md`, `docs/WINDOWS_INSTALLATION_GUIDE.md`.

## Test results

### P2-01 — Publish WPF application — PASS

```text
Command: dotnet publish src\FolderSync.App\FolderSync.App.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\app
Exit code: 0
Artifact path: C:\FolderSync\publish\app\FolderSync.App.exe (133,470,167 bytes)
SHA-256: 2743E2EE2EAF57E797BECAAD61015953873019B22F098C6D0E0D96AF8085F08F
Publish inventory: publish-fixed-inventory.txt (D3DCompiler_47_cor3.dll, e_sqlite3.dll,
  PenImc_cor3.dll, PresentationNative_cor3.dll, vcruntime140_cor3.dll, wpfgfx_cor3.dll)
Runtime check: launched successfully, stderr empty, rendered window captured at
  C:\FolderSync\evidence\wpf-window.png (see fix verification above)
Result: PASS
Defect ID: P2-D02 — verified fixed (BooleanToVisibilityConverter registered in App.xaml);
  LoginPage.xaml and DashboardPage.xaml both parse with the resource present.
```

### P2-02 — Publish Worker Service — PASS

```text
Command: dotnet publish src\FolderSync.Worker\FolderSync.Worker.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -o C:\FolderSync\publish\worker
Exit code: 0
Artifact path: C:\FolderSync\publish\worker\FolderSync.Worker.exe (79,352,881 bytes)
SHA-256: 28BAF8DF905FAEA56EFFC822D851110630F93DC86EDD4777AAA95C81D70789E5
Required config present in publish output: appsettings.json, appsettings.Development.json
Runtime check of this exact single-file EXE: PASS — SQLite initialized, DB created,
  IPC server listening, no DllNotFoundException or UnauthorizedAccessException
Result: PASS
Defect ID: P2-D04 verified fixed (IncludeNativeLibrariesForSelfExtract=true);
  P2-D03 verified fixed (creation-time DACL; worker stays running as standard user).
Automated test: WorkerIpcServerTest.BuildPipeSecurity_AllowsOnlyServiceIdentitySystemAndAdministrators (added).
```

### Additional publish evidence (Phase 4)

```text
win-arm64 WPF: dotnet publish ... -r win-arm64 ... exit 0
  C:\FolderSync\publish\app-arm64\FolderSync.App.exe (149,096,327 bytes)
  SHA-256 D4D9B66903510DA5B1BFCF2C56F70C710F4D0BDEDDCDF8B7FE81ACEBC71BC001
win-arm64 Worker: dotnet publish ... -r win-arm64 ... exit 0
  C:\FolderSync\publish\worker-arm64\FolderSync.Worker.exe (86,340,632 bytes)
  SHA-256 95B013058025FBFA66A2BD350D9E004D874428876A404636D15E9616F972D687
Self-contained: yes (single-file EXEs of 77–149 MB plus native DLLs such as e_sqlite3.dll).
These arm64 artifacts and hashes were produced before the approved fixes and were not rebuilt
in this pass; they are historical evidence only.
Fix variant verified: -p:IncludeNativeLibrariesForSelfExtract=true removed the e_sqlite3
  DllNotFoundException (worker-embednative-stdout.log), after which only P2-D03 remained.
No installer was created.
```

### P2-03 — Install / uninstall service — NOT RUN

```text
Install command:
sc qc output:
Start-Service output:
Uninstall command:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-04 — Service auto-start after reboot — NOT RUN

```text
Reboot timestamp:
Get-Service output:
Event Viewer ID 7036 entry:
Screenshot:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-05 — Worker continues after WPF closes — NOT RUN

```text
Job UUID:
WPF closed timestamp:
Worker log excerpt:
API job status:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-06 — Named pipe communication and ACL — NOT RUN

```text
Exact pipe name and full path (\\.\pipe\<name>):
Service account name and SID:
Standard test user name and SID:
Unintended standard user name and SID:
pipelist output:
accesschk -l output (DACL/SACL):
Effective-access check (intended user):
Effective-access check (unintended user):
Actual IPC connection attempts (one line each):
  - account + SID:
  - client process (FolderSync.App or test client):
  - timestamp:
  - result (allowed/denied):
  - exact error text if denied:
  - screenshot / output file:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-07 — DPAPI credential protection — NOT RUN

```text
Redacted preview only (max 8 characters; never paste the token or full ciphertext):
Stored value length:
Format classification (base64 ciphertext / plaintext / other):
Plaintext marker check result (yes/no):
Database file ACL reference (P2-15):
Reboot timestamp:
Worker API call after reboot (success/failure only):
Result: NOT RUN
Defect ID:
Automated test:
```

Do **not** record the access token, password, full ciphertext or a full database dump in
this file or in screenshots. Only redacted previews and verification results are allowed.

### P2-08 — Folder monitoring and periodic reconciliation — NOT RUN

```text
Configured folder:
Watcher event log excerpt:
Reconciliation interval used:
Service-stopped change timestamp:
Reconcile job UUID:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-09 — Large file upload — NOT RUN

```text
File size:
Job UUID:
Chunk count:
Final SHA-256:
Duration:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-10 — Network interruption during upload — NOT RUN

```text
Disconnect timestamp:
Reconnect timestamp:
Retry log excerpts:
Local uploads rows:
Duplicate upload check:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-11 — Reboot recovery — NOT RUN

```text
Reboot timestamp:
Job UUID before reboot:
Recovery log excerpt:
Final job status:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-12 — Tally backup and restore verification — NOT RUN

```text
--- File-integrity verification ---
Snapshot UUID:
Original file SHA-256:
Restored file SHA-256:
X-Restored-Sha256 header:
Chunk count / file count:
Original folder hash comparison:
Restore record verification_result / original_preserved:

--- Tally application-level recovery verification ---
Tally product and version:
Company / financial year:
Baseline trial balance totals:
Baseline sample ledger balance:
Baseline voucher count:
Baseline screenshots:
Restored directory:
Restored company opened in Tally (yes/no):
Restored trial balance totals:
Restored sample ledger balance:
Restored voucher count:
Tally verification utility output:
Comparison result (all values match / mismatch details):
Application-level screenshots:

Result: NOT RUN
Defect ID:
Automated test:
```

A matching SHA-256 alone is not application-level recovery verification. Both sections
must be completed.

### P2-13 — Self-contained installer — NOT RUN

```text
Selected technology and rationale:
Pre-install sc qc FolderSyncWorker result (must be not found):
Prior-service removal steps if applicable:
Installer path:
Installer SHA-256:
Signature status (Valid / invalid / unsigned):
Signing certificate subject:
Certificate thumbprint:
Signing timestamp:
Timestamp authority:
Silent install command:
Service registered by installer (name / account / start type):
Result: NOT RUN
Defect ID:
Automated test:
```

P2-13 validates installer-owned registration. P2-03 validated only manual `New-Service`
registration for isolated worker testing; it is not the production installation path.

### P2-14 — Install / upgrade / uninstall — NOT RUN

```text
Pre-test sc qc FolderSyncWorker result (must be not found):
Prior-service removal steps if applicable:
v1 installer:
v2 installer:
Config preserved after upgrade:
Service state after upgrade:
Uninstall service state:
Customer data retained:
Result: NOT RUN
Defect ID:
Automated test:
```

The upgrade/uninstall test must begin from a clean service-registration state, not from
the manual service created in P2-03.

### P2-15 — Service-account filesystem permissions — NOT RUN

```text
Service identity:
icacls output (ProgramData\FolderSync):
icacls output (worker.db):
icacls output (appsettings.json):
icacls output (backup folder):
Negative test job UUID:
Negative test error code / log:
Positive retest result:
Result: NOT RUN
Defect ID:
Automated test:
```

## Defect log

| ID | Test | Description | Evidence | Automated test | Fixed commit |
|---|---|---|---|---|---|
| P2-D01 | `dotnet test` | `WaitUntilStableAsync_ReturnsChangedForActivelyModifiedFile` returned `Stable` instead of `Changed`; 6/6 isolated reruns failed. Root cause: test assumed a 15 ms `Task.Run` append lands inside a 20 ms sampling window; xUnit thread-pool delay put the append at 24–29 ms. Production interval is 1500 ms. Fix applied to test code only: dedicated writer thread plus new regression test `WaitUntilStableAsync_ReturnsChangedWhenModifiedDuringSampleWindow`. | `test.log`, `test-flakiness.log`, `stability-diagnostic.log`, `testresults\core-final.trx` | Added: `WaitUntilStableAsync_ReturnsChangedWhenModifiedDuringSampleWindow`; 21/21 passed 6/6 runs | No application code change |
| P2-D02 | WPF execution / P2-01 | `XamlParseException`: missing `BooleanToVisibilityConverter` resource at `LoginPage.xaml:19` and `DashboardPage.xaml:9`. Fixed by registering `<BooleanToVisibilityConverter x:Key="BooleanToVisibilityConverter" />` in `App.xaml`. | `wpf-stderr.log`, `wpf-fixed5-stderr.log`, `wpf-pages-verify3.log`, `wpf-window.png` | Verified: both page XAML files parse with the resource; window renders | Verified fixed (working tree, uncommitted) |
| P2-D03 | Worker console execution | `UnauthorizedAccessException` from `PipeSecurity.Persist`; pipe handle lacked `WRITE_DAC`. Fixed by applying the DACL at creation time via `CreateNamedPipe` + `SECURITY_ATTRIBUTES` built from the same `BuildPipeSecurity()` rules (service identity ReadWrite, SYSTEM and Administrators FullControl; no Everyone/Anonymous/Authenticated Users/Users). | `worker-console.log`, `worker-fixed.log`, `worker-pipe-acl.log`, `testresults\core-fixed-final.trx` | Added `WorkerIpcServerTest.BuildPipeSecurity_AllowsOnlyServiceIdentitySystemAndAdministrators`; published worker stays alive and IPC listens under a standard user | Verified fixed (working tree, uncommitted) |
| P2-D04 | Published worker runtime | Single-file worker threw `DllNotFoundException` for `e_sqlite3`. Fixed by `<IncludeNativeLibrariesForSelfExtract>true</IncludeNativeLibrariesForSelfExtract>` in `FolderSync.Worker.csproj`. | `worker-published-stdout.log`, `worker-fixed-stdout.log`, `publish-fixed-inventory.txt` | Verified: published EXE runs, creates SQLite DB, no DllNotFound | Verified fixed (working tree, uncommitted) |

## Evidence index

| File | Test | Captured by | Date |
|---|---|---|---|
| `C:\FolderSync\evidence\environment.txt`, `dotnet-info.txt` | Phase 2/3 environment | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\restore.log`, `build-release.log`, `test.log`, `testresults\core.trx` | Build + initial test run | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\test-flakiness.log`, `stability-diagnostic.log`, `test-repeat.log`, `testresults\core-final.trx` | P2-D01 | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\wpf-launch.log`, `wpf-launch2.log`, `wpf-stderr.log`, `wpf-launch.png`, `wpf-published-stderr.log` | P2-D02 | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\worker-console.log`, `worker-stdout.log`, `worker-fix-variants.log`, `pipe-acl-sections.log`, `pipe-constructors.log` | P2-D03 | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\publish-*.log`, `publish-inventory.txt`, `publish-arm64-inventory.txt`, `publish-hashes.txt`, `worker-published.log` | P2-01/P2-02/P2-D04 | OpenCode agent | 2026-12-10 |
| `C:\FolderSync\evidence\build-fixed.log`, `build-final2.log`, `test-fixed-final.log`, `testresults\core-fixed-final.trx` | Build/test after fixes | OpenCode agent | 2026-12-11 |
| `C:\FolderSync\evidence\publish-app-fixed.log`, `publish-worker-fixed.log`, `publish-fixed-inventory.txt`, `publish-fixed-hashes.txt` | P2-01/P2-02 after fixes | OpenCode agent | 2026-12-11 |
| `C:\FolderSync\evidence\wpf-pages-verify3.log`, `wpf-window.png`, `wpf-window-capture2.log`, `wpf-fixed5-stderr.log` | P2-D02 verification | OpenCode agent | 2026-12-11 |
| `C:\FolderSync\evidence\worker-fixed.log`, `worker-fixed-stdout.log`, `worker-pipe-acl.log` | P2-D03/P2-D04 verification | OpenCode agent | 2026-12-11 |
| `C:\FolderSync\evidence\build-config-fix.log`, `test-config-fix.log`, `testresults\core-config-fix.trx` | Configuration loading tests | OpenCode agent | 2026-12-11 |
| `C:\FolderSync\evidence\publish-worker-config-fix.log`, `publish-worker-config-fix-hash.txt`, `worker-cwd-test.log`, `worker-cwd-stdout.log`, `C:\ProgramData\FolderSync\logs\worker-20261211.log` | Configuration/runtime verification | OpenCode agent | 2026-12-11 |

## Sign-off

P2-01 and P2-02 were executed as recorded above. P2-03 through P2-15 remain `NOT RUN`: no elevated shell, no standard test user, no reachable API and no installer were available. Do not treat any runtime result as production readiness.

| Role | Name | Date | Result |
|---|---|---|---|
| Tester | OpenCode agent / keshav | 2026-12-10/11 | P2-01 PASS, P2-02 PASS, P2-03–P2-15 NOT RUN |
| Reviewer | | | NOT RUN |
| Release manager | | | NOT RUN |

**Overall Windows runtime status:** NOT VALIDATED. macOS compile success and CI builds do not satisfy any P2 runtime item.
