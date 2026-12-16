using System.Windows.Controls;
using FolderSync.App.ViewModels;
using FolderSync.Core.Models;

namespace FolderSync.App.Views;

public partial class RestoreManagementPage : Page
{
    public RestoreManagementPage(RestoreManagementViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
        viewModel.LoadCommand.Execute(null);
    }

    private void FilesSelectionChanged(object sender, SelectionChangedEventArgs e)
    {
        if (DataContext is RestoreManagementViewModel viewModel)
        {
            viewModel.UpdateSelection(FilesList.SelectedItems
                .OfType<SnapshotFileDto>()
                .Select(file => file.Id)
                .ToList());
        }
    }

    private void BrowseFolder(object sender, System.Windows.RoutedEventArgs e)
    {
#if HAS_WINDOWS_FORMS
        using System.Windows.Forms.FolderBrowserDialog dialog = new()
        {
            Description = "Select the destination folder for the restored files.",
        };

        if (DataContext is RestoreManagementViewModel viewModel)
        {
            if (!string.IsNullOrWhiteSpace(viewModel.TargetPath))
            {
                dialog.SelectedPath = viewModel.TargetPath;
            }

            if (dialog.ShowDialog() == System.Windows.Forms.DialogResult.OK)
            {
                viewModel.TargetPath = dialog.SelectedPath;
            }
        }
#endif
    }
}
