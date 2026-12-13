using System.Windows;
using System.Windows.Controls;
using FolderSync.App.Services;
using FolderSync.App.ViewModels;
using FolderSync.App.Views;

namespace FolderSync.App.Views;

public partial class DashboardPage : Page
{
    private readonly INavigationService _navigation;

    public DashboardPage(DashboardViewModel viewModel, INavigationService navigation)
    {
        InitializeComponent();
        DataContext = viewModel;
        _navigation = navigation;
        viewModel.LoadCommand.Execute(null);
    }

    private void GoBackup(object sender, RoutedEventArgs e) => _navigation.NavigateTo<GeneralFolderBackupPage>();

    private void GoRestore(object sender, RoutedEventArgs e) => _navigation.NavigateTo<RestoreManagementPage>();

    private void GoConflicts(object sender, RoutedEventArgs e) => _navigation.NavigateTo<SyncConflictsPage>();

    private void GoHistory(object sender, RoutedEventArgs e) => _navigation.NavigateTo<BackupHistoryPage>();
}
