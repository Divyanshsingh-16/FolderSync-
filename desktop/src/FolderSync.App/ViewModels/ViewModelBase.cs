using CommunityToolkit.Mvvm.ComponentModel;

namespace FolderSync.App.ViewModels;

public abstract class ViewModelBase : ObservableObject
{
    private bool _isBusy;
    private string? _errorMessage;
    private string? _emptyMessage;

    public bool IsBusy
    {
        get => _isBusy;
        set => SetProperty(ref _isBusy, value);
    }

    public string? ErrorMessage
    {
        get => _errorMessage;
        set => SetProperty(ref _errorMessage, value);
    }

    public string? EmptyMessage
    {
        get => _emptyMessage;
        set => SetProperty(ref _emptyMessage, value);
    }

    protected void Begin()
    {
        IsBusy = true;
        ErrorMessage = null;
        EmptyMessage = null;
    }

    protected void Fail(Exception exception)
    {
        ErrorMessage = exception.Message;
    }
}
