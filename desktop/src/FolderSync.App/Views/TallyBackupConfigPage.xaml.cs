using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class TallyBackupConfigPage : Page
{
    public TallyBackupConfigPage(TallyBackupConfigViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
        viewModel.LoadCommand.Execute(null);
    }
}
