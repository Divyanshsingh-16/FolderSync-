using System.IO;
using System.Collections.ObjectModel;
using System.Text.Json;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.Core.Files;
using FolderSync.Core.Ipc;

namespace FolderSync.App.ViewModels;

public sealed partial class TallyFolderSelectionViewModel : ViewModelBase
{
    private readonly IpcClient _ipc;

    [ObservableProperty] private string rootPath = string.Empty;
    [ObservableProperty] private string? selectedFolder;

    public ObservableCollection<string> Folders { get; } = [];

    public TallyFolderSelectionViewModel(IpcClient ipc)
    {
        _ipc = ipc;
    }

    [RelayCommand]
    private Task BrowseAsync()
    {
        Begin();
        Folders.Clear();
        try
        {
            var validated = PathValidator.NormalizeAndValidate(RootPath);
            foreach (var folder in Directory.EnumerateDirectories(validated).OrderBy(path => path))
            {
                Folders.Add(folder);
            }
            if (Folders.Count == 0)
            {
                EmptyMessage = "No subfolders were found under this path.";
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
        return Task.CompletedTask;
    }

    [RelayCommand]
    private async Task RegisterFolderAsync()
    {
        Begin();
        try
        {
            if (SelectedFolder is null)
            {
                ErrorMessage = "Select a folder first.";
                return;
            }
            var validated = PathValidator.NormalizeAndValidate(SelectedFolder);
            var response = await _ipc.SendAsync(new IpcRequest(IpcCommands.AddFolder,
                JsonSerializer.SerializeToElement(new { path = validated, mode = "tally" })), CancellationToken.None);
            if (!response.Success)
            {
                ErrorMessage = response.Error;
                return;
            }
            ErrorMessage = $"Folder registered with the background service: {validated}";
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
