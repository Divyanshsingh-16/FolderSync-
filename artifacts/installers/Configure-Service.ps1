param(
    [Parameter(Mandatory=$true)]
    [string]$InstallDir
)

$ErrorActionPreference = 'Stop'

$sid = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
$stateDir = Join-Path $env:ProgramData 'FolderSync'
$logsDir = Join-Path $stateDir 'logs'
$dbPath = Join-Path $stateDir 'foldersync.db'
$configPath = Join-Path $InstallDir 'worker\appsettings.json'
$workerExe = Join-Path $InstallDir 'worker\FolderSync.Worker.exe'

New-Item -ItemType Directory -Force -Path $logsDir | Out-Null

$aclArgs = @(
    $stateDir,
    '/grant',
    "*${sid}:(OI)(CI)M",
    '*S-1-5-18:(OI)(CI)F',
    '*S-1-5-32-544:(OI)(CI)F'
)

& icacls.exe @aclArgs | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Could not configure FolderSync folder permissions.' }

$config = Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json
$config.FolderSync.DatabasePath = $dbPath
$config.FolderSync.AllowedClientSids = @($sid)

$config | ConvertTo-Json -Depth 20 |
    Set-Content -LiteralPath $configPath -Encoding UTF8

$binPath = '"' + $workerExe + '"'

& sc.exe create FolderSyncWorker "binPath= $binPath" "start= auto" "obj= LocalSystem"
if ($LASTEXITCODE -ne 0) { throw 'Could not register FolderSync Windows service.' }

& sc.exe description FolderSyncWorker "FolderSync background synchronization service" | Out-Null

& sc.exe start FolderSyncWorker
if ($LASTEXITCODE -ne 0) { throw 'FolderSync service could not start. Check Windows service logs.' }

Write-Host "FolderSync worker service installed and started."
Write-Host "User SID configured: $sid"
Write-Host "Database: $dbPath"
