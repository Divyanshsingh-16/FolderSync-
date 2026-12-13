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
        Set(resources, "BackgroundBrush", Current == "dark" ? "#141922" : "#F4F6FA");
        Set(resources, "SurfaceBrush", Current == "dark" ? "#1D2430" : "#FFFFFF");
        Set(resources, "SurfaceAltBrush", Current == "dark" ? "#232B38" : "#EEF2F8");
        Set(resources, "BorderBrush", Current == "dark" ? "#33404F" : "#D8DEE9");
        Set(resources, "TextBrush", Current == "dark" ? "#E6EAF0" : "#16213B");
        Set(resources, "MutedBrush", Current == "dark" ? "#9AA6B6" : "#66738A");
        Set(resources, "AccentBrush", Current == "dark" ? "#6FA8FF" : "#1F5FBF");
        Set(resources, "AccentSoftBrush", Current == "dark" ? "#22355A" : "#E7F0FE");
        Set(resources, "DangerBrush", Current == "dark" ? "#FF8A80" : "#B42318");
        Set(resources, "WarningBrush", Current == "dark" ? "#F0B429" : "#A15C07");
        Set(resources, "SuccessBrush", Current == "dark" ? "#6FD39B" : "#127A4B");
    }

    private static void Set(ResourceDictionary resources, string key, string hex)
    {
        resources[key] = new SolidColorBrush((Color) ColorConverter.ConvertFromString(hex));
    }
}
