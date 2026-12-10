using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class BackupHistoryViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private TallyCompanyDto? selectedCompany;

    public ObservableCollection<TallyCompanyDto> Companies { get; } = [];

    public ObservableCollection<BackupHistoryDto> Jobs { get; } = [];

    public BackupHistoryViewModel(FolderSyncApiClient api, AppState state)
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
            foreach (var company in await _api.GetCompaniesAsync(CancellationToken.None))
            {
                Companies.Add(company);
            }
            SelectedCompany = Companies.FirstOrDefault();
            if (SelectedCompany is null)
            {
                EmptyMessage = "No Tally companies configured.";
                return;
            }

            await LoadJobsAsync();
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

    private async Task LoadJobsAsync()
    {
        Jobs.Clear();
        foreach (var job in await _api.GetBackupHistoryAsync(SelectedCompany!.Uuid, CancellationToken.None))
        {
            Jobs.Add(job);
        }
        if (Jobs.Count == 0)
        {
            EmptyMessage = "No backups have been recorded for this company.";
        }
    }
}
