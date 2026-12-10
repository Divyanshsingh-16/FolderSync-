using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class DeviceInfoViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private DeviceDto? selectedDevice;

    public ObservableCollection<DeviceDto> Devices { get; } = [];

    public DeviceInfoViewModel(FolderSyncApiClient api, AppState state)
    {
        _api = api;
        _state = state;
    }

    [RelayCommand]
    private async Task LoadAsync()
    {
        Begin();
        try
        {
            _api.SetToken(_state.Token!);
            Devices.Clear();
            foreach (var device in await _api.GetDevicesAsync(CancellationToken.None))
            {
                Devices.Add(device);
            }
            SelectedDevice = Devices.FirstOrDefault();
            if (Devices.Count == 0)
            {
                EmptyMessage = "No computers are registered for this account.";
            }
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
