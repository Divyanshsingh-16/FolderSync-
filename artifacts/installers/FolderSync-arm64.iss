#define SourceRoot "..\windows\win-arm64"

[Setup]
AppId={{A76B21D4-8B53-4D85-9B12-7D4E62F0A901}
AppName=FolderSync
AppVersion=1.0.0
AppPublisher=FolderSync
DefaultDirName={autopf}\FolderSync
DefaultGroupName=FolderSync
OutputDir=.
OutputBaseFilename=FolderSync-Setup-win-arm64
Compression=lzma2
SolidCompression=yes
WizardStyle=modern
PrivilegesRequired=admin
ArchitecturesAllowed=arm64
ArchitecturesInstallIn64BitMode=arm64
UninstallDisplayIcon={app}\FolderSync.App.exe

[Tasks]
Name: "desktopicon"; Description: "Create a desktop shortcut"; GroupDescription: "Additional shortcuts:"

[Files]
Source: "{#SourceRoot}\FolderSync.App.exe"; DestDir: "{app}"; Flags: ignoreversion
Source: "{#SourceRoot}\worker\FolderSync.Worker.exe"; DestDir: "{app}\worker"; Flags: ignoreversion
Source: "{#SourceRoot}\worker\appsettings.json"; DestDir: "{app}\worker"; Flags: ignoreversion
Source: "Configure-Service.ps1"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{group}\FolderSync"; Filename: "{app}\FolderSync.App.exe"
Name: "{autodesktop}\FolderSync"; Filename: "{app}\FolderSync.App.exe"; Tasks: desktopicon

[Run]
Filename: "{app}\FolderSync.App.exe"; Description: "Launch FolderSync"; Flags: postinstall nowait skipifsilent

[Code]
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  ResultCode: Integer;
begin
  Exec(ExpandConstant('{sys}\sc.exe'), 'stop FolderSyncWorker', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  Sleep(1000);
  Exec(ExpandConstant('{sys}\sc.exe'), 'delete FolderSyncWorker', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  Sleep(1000);
  Result := '';
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  ResultCode: Integer;
  Params: String;
begin
  if CurStep = ssPostInstall then
  begin
    Params := '-NoProfile -ExecutionPolicy Bypass -File ' +
      AddQuotes(ExpandConstant('{app}\Configure-Service.ps1')) +
      ' -InstallDir ' + AddQuotes(ExpandConstant('{app}'));

    if not Exec(
      ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'),
      Params, '', SW_HIDE, ewWaitUntilTerminated, ResultCode) then
    begin
      MsgBox('Could not run FolderSync service configuration.', mbCriticalError, MB_OK);
      Abort;
    end;

    if ResultCode <> 0 then
    begin
      MsgBox('FolderSync service configuration failed. Check the installation and try again.', mbCriticalError, MB_OK);
      Abort;
    end;
  end;
end;

[UninstallRun]
Filename: "{sys}\sc.exe"; Parameters: "stop FolderSyncWorker"; Flags: runhidden waituntilterminated
Filename: "{sys}\sc.exe"; Parameters: "delete FolderSyncWorker"; Flags: runhidden waituntilterminated

