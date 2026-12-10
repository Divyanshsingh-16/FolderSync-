using System.Windows;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.App.Views;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;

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
            var result = await _api.LoginAsync(Email, Password, CancellationToken.None);
            _api.SetToken(result.Token);

            var devices = await _api.GetDevicesAsync(CancellationToken.None);
            var deviceUuid = devices.FirstOrDefault()?.Uuid;

            _state.SetCredentials(result.Token, result.User?.Name ?? Email, deviceUuid);

            // Hand the credentials to the independent Windows service. A
            // failure here must not stop the user from using the UI.
            try
            {
                await _ipc.SendAsync(new IpcRequest(IpcCommands.Login,
                    System.Text.Json.JsonSerializer.SerializeToElement(new
                    {
                        email = Email,
                        password = Password,
                        device_uuid = deviceUuid,
                    })), CancellationToken.None);
            }
            catch (Exception exception)
            {
                ErrorMessage = $"Signed in, but the background service is unavailable: {exception.Message}";
            }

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
