namespace FolderSync.Core.Options;

public sealed class WorkerOptions
{
    public const string SectionName = "FolderSync";
    public const string WindowsServiceName = "FolderSyncWorker";

    public string ApiBaseUrl { get; set; } = "https://api.foldersync.cloud";

    public string DatabasePath { get; set; } = string.Empty;

    public string PipeName { get; set; } = "foldersync-worker";

    public int PollIntervalSeconds { get; set; } = 30;

    public int ReconcileIntervalMinutes { get; set; } = 15;

    public int UploadTimeoutSeconds { get; set; } = 120;

    public int[] RetryBackoffSeconds { get; set; } = [5, 20, 60, 180, 600];

    public int StabilityCheckMilliseconds { get; set; } = 1500;
}
