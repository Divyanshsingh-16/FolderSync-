using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class SubscriptionUsageViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private string planName = "—";
    [ObservableProperty] private string status = "—";
    [ObservableProperty] private string storageUsed = "—";
    [ObservableProperty] private string deviceLimit = "—";
    [ObservableProperty] private string features = "—";

    public SubscriptionUsageViewModel(FolderSyncApiClient api, AppState state)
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
            var subscription = await _api.GetSubscriptionAsync(CancellationToken.None);
            if (subscription is null)
            {
                EmptyMessage = "No subscription was returned for this workspace.";
                return;
            }

            PlanName = subscription.Plan?.Name ?? "—";
            Status = subscription.Status ?? "—";
            StorageUsed = $"{FormatBytes(subscription.UsedBytes)} of {FormatBytes(subscription.StorageQuotaBytes)}";
            DeviceLimit = subscription.Plan?.MaxDevices > 0 ? subscription.Plan.MaxDevices.ToString() : "—";
            Features = subscription.Plan?.Features is null
                ? "—"
                : string.Join(", ", subscription.Plan.Features.Where(item => item.Value).Select(item => item.Key));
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
        if (bytes <= 0) return "0 B";
        string[] units = ["B", "KB", "MB", "GB", "TB"];
        double value = bytes;
        var index = 0;
        while (value >= 1024 && index < units.Length - 1)
        {
            value /= 1024;
            index++;
        }
        return $"{value:0.#} {units[index]}";
    }
}
