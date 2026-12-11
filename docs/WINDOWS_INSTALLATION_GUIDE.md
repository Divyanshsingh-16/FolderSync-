# FolderSync Windows installation guide

## Prerequisites

- Windows 10/11 x64, administrator account.
- .NET 10 is **not** required on the target: both published applications are self-contained.
- Laravel API reachable from the machine; configure the worker with its base URL (do not use a production account for validation).
- A Windows account for the service. Default MSI account is `LocalSystem`; if the WPF client runs as a different standard user, set `FolderSync:AllowedClientSids` in the worker `appsettings.json` to that user's SID. Broad groups (Everyone, Authenticated Users, Anonymous, Users, Network, Interactive, Guests) are rejected.

## Install

```powershell
msiexec.exe /i C:\FolderSync\publish\FolderSync-Setup.msi /qn /L*v C:\FolderSync\evidence\msi-install.log
```

The MSI installs:
- `C:\Program Files\FolderSync\FolderSync.App.exe`
- `C:\Program Files\FolderSync\FolderSync.Worker.exe` and `appsettings.json`
- service `FolderSyncWorker` / display name `FolderSync Background Service`, startup `Automatic`
- `C:\ProgramData\FolderSync\logs` and Start Menu shortcuts

Configuration is in `C:\Program Files\FolderSync\appsettings.json`; existing config is preserved on upgrade (`NeverOverwrite`). Environment variables override file values: `FolderSync__ApiBaseUrl`, `FolderSync__DatabasePath`, `FolderSync__PipeName`, `FolderSync__AllowedClientSids__0`, etc.

## Launch

Start Menu → FolderSync. Sign in with a development account; the desktop app obtains a device token and hands it to the background service over the secured pipe. The service continues when the UI is closed.

## Verify

```powershell
Get-Service FolderSyncWorker | Format-List Name,DisplayName,Status,StartType
Get-Content C:\ProgramData\FolderSync\logs\worker-*.log -Tail 50
```

## Uninstall

```powershell
msiexec.exe /x C:\FolderSync\publish\FolderSync-Setup.msi /qn
```

The MSI stops and removes the service and removes installed binaries and shortcuts. Files under `C:\ProgramData\FolderSync` (SQLite database, logs, restored data) are **preserved**; remove them manually only if explicitly intended.

## Status

The MSI builds successfully but installation was **not executed successfully here**: `msiexec` exited 1603 with Error 1925 because the shell was not elevated. Install/upgrade/uninstall behaviour must be verified by an administrator on a disposable machine before deployment.
