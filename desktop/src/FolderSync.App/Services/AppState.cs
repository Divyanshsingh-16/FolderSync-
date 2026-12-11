using FolderSync.Core.Models;
using FolderSync.Core.Persistence;
using FolderSync.Core.Security;

namespace FolderSync.App.Services;

/// <summary>
/// Session state shared by the view models. Tokens are only held encrypted in
/// the local database; the in-memory copy never leaves the process.
/// </summary>
public sealed class AppState
{
    private readonly LocalDatabase _database;

    public AppState(LocalDatabase database)
    {
        _database = database;
        Token = ReadToken();
        DeviceUuid = _database.GetSetting("device_uuid");
        UserName = _database.GetSetting("user_name");
    }

    public string? Token { get; private set; }

    public string? DeviceUuid { get; set; }

    public string? UserName { get; private set; }

    public TallyCompanyDto? SelectedCompany { get; set; }

    public bool IsAuthenticated => !string.IsNullOrWhiteSpace(Token);

    public void SetCredentials(string token, string? userName, string? deviceUuid)
    {
        Token = token;
        UserName = userName;
        DeviceUuid = deviceUuid;
        _database.SetSetting("access_token", CredentialStore.Protect(token));
        if (userName is not null)
        {
            _database.SetSetting("user_name", userName);
        }
        if (deviceUuid is not null)
        {
            _database.SetSetting("device_uuid", deviceUuid);
        }
    }

    public void SignOut()
    {
        Token = null;
        UserName = null;
        DeviceUuid = null;
        SelectedCompany = null;
        foreach (var key in new[] { "access_token", "device_uuid", "user_name" })
        {
            _database.SetSetting(key, string.Empty);
        }
    }

    private string? ReadToken()
    {
        var stored = _database.GetSetting("access_token");
        if (string.IsNullOrWhiteSpace(stored))
        {
            return null;
        }
        try
        {
            return CredentialStore.Unprotect(stored);
        }
        catch
        {
            return null;
        }
    }
}
