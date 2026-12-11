# FolderSync Windows Service — installation and removal

The worker runs as a Windows Service and is independent of the WPF application.
It keeps processing backup jobs when the UI is closed and resumes interrupted
work after a reboot.

## Prerequisites

- Windows 10/11 or Windows Server 2019+
- .NET 10 runtime (or publish self-contained)
- Network access to the configured Laravel API (`FolderSync:ApiBaseUrl`)

## Publish

```powershell
dotnet publish src/FolderSync.Worker/FolderSync.Worker.csproj `
  -c Release -r win-x64 --self-contained true `
  -p:PublishSingleFile=true -o publish\worker
```

For ARM64 Windows, use `-r win-arm64`.

## Install

Run PowerShell **as Administrator** from the publish folder:

```powershell
$service = "FolderSyncWorker"
$path = (Resolve-Path .\FolderSync.Worker.exe).Path

# SCM name: FolderSyncWorker; display name: FolderSync Background Service.
New-Service -Name $service `
  -DisplayName "FolderSync Background Service" `
  -Description "Processes FolderSync backup jobs and synchronisation." `
  -BinaryPathName $path `
  -StartupType Automatic

Start-Service -Name $service
Get-Service -Name $service
```

Alternatively with `sc.exe`:

```cmd
sc create FolderSyncWorker binPath= "C:\Program Files\FolderSync\FolderSync.Worker.exe" start= auto
sc description FolderSyncWorker "Processes FolderSync backup jobs and synchronisation."
sc start FolderSyncWorker
```

## Configuration

Edit `appsettings.json` next to the executable, or set environment variables:

| Setting | Purpose |
|---|---|
| `FolderSync:ApiBaseUrl` | Laravel API base URL (HTTPS only in production) |
| `FolderSync:DatabasePath` | Absolute path to the local SQLite database |
| `FolderSync:PipeName` | Named pipe used by the WPF application |
| `FolderSync:PollIntervalSeconds` | Job polling interval (default 30) |
| `FolderSync:ReconcileIntervalMinutes` | Periodic folder reconciliation (default 15) |
| `FolderSync:RetryBackoffSeconds` | Retry delays for transient API/network failures |

Use an account with access to the configured Tally/folder paths. The service
stores the API token encrypted with DPAPI (`LocalMachine` scope), and the named
pipe ACL allows only the current user, SYSTEM and Administrators.

## Verification

The Windows Event Log and `logs/worker-*.log` record structured Serilog output.
Confirm the IPC endpoint from an elevated shell:

```powershell
# From the WPF app: Login, then AddFolder; the worker validates the path itself.
# Check that jobs continue after closing the WPF app:
Get-Service FolderSyncWorker
```

## Stop / uninstall

```powershell
Stop-Service -Name FolderSyncWorker
Remove-Service -Name FolderSyncWorker
```

Or:

```cmd
sc stop FolderSyncWorker
sc delete FolderSyncWorker
```

Uninstall leaves the local SQLite database and logs intact. Delete them
explicitly if you also want to remove local job history:

```powershell
Remove-Item "$env:PROGRAMDATA\FolderSync" -Recurse -Force
```
