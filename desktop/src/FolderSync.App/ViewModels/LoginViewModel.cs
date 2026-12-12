using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.App.Views;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Security;
using System.Text.Json;

namespace FolderSync.App.ViewModels;

public sealed partial class LoginViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;
    private readonly INavigationService _navigation;
    private readonly IpcClient _ipc;

    [ObservableProperty]
    private string email = string.Empty;

    [ObservableProperty]
    private string password = string.Empty;

    public LoginViewModel(FolderSyncApiClient api, AppState state, INavigationService navigation, IpcClient ipc)
    {
        _api = api;
        _state = state;
        _navigation = navigation;
        _ipc = ipc;
    }

    [RelayCommand]
    private async Task LoginAsync()
    {
        Begin();

        try
        {
            var deviceName = $"FolderSync-{Environment.MachineName}";

            // Desktop clients use the token endpoint, then exchange the
            // short-lived bootstrap token for a device token.
            var bootstrap = await _api.LoginAsync(Email, Password, deviceName, CancellationToken.None);
            if (string.IsNullOrWhiteSpace(bootstrap.Token))
            {
                throw new InvalidOperationException("The API did not return a bootstrap token.");
            }

            _api.SetToken(bootstrap.Token);
            var registration = await _api.RegisterDeviceAsync(
                deviceName,
                MachineIdentity.FingerprintHash(),
                Environment.OSVersion.VersionString,
                "10.0",
                null,
                CancellationToken.None);

            if (string.IsNullOrWhiteSpace(registration.Token) || registration.Device is null)
            {
                throw new InvalidOperationException("The API did not return a device token.");
            }

            var deviceUuid = registration.Device.Uuid;
            if (string.IsNullOrWhiteSpace(deviceUuid))
            {
                throw new InvalidOperationException("The API did not return a device UUID.");
            }

            _api.SetToken(registration.Token);
            var userName = bootstrap.User?.Name ?? Email;

            // Hand the device token to the service through the secured pipe.
            // No password is transmitted over IPC.
            var response = await _ipc.SendAsync(
                new IpcRequest(IpcCommands.Login, JsonSerializer.SerializeToElement(new
                {
                    token = registration.Token,
                    device_uuid = deviceUuid,
                    user_name = userName,
                }, new JsonSerializerOptions(JsonSerializerDefaults.Web))),
                CancellationToken.None);

            if (!response.Success)
            {
                throw new InvalidOperationException(response.Error ?? "The background service rejected the login.");
            }

            // Persist credentials only after the worker has accepted the handoff,
            // otherwise the UI can appear authenticated while the worker has no token.
            _state.SetCredentials(registration.Token, userName, deviceUuid);
            _navigation.NavigateTo<DashboardPage>();
        }
        catch (Exception exception)
        {
            Fail(exception);
        }
        finally
        {
            IsBusy = false;
        }
    }
}
