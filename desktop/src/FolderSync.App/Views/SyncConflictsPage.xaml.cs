using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class SyncConflictsPage : Page
{
    public SyncConflictsPage(SyncConflictsViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
    }
}
