using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class ActivityLogsPage : Page
{
    public ActivityLogsPage(ActivityLogsViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
        viewModel.LoadCommand.Execute(null);
    }
}
