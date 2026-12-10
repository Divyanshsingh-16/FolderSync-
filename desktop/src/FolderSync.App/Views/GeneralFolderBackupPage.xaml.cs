using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class GeneralFolderBackupPage : Page
{
    public GeneralFolderBackupPage(GeneralFolderBackupViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
        viewModel.LoadCommand.Execute(null);
    }
}
