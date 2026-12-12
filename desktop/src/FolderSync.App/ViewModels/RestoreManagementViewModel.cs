using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class RestoreManagementViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;
    private readonly IpcClient _ipc;

    [ObservableProperty] private string snapshotUuid = string.Empty;
    [ObservableProperty] private string mode = "alternate";
    [ObservableProperty] private string targetPath = string.Empty;
    [ObservableProperty] private bool tallyClosedAttested;
    [ObservableProperty] private bool warnAcknowledged;
    [ObservableProperty] private SnapshotDto? selectedSnapshot;
    [ObservableProperty] private string progressMessage = string.Empty;

    public ObservableCollection<RestoreDto> Restores { get; } = [];
    public ObservableCollection<SnapshotDto> Snapshots { get; } = [];
    public ObservableCollection<SnapshotFileDto> Files { get; } = [];
    public List<long> SelectedFileIds { get; } = [];

    public RestoreManagementViewModel(FolderSyncApiClient api, AppState state, IpcClient ipc)
    {
        _api = api;
        _state = state;
        _ipc = ipc;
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
            SelectedSnapshot = Snapshots.FirstOrDefault();
            ProgressMessage = Restores.Any(restore =>
                restore.Status is "pending" or "preparing")
                ? "A restore is being prepared by the background service."
                : string.Empty;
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
    private async Task LoadFilesAsync()
    {
        if (SelectedSnapshot is null)
        {
            ErrorMessage = "Select a snapshot first.";
            return;
        }

        Begin();
        try
        {
            _api.SetToken(_state.Token!);
            Files.Clear();
            SelectedFileIds.Clear();
            foreach (var file in await _api.GetSnapshotFilesAsync(SelectedSnapshot.Uuid, CancellationToken.None))
            {
                Files.Add(file);
            }
            if (Files.Count == 0)
            {
                EmptyMessage = "This snapshot has no files.";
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

    public void UpdateSelection(IEnumerable<long> ids)
    {
        SelectedFileIds.Clear();
        SelectedFileIds.AddRange(ids);
        ProgressMessage = SelectedFileIds.Count == 0
            ? "No files selected — a complete snapshot restore will be queued."
            : $"{SelectedFileIds.Count} file(s) selected for restore.";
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
            if (SelectedSnapshot is null || string.IsNullOrWhiteSpace(TargetPath))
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
                SelectedSnapshot.Uuid,
                Mode,
                validated,
                TallyClosedAttested,
                CancellationToken.None,
                SelectedFileIds.Count > 0 ? SelectedFileIds : null);
            Restores.Insert(0, restore);
            EmptyMessage = null;
            ProgressMessage = "Restore queued. The background service will process it shortly.";

            await _ipc.SendAsync(new IpcRequest(IpcCommands.RefreshRestores, null), CancellationToken.None);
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
