using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class BackupSchedulesViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private string cronExpression = "20 30 * * *";
    [ObservableProperty] private string timezone = "Asia/Kolkata";
    [ObservableProperty] private string captureMethod = "vss";
    [ObservableProperty] private TallyCompanyDto? selectedCompany;

    public ObservableCollection<TallyCompanyDto> Companies { get; } = [];

    public ObservableCollection<BackupScheduleDto> Schedules { get; } = [];

    public BackupSchedulesViewModel(FolderSyncApiClient api, AppState state)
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
            Companies.Clear();
            Schedules.Clear();
            foreach (var company in await _api.GetCompaniesAsync(CancellationToken.None))
            {
                Companies.Add(company);
            }
            SelectedCompany = Companies.FirstOrDefault();
            if (SelectedCompany is not null)
            {
                await LoadSchedulesAsync();
            }
            if (Companies.Count == 0)
            {
                EmptyMessage = "Configure a Tally company before creating a schedule.";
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

    private async Task LoadSchedulesAsync()
    {
        Schedules.Clear();
        foreach (var schedule in await _api.GetSchedulesAsync(SelectedCompany!.Uuid, CancellationToken.None))
        {
            Schedules.Add(schedule);
        }
        if (Schedules.Count == 0)
        {
            EmptyMessage = "This company has no schedules.";
        }
    }

    [RelayCommand]
    private async Task CreateScheduleAsync()
    {
        Begin();
        try
        {
            if (SelectedCompany is null)
            {
                ErrorMessage = "Select a company first.";
                return;
            }
            _api.SetToken(_state.Token!);
            var schedule = await _api.CreateScheduleAsync(
                SelectedCompany.Uuid, CronExpression, Timezone, CaptureMethod, CancellationToken.None);
            Schedules.Add(schedule);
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
