using System.Collections.ObjectModel;
using System.Text.Json;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class SyncConflictsViewModel : ViewModelBase
{
    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);
    private readonly FolderSyncApiClient _api;
    private readonly IpcClient _ipc;
    private readonly AppState _state;

    [ObservableProperty] private FolderConfigDto? selectedFolder;

    public ObservableCollection<FolderConfigDto> Folders { get; } = [];
    public ObservableCollection<FolderSyncConflictDto> Conflicts { get; } = [];

    public SyncConflictsViewModel(FolderSyncApiClient api, IpcClient ipc, AppState state)
    {
        _api = api;
        _ipc = ipc;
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
            Folders.Clear();
            foreach (var folder in await _api.GetFoldersAsync(CancellationToken.None))
            {
                if (string.Equals(folder.Mode, "sync", StringComparison.OrdinalIgnoreCase))
                {
                    Folders.Add(folder);
                }
            }

            SelectedFolder = Folders.FirstOrDefault();
            if (SelectedFolder is not null)
            {
                await LoadConflictsAsync(SelectedFolder.Uuid);
            }
            else
            {
                EmptyMessage = "No sync folders are configured.";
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
    private async Task ResolveAsync(FolderSyncConflictDto? conflict)
    {
        if (conflict is null || SelectedFolder is null)
        {
            return;
        }

        await ResolveConflictAsync(conflict, "keep_local");
    }

    [RelayCommand]
    private async Task ResolveRemoteAsync(FolderSyncConflictDto? conflict)
    {
        if (conflict is null || SelectedFolder is null)
        {
            return;
        }

        await ResolveConflictAsync(conflict, "keep_remote");
    }

    [RelayCommand]
    private async Task ResolveLaterAsync(FolderSyncConflictDto? conflict)
    {
        if (conflict is null || SelectedFolder is null)
        {
            return;
        }

        await ResolveConflictAsync(conflict, "later_version");
    }

    private async Task ResolveConflictAsync(FolderSyncConflictDto conflict, string resolution)
    {
        Begin();
        try
        {
            var payload = JsonSerializer.SerializeToElement(new
            {
                folder_uuid = SelectedFolder!.Uuid,
                conflict_uuid = conflict.Uuid,
                resolution,
            }, Json);
            var response = await _ipc.SendAsync(
                new IpcRequest(IpcCommands.ResolveConflict, payload), CancellationToken.None);
            if (!response.Success)
            {
                ErrorMessage = response.Error;
                return;
            }

            await LoadConflictsAsync(SelectedFolder.Uuid);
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

    private async Task LoadConflictsAsync(string folderUuid)
    {
        var response = await _ipc.SendAsync(
            new IpcRequest(IpcCommands.ListConflicts,
                JsonSerializer.SerializeToElement(new { folder_uuid = folderUuid }, Json)),
            CancellationToken.None);
        if (!response.Success)
        {
            ErrorMessage = response.Error;
            return;
        }

        Conflicts.Clear();
        if (response.Data is null)
        {
            return;
        }

        var items = response.Data.Value.Deserialize<List<FolderSyncConflictDto>>(Json) ?? [];
        foreach (var item in items)
        {
            Conflicts.Add(item);
        }

        if (Conflicts.Count == 0)
        {
            EmptyMessage = "No pending conflicts.";
        }
    }
}
