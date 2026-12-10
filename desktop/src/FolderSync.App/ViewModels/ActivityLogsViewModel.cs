using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.Core.Persistence;

namespace FolderSync.App.ViewModels;

public sealed partial class ActivityLogsViewModel : ViewModelBase
{
    private readonly LocalDatabase _database;

    public ObservableCollection<string> Logs { get; } = [];

    public ActivityLogsViewModel(LocalDatabase database)
    {
        _database = database;
    }

    [RelayCommand]
    private Task LoadAsync()
    {
        Begin();
        try
        {
            Logs.Clear();
            foreach (var log in _database.GetActivityLogs())
            {
                var detail = string.IsNullOrWhiteSpace(log.Detail) ? string.Empty : $" — {log.Detail}";
                Logs.Add($"{log.Timestamp} [{log.Level}] {log.Message}{detail}");
            }
            if (Logs.Count == 0)
            {
                EmptyMessage = "No activity has been recorded on this computer yet.";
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
}
