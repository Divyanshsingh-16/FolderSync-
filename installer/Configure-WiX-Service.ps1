# Configure-WiX-Service.ps1
#
# WiX deferred custom action helper for the FolderSync Windows installer.
#
# Runs as LocalSystem (deferred custom action, Impersonate="no") after files
# are installed. Its job is to make the FolderSyncWorker named pipe reachable
# by the installing user's UI process.
#
# Parameters:
#   -InstallDir  Installation root, e.g. "C:\Program Files\FolderSync\"
#   -UserSid     SID of the user performing the install (captured by WiX via [UserSid])
#
# Behavior:
#   1. Appends $UserSid to AllowedClientSids in worker\appsettings.json so that
#      ReplicationService.BuildPipeSecurity grants the user named-pipe access
#      when the service (re)starts. This preserves the existing allow-list
#      security model (no broad/Everyone SIDs are ever added).
#   2. Restarts (or starts) the FolderSyncWorker service so the named pipe DACL
#      is rebuilt from the updated configuration and the installing user can
#      connect from the desktop UI.
#
# All steps are best-effort: a failure here writes a warning and does NOT fail
# the installer, because the local files and service registration are already
# complete at this point.

param(
    [Parameter(Mandatory = $true)]
    [string] $InstallDir,

    [Parameter(Mandatory = $true)]
    [string] $UserSid
)

$ErrorActionPreference = 'Continue'

$ServiceName   = 'FolderSyncWorker'
$PipeName      = 'foldersync-worker'
$AppSettings   = Join-Path $InstallDir 'worker\appsettings.json'

Write-Host "Configure-WiX-Service.ps1: InstallDir='$InstallDir' UserSid='$UserSid'"

# ---------------------------------------------------------------------------
# 1. Persist the installing user's SID in AllowedClientSids.
# ---------------------------------------------------------------------------
if (Test-Path $AppSettings) {
    try {
        $raw      = Get-Content $AppSettings -Raw -ErrorAction Stop
        $json     = $raw | ConvertFrom-Json -ErrorAction Stop
        $section  = $json.FolderSync
        $knownSids = @($section.AllowedClientSids)

        if (-not ($knownSids -contains $UserSid)) {
            $knownSids += $UserSid
            $section.AllowedClientSids = $knownSids
            $json | ConvertTo-Json -Depth 10 | Set-Content $AppSettings -Encoding UTF8 -ErrorAction Stop
            Write-Host "Configure-WiX-Service.ps1: added UserSid '$UserSid' to AllowedClientSids."
        } else {
            Write-Host "Configure-WiX-Service.ps1: UserSid '$UserSid' already present in AllowedClientSids."
        }
    } catch {
        Write-Warning "Configure-WiX-Service.ps1: could not update $AppSettings : $_"
    }
} else {
    Write-Warning "Configure-WiX-Service.ps1: $AppSettings not found; skipping AllowedClientSids update."
}

# ---------------------------------------------------------------------------
# 2. (Re)start the service so the named-pipe DACL is rebuilt from the updated
#    AllowedClientSids. The service runs as LocalSystem and creates the pipe
#    via BuildPipeSecurity, which already admits LocalSystem, Builtin
#    Administrators and every entry in AllowedClientSids. Broad SIDs are
#    explicitly rejected, so no insecure access is introduced.
# ---------------------------------------------------------------------------
try {
    $svc = Get-Service -Name $ServiceName -ErrorAction Stop
    if ($svc.Status -eq 'Running') {
        Restart-Service -Name $ServiceName -Force -ErrorAction Stop
        Write-Host "Configure-WiX-Service.ps1: restarted '$ServiceName'."
    } else {
        Start-Service -Name $ServiceName -ErrorAction Stop
        Write-Host "Configure-WiX-Service.ps1: started '$ServiceName'."
    }
} catch {
    Write-Warning "Configure-WiX-Service.ps1: could not start/restart '$ServiceName' : $($_.Exception.Message)"
    Write-Host "Configure-WiX-Service.ps1: the service will apply the updated pipe ACL on its next automatic start."
}

Write-Host "Configure-WiX-Service.ps1: done."
