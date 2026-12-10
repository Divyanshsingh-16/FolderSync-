using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class DeviceInfoPage : Page
{
    public DeviceInfoPage(DeviceInfoViewModel viewModel)
    {
        InitializeComponent();
        DataContext = viewModel;
        viewModel.LoadCommand.Execute(null);
    }
}
