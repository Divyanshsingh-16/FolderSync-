namespace FolderSync.Core.Options;

public sealed class WorkerOptions
{
    public const string SectionName = "FolderSync";
    public const string WindowsServiceName = "FolderSyncWorker";

    public string ApiBaseUrl { get; set; } = "https://foldersync.ethiodeploy.app";

    public string DatabasePath { get; set; } = string.Empty;

    public string PipeName { get; set; } = "foldersync-worker";

    /// <summary>
    /// Explicit client SIDs allowed to connect when the worker runs under a
    /// different identity (for example LocalSystem). Broad groups such as
    /// Everyone, Authenticated Users, Anonymous and Users are rejected.
    /// </summary>
    public string[] AllowedClientSids { get; set; } = [];

    public int PollIntervalSeconds { get; set; } = 30;

    public int ReconcileIntervalMinutes { get; set; } = 15;

    public int UploadTimeoutSeconds { get; set; } = 120;

    public int[] RetryBackoffSeconds { get; set; } = [5, 20, 60, 180, 600];

    public int StabilityCheckMilliseconds { get; set; } = 1500;

    /// <summary>
    /// Rejects invalid intervals before they reach Task.Delay/HttpClient.Timeout,
    /// where a negative value would crash the worker outside the retry filters.
    /// </summary>
    public void Validate()
    {
        RequirePositive(PollIntervalSeconds, nameof(PollIntervalSeconds));
        RequirePositive(ReconcileIntervalMinutes, nameof(ReconcileIntervalMinutes));
        RequirePositive(UploadTimeoutSeconds, nameof(UploadTimeoutSeconds));
        RequirePositive(StabilityCheckMilliseconds, nameof(StabilityCheckMilliseconds));

        if (RetryBackoffSeconds is null || RetryBackoffSeconds.Length == 0)
        {
            throw new ArgumentException("At least one retry backoff is required.", nameof(RetryBackoffSeconds));
        }

        foreach (var delay in RetryBackoffSeconds)
        {
            RequirePositive(delay, nameof(RetryBackoffSeconds));
        }
    }

    private static void RequirePositive(int value, string name)
    {
        if (value <= 0)
        {
            throw new ArgumentOutOfRangeException(name, value, "Configuration values must be positive.");
        }
    }
}
