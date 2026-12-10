using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class DashboardViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;
    private readonly IpcClient _ipc;

    [ObservableProperty] private string accountName = "—";
    [ObservableProperty] private string subscriptionName = "—";
    [ObservableProperty] private string storageUsed = "—";
    [ObservableProperty] private string lastSuccessfulBackup = "No successful backup yet";
    [ObservableProperty] private string nextScheduledBackup = "No schedule configured";
    [ObservableProperty] private string activeJobs = "0";
    [ObservableProperty] private string failedOperations = "0";
    [ObservableProperty] private string serviceStatus = "Unknown";
    [ObservableProperty] private bool canRefresh;

    public ObservableCollection<string> TallyCompanies { get; } = [];

    public ObservableCollection<string> GeneralFolders { get; } = [];

    public DashboardViewModel(FolderSyncApiClient api, AppState state, IpcClient ipc)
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
            ErrorMessage = "Sign in to view dashboard data.";
            return;
        }

        Begin();
        try
        {
            _api.SetToken(_state.Token!);
            AccountName = _state.UserName ?? "—";

            var subscription = await _api.GetSubscriptionAsync(CancellationToken.None);
            SubscriptionName = subscription?.Plan?.Name ?? "—";
            StorageUsed = subscription is null
                ? "—"
                : $"{FormatBytes(subscription.UsedBytes)} of {FormatBytes(subscription.StorageQuotaBytes)}";

            var companies = await _api.GetCompaniesAsync(CancellationToken.None);
            TallyCompanies.Clear();
            foreach (var company in companies)
            {
                TallyCompanies.Add($"{company.Name} ({company.Status ?? "active"})");
            }
            if (TallyCompanies.Count == 0)
            {
                EmptyMessage = "No Tally companies are configured yet.";
            }

            var schedules = new List<BackupScheduleDto>();
            var history = new List<BackupHistoryDto>();
            foreach (var company in companies)
            {
                schedules.AddRange(await _api.GetSchedulesAsync(company.Uuid, CancellationToken.None));
                history.AddRange(await _api.GetBackupHistoryAsync(company.Uuid, CancellationToken.None));
            }

            var next = schedules.Where(s => s.Enabled && s.NextRunAt is not null)
                .OrderBy(s => s.NextRunAt).FirstOrDefault();
            NextScheduledBackup = next?.NextRunAt?.LocalDateTime.ToString("g") ?? "No schedule configured";

            var successful = history.Where(j => j.Status == "completed")
                .OrderByDescending(j => j.CreatedAt).FirstOrDefault();
            LastSuccessfulBackup = successful?.CreatedAt?.LocalDateTime.ToString("g") ?? "No successful backup yet";

            var failed = history.Count(j => j.Status == "failed");
            failed += (await _api.GetRestoresAsync(CancellationToken.None)).Count(r => r.Status == "failed");
            FailedOperations = failed.ToString();
            ActiveJobs = history.Count(j => j.Status is "open" or "uploading").ToString();

            var snapshots = await _api.GetSnapshotsAsync(CancellationToken.None);
            GeneralFolders.Clear();
            foreach (var snapshot in snapshots.Where(s => s.LegalHold))
            {
                GeneralFolders.Add($"{snapshot.Uuid} (legal hold)");
            }

            var status = await _ipc.SendAsync(new IpcRequest(IpcCommands.GetStatus, null), CancellationToken.None);
            ServiceStatus = status.Success ? "Running" : "Not running";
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

    private static string FormatBytes(long bytes)
    {
        if (bytes <= 0)
        {
            return "0 B";
        }
        string[] units = ["B", "KB", "MB", "GB", "TB"];
        var value = (double) bytes;
        var index = 0;
        while (value >= 1024 && index < units.Length - 1)
        {
            value /= 1024;
            index++;
        }
        return $"{value:0.#} {units[index]}";
    }
}
