using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class TallyFolderSelectionPage : Page
{
    public TallyFolderSelectionPage(TallyFolderSelectionViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
    }
}
