using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class RestoreManagementViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private string snapshotUuid = string.Empty;
    [ObservableProperty] private string mode = "alternate";
    [ObservableProperty] private string targetPath = string.Empty;
    [ObservableProperty] private bool tallyClosedAttested;
    [ObservableProperty] private bool warnAcknowledged;

    public ObservableCollection<RestoreDto> Restores { get; } = [];

    public ObservableCollection<SnapshotDto> Snapshots { get; } = [];

    public RestoreManagementViewModel(FolderSyncApiClient api, AppState state)
    {
        _api = api;
        _state = state;
    }

    [RelayCommand]
    private async Task LoadAsync()
    {
        if (!_state.IsAuthenticated)
        {
            ErrorMessage = "Sign in first.";
            return;
        }

        Begin();
        try
        {
            _api.SetToken(_state.Token!);
            Restores.Clear();
            Snapshots.Clear();
            foreach (var restore in await _api.GetRestoresAsync(CancellationToken.None))
            {
                Restores.Add(restore);
            }
            foreach (var snapshot in await _api.GetSnapshotsAsync(CancellationToken.None))
            {
                Snapshots.Add(snapshot);
            }
            if (Restores.Count == 0)
            {
                EmptyMessage = "No restores have been requested.";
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

    [RelayCommand]
    private async Task CreateRestoreAsync()
    {
        if (!_state.IsAuthenticated)
        {
            ErrorMessage = "Sign in first.";
            return;
        }

        Begin();
        try
        {
            _api.SetToken(_state.Token!);
            if (string.IsNullOrWhiteSpace(SnapshotUuid) || string.IsNullOrWhiteSpace(TargetPath))
            {
                ErrorMessage = "A snapshot and target folder are required.";
                return;
            }
            if (!WarnAcknowledged)
            {
                ErrorMessage = "Acknowledge the warning before replacing data.";
                return;
            }

            var validated = PathValidator.NormalizeAndValidate(TargetPath);
            var restore = await _api.CreateRestoreAsync(
                SnapshotUuid, Mode, validated, TallyClosedAttested, CancellationToken.None);
            Restores.Insert(0, restore);
            EmptyMessage = null;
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
