using System.Windows;
using System.Windows.Media;
using FolderSync.Core.Persistence;

namespace FolderSync.App.Services;

/// <summary>
/// Applies a consistent light/dark palette to the shared WPF resource brushes
/// and persists the user's preference in the local database.
/// </summary>
public static class ThemeService
{
    public const string SettingKey = "theme";

    public static string Current { get; private set; } = "light";

    public static void Apply(string? theme, LocalDatabase database)
    {
        Current = string.Equals(theme, "dark", StringComparison.OrdinalIgnoreCase) ? "dark" : "light";
        database.SetSetting(SettingKey, Current);

        if (Application.Current is null)
        {
            return;
        }

        var resources = Application.Current.Resources;
        Set(resources, "BackgroundBrush", Current == "dark" ? "#141922" : "#F5F6F8");
        Set(resources, "SurfaceBrush", Current == "dark" ? "#1D2430" : "#FFFFFF");
        Set(resources, "BorderBrush", Current == "dark" ? "#33404F" : "#D9DEE5");
        Set(resources, "TextBrush", Current == "dark" ? "#E6EAF0" : "#1B2432");
        Set(resources, "MutedBrush", Current == "dark" ? "#9AA6B6" : "#5C6878");
        Set(resources, "AccentBrush", Current == "dark" ? "#6FA8FF" : "#1F5FBF");
        Set(resources, "DangerBrush", Current == "dark" ? "#FF8A80" : "#B42318");
        Set(resources, "SuccessBrush", Current == "dark" ? "#6FD39B" : "#127A4B");
    }

    private static void Set(ResourceDictionary resources, string key, string hex)
    {
        resources[key] = new SolidColorBrush((Color) ColorConverter.ConvertFromString(hex));
    }
}
