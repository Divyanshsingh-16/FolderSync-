using System.Windows;
using System.Windows.Controls;
using FolderSync.App.ViewModels;

namespace FolderSync.App.Views;

public partial class LoginPage : Page
{
    private readonly LoginViewModel _viewModel;

    public LoginPage(LoginViewModel viewModel)
    {
        InitializeComponent();
        _viewModel = viewModel;
        DataContext = viewModel;
    }

    private void PasswordBox_OnPasswordChanged(object sender, RoutedEventArgs e)
    {
        _viewModel.Password = PasswordBox.Password;
    }
}
