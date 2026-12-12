using System.Collections.ObjectModel;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using FolderSync.App.Services;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Models;

namespace FolderSync.App.ViewModels;

public sealed partial class TallyBackupConfigViewModel : ViewModelBase
{
    private readonly FolderSyncApiClient _api;
    private readonly AppState _state;

    [ObservableProperty] private string companyName = string.Empty;
    [ObservableProperty] private string dataPath = string.Empty;
    [ObservableProperty] private string tallyVersion = "TallyPrime 7.0";
    [ObservableProperty] private string captureMethod = "vss";
    [ObservableProperty] private bool tallyClosedAttested;
    [ObservableProperty] private bool activityDetected;
    [ObservableProperty] private TallyCompanyDto? selectedCompany;

    public ObservableCollection<TallyCompanyDto> Companies { get; } = [];

    public TallyBackupConfigViewModel(FolderSyncApiClient api, AppState state)
    {
        _api = api;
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
            Companies.Clear();
            foreach (var company in await _api.GetCompaniesAsync(CancellationToken.None))
            {
                Companies.Add(company);
            }
            SelectedCompany = Companies.FirstOrDefault();
            _state.SelectedCompany = SelectedCompany;

            if (Companies.Count == 0)
            {
                EmptyMessage = "No Tally companies configured. Add one below.";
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
    private async Task AddCompanyAsync()
    {
        Begin();
        try
        {
            if (string.IsNullOrWhiteSpace(CompanyName) || string.IsNullOrWhiteSpace(DataPath))
            {
                ErrorMessage = "Company name and data folder are required.";
                return;
            }

            if (!_state.IsAuthenticated)
            {
                ErrorMessage = "Sign in first.";
                return;
            }

            var validatedPath = PathValidator.NormalizeAndValidate(DataPath);
            _api.SetToken(_state.Token!);
            var deviceUuid = await EnsureDeviceAsync();
            var company = await _api.CreateCompanyAsync(
                CompanyName, deviceUuid, validatedPath, TallyVersion, CaptureMethod, CancellationToken.None);

            Companies.Add(company);
            SelectedCompany = company;
            _state.SelectedCompany = company;
            CompanyName = string.Empty;
            DataPath = string.Empty;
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
    private async Task StartBackupAsync()
    {
        Begin();
        try
        {
            if (SelectedCompany is null)
            {
                ErrorMessage = "Select a Tally company first.";
                return;
            }

            _api.SetToken(_state.Token!);
            var job = await _api.StartTallyBackupAsync(
                SelectedCompany.Uuid, CaptureMethod, TallyClosedAttested, ActivityDetected, CancellationToken.None);

            ErrorMessage = $"Backup job {job.Uuid} created with status {job.Status}.";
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

    private async Task<string> EnsureDeviceAsync()
    {
        if (!string.IsNullOrWhiteSpace(_state.DeviceUuid))
        {
            return _state.DeviceUuid;
        }

        var devices = await _api.GetDevicesAsync(CancellationToken.None);
        var uuid = devices.FirstOrDefault()?.Uuid
            ?? throw new InvalidOperationException("Register this computer before configuring a Tally company.");
        _state.DeviceUuid = uuid;
        return uuid;
    }
}
