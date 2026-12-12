using System.Collections.ObjectModel;
using System.Text.Json;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class GeneralFolderBackupViewModel : ViewModelBase
{
    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);
    private readonly FolderSyncApiClient _api;
    private readonly IpcClient _ipc;
    private readonly AppState _state;

    [ObservableProperty] private string folderPath = string.Empty;
    [ObservableProperty] private string includeRules = string.Empty;
    [ObservableProperty] private string excludeRules = string.Empty;
    [ObservableProperty] private string extensionFilters = string.Empty;

    public ObservableCollection<SnapshotDto> Snapshots { get; } = [];
    public ObservableCollection<FolderConfig> ConfiguredFolders { get; } = [];

    public GeneralFolderBackupViewModel(FolderSyncApiClient api, IpcClient ipc, AppState state)
    {
        _api = api;
        _ipc = ipc;
        _state = state;
        _ = LoadFoldersAsync();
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
            Snapshots.Clear();
            foreach (var snapshot in await _api.GetSnapshotsAsync(CancellationToken.None))
            {
                Snapshots.Add(snapshot);
            }
            if (Snapshots.Count == 0)
            {
                EmptyMessage = "No snapshots are available yet.";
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
    private async Task LoadFoldersAsync()
    {
        try
        {
            var response = await _ipc.SendAsync(
                new IpcRequest(IpcCommands.ListFolders, null), CancellationToken.None);
            if (!response.Success)
            {
                ErrorMessage = response.Error;
                return;
            }

            ConfiguredFolders.Clear();
            if (response.Data is null)
            {
                return;
            }

            var folders = response.Data.Value.Deserialize<List<FolderConfig>>(Json) ?? [];
            foreach (var folder in folders)
            {
                ConfiguredFolders.Add(folder);
            }
        }
        catch (Exception exception)
        {
            Fail(exception);
        }
    }

    [RelayCommand]
    private async Task AddFolderAsync()
    {
        Begin();
        try
        {
            var validated = PathValidator.NormalizeAndValidate(FolderPath);
            var response = await _ipc.SendAsync(new IpcRequest(IpcCommands.AddFolder,
                JsonSerializer.SerializeToElement(new
                {
                    path = validated,
                    mode = "folder",
                    include = IncludeRules,
                    exclude = ExcludeRules,
                    extensions = ExtensionFilters,
                })), CancellationToken.None);
            if (!response.Success)
            {
                ErrorMessage = response.Error;
                return;
            }

            ErrorMessage = $"Folder registered: {validated}";
            await LoadFoldersAsync();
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
    private async Task ToggleFolderAsync(FolderConfig? folder)
    {
        if (folder is null)
        {
            return;
        }

        var response = await SendFolderIdAsync(IpcCommands.SetFolderEnabled, folder.Id, !folder.Enabled);
        if (!response.Success)
        {
            ErrorMessage = response.Error;
            return;
        }

        await LoadFoldersAsync();
    }

    [RelayCommand]
    private async Task RemoveFolderAsync(FolderConfig? folder)
    {
        if (folder is null)
        {
            return;
        }

        var response = await SendFolderIdAsync(IpcCommands.RemoveFolder, folder.Id, null);
        if (!response.Success)
        {
            ErrorMessage = response.Error;
            return;
        }

        await LoadFoldersAsync();
    }

    private Task<IpcResponse> SendFolderIdAsync(string command, long id, bool? enabled)
    {
        return _ipc.SendAsync(new IpcRequest(command,
            JsonSerializer.SerializeToElement(new { id, enabled }, Json)), CancellationToken.None);
    }
}
