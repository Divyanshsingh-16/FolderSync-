using System.Windows;
using System.Windows.Controls;
using FolderSync.App.Services;
using FolderSync.App.Views;

namespace FolderSync.App;

public partial class MainWindow : Window
{
    private readonly INavigationService _navigation;

    public MainWindow(INavigationService navigation)
    {
        InitializeComponent();
        _navigation = navigation;
    }

    public Frame NavigationFrame => ContentFrame;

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
