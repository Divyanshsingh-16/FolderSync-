using System.Collections.ObjectModel;
using System.Text.Json;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class GeneralFolderBackupViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly IpcClient _ipc;

    [ObservableProperty] private string folderPath = string.Empty;
    [ObservableProperty] private string includeRules = string.Empty;
    [ObservableProperty] private string excludeRules = string.Empty;
    [ObservableProperty] private string extensionFilters = string.Empty;

    public ObservableCollection<SnapshotDto> Snapshots { get; } = [];

    public GeneralFolderBackupViewModel(FolderSyncApiClient api, IpcClient ipc)
    {
        _api = api;
        _ipc = ipc;
    }

    [RelayCommand]
    private async Task LoadAsync()
    {
        Begin();
        try
        {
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
