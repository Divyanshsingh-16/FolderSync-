using System.Windows.Controls;
using Microsoft.Extensions.DependencyInjection;

namespace FolderSync.App.Services;

public interface INavigationService
{
    Frame? Frame { get; set; }

    void NavigateTo<TPage>() where TPage : Page;
}

public sealed class NavigationService : INavigationService
{
    private readonly IServiceProvider _services;

    public NavigationService(IServiceProvider services)
    {
        _services = services;
    }

    public Frame? Frame { get; set; }

    public void NavigateTo<TPage>() where TPage : Page
    {
        if (Frame is null)
        {
            return;
        }

        var page = _services.GetRequiredService<TPage>();
        Frame.Navigate(page);
    }
}
