using System.Windows;
using System.Windows.Controls;
using System.Windows.Navigation;
using System.Windows.Shapes;
using FolderSync.App.Services;
using FolderSync.App.Views;
using FolderSync.Core.Ipc;

namespace FolderSync.App;

public partial class MainWindow : Window
{
    private readonly INavigationService _navigation;
    private readonly IpcClient _ipc;
    private readonly AppState _state;

    public MainWindow(INavigationService navigation, IpcClient ipc, AppState state)
    {
        InitializeComponent();
        _navigation = navigation;
        _ipc = ipc;
        _state = state;
    }

    public Frame NavigationFrame => ContentFrame;

    private void ContentFrame_Navigated(object sender, NavigationEventArgs e)
    {
        PageTitleText.Text = (e.Content as Page)?.Title ?? "FolderSync";
        AccountText.Text = string.IsNullOrWhiteSpace(_state.UserName) ? "Not signed in" : _state.UserName;
    }

    private async void Window_Loaded(object sender, RoutedEventArgs e)
    {
        AccountText.Text = string.IsNullOrWhiteSpace(_state.UserName) ? "Not signed in" : _state.UserName;

        try
        {
            var response = await _ipc.SendAsync(
                new IpcRequest(IpcCommands.Ping, null), CancellationToken.None);
            SetServiceStatus(response.Success);
        }
        catch
        {
            SetServiceStatus(false);
        }
    }

    private void SetServiceStatus(bool running)
    {
        ServiceStatusText.Text = running ? "Service running" : "Service unavailable";
        ServiceStatusIndicator.SetResourceReference(
            Shape.FillProperty, running ? "SuccessBrush" : "DangerBrush");
    }

    private void GoDashboard(object sender, RoutedEventArgs e) => _navigation.NavigateTo<DashboardPage>();

    private void GoTallyBackup(object sender, RoutedEventArgs e) => _navigation.NavigateTo<TallyBackupConfigPage>();

    private void GoTallyFolders(object sender, RoutedEventArgs e) => _navigation.NavigateTo<TallyFolderSelectionPage>();

    private void GoGeneralFolders(object sender, RoutedEventArgs e) => _navigation.NavigateTo<GeneralFolderBackupPage>();

    private void GoSchedules(object sender, RoutedEventArgs e) => _navigation.NavigateTo<BackupSchedulesPage>();

    private void GoHistory(object sender, RoutedEventArgs e) => _navigation.NavigateTo<BackupHistoryPage>();

    private void GoRestores(object sender, RoutedEventArgs e) => _navigation.NavigateTo<RestoreManagementPage>();

    private void GoSyncConflicts(object sender, RoutedEventArgs e) => _navigation.NavigateTo<SyncConflictsPage>();

    private void GoDevices(object sender, RoutedEventArgs e) => _navigation.NavigateTo<DeviceInfoPage>();

    private void GoSubscription(object sender, RoutedEventArgs e) => _navigation.NavigateTo<SubscriptionUsagePage>();

    private void GoActivityLogs(object sender, RoutedEventArgs e) => _navigation.NavigateTo<ActivityLogsPage>();

    private void GoSettings(object sender, RoutedEventArgs e) => _navigation.NavigateTo<SettingsPage>();

    private void GoLogin(object sender, RoutedEventArgs e) => _navigation.NavigateTo<LoginPage>();
}
