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
}
