namespace FolderSync.Core.Paths;

/// <summary>
/// Shared on-machine state paths. The WPF application and the background
/// worker must use the same SQLite database so credentials, jobs and activity
/// logs survive process restarts and remain visible to both processes.
/// </summary>
public static class LocalStatePaths
{
    public const string DatabasePathOverride = "FS_DATABASE_PATH";
    public const string ConfigurationDatabasePathOverride = "FolderSync__DatabasePath";
    public const string LogsDirectoryOverride = "FS_LOGS_DIR";

    private const string ApplicationFolder = "FolderSync";

    public static string DatabasePath => ResolveFile(DatabasePathOverride, "foldersync.db");

    public static string LogsDirectory => ResolveDirectory(LogsDirectoryOverride);

    private static string ResolveFile(string variable, string fileName)
    {
        var configured = Environment.GetEnvironmentVariable(variable)
            ?? Environment.GetEnvironmentVariable(ConfigurationDatabasePathOverride);
        if (!string.IsNullOrWhiteSpace(configured))
        {
            return Path.GetFullPath(configured);
        }

        return Path.Combine(CommonRoot(), ApplicationFolder, fileName);
    }

    private static string ResolveDirectory(string variable)
    {
        var configured = Environment.GetEnvironmentVariable(variable);
        if (!string.IsNullOrWhiteSpace(configured))
        {
            return Path.GetFullPath(configured);
        }

        return Path.Combine(CommonRoot(), ApplicationFolder, "logs");
    }

    private static string CommonRoot() =>
        Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData);
}
