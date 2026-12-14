using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Ipc;
using FolderSync.Core.Persistence;

namespace FolderSync.App.ViewModels;

public sealed partial class SettingsViewModel : ViewModelBase
{
    private readonly INavigationService _navigation;
    private readonly AppState _state;
    private readonly IpcClient _ipc;
    private readonly LocalDatabase _database;

    [ObservableProperty] private string theme = ThemeService.Current;

    [ObservableProperty] private string apiBaseUrl = Environment.GetEnvironmentVariable("FS_API_BASE_URL")
        ?? "https://foldersync.ethiodeploy.app";
    [ObservableProperty] private string pipeName = "foldersync-worker";
    [ObservableProperty] private string serviceStatus = "Unknown";

    public SettingsViewModel(INavigationService navigation, AppState state, IpcClient ipc, LocalDatabase database)
    {
        _navigation = navigation;
        _state = state;
        _ipc = ipc;
        _database = database;
    }

    [RelayCommand]
    private void ToggleTheme()
    {
        Theme = Theme == "dark" ? "light" : "dark";
        ThemeService.Apply(Theme, _database);
    }

    [RelayCommand]
    private async Task CheckServiceAsync()
    {
        Begin();
        try
        {
            var response = await _ipc.SendAsync(new IpcRequest(IpcCommands.Ping, null), CancellationToken.None);
            ServiceStatus = response.Success ? "Running" : response.Error ?? "Not running";
        }
        catch (Exception exception)
        {
            Fail(exception);
            ServiceStatus = "Not running";
        }
        finally
        {
            IsBusy = false;
        }
    }

    [RelayCommand]
    private async Task SignOutAsync()
    {
        Begin();
        try
        {
            var response = await _ipc.SendAsync(new IpcRequest(IpcCommands.Logout, null), CancellationToken.None);
            if (!response.Success)
            {
                ErrorMessage = response.Error ?? "The background service could not sign out.";
            }
        }
        catch (Exception exception)
        {
            Fail(exception);
        }
        finally
        {
            _state.SignOut();
            IsBusy = false;
            _navigation.NavigateTo<Views.LoginPage>();
        }
    }
}
