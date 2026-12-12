using FolderSync.Core.Models;
using FolderSync.Core.Persistence;
using Xunit;

namespace FolderSync.Core.Tests.Persistence;

public class LocalDatabaseTest
{
    [Fact]
    public void RecoverRunningJobs_RequeuesJobsInterruptedByRestart()
    {
        using var database = CreateDatabase();
        var job = new LocalJob(
            0, "job-1", null, 0, "/data/tally", "tally", "running", DateTimeOffset.UtcNow, null, 1);
        database.UpsertJob(job);
        database.UpsertJob(job with { JobUuid = "job-2", Status = "completed" });

        var recovered = database.RecoverRunningJobs();

        Assert.Equal(1, recovered);
        var active = database.GetActiveJobs();
        Assert.Single(active);
        Assert.Equal("job-1", active[0].JobUuid);
        Assert.Equal("queued", active[0].Status);
    }

    [Fact]
    public void UploadState_IsPersistedAndScopedToJob()
    {
        using var database = CreateDatabase();
        database.MarkUploaded("job-a", "ledger.dat", "hash-a", 10);
        database.MarkUploaded("job-b", "ledger.dat", "hash-b", 20);

        Assert.Equal(["hash-a"], database.GetUploadedHashes("job-a"));
        Assert.Equal(["hash-b"], database.GetUploadedHashes("job-b"));
    }

    [Fact]
    public void MarkUploaded_StoresWholeFileHashAndActualFileSize()
    {
        using var database = CreateDatabase();

        database.MarkUploaded("job-a", "company/ledger.dat", "whole-file-hash", 4096);

        var uploaded = database.GetUploadedFile("job-a", "company/ledger.dat");
        Assert.NotNull(uploaded);
        Assert.Equal("whole-file-hash", uploaded.Value.Sha256);
        Assert.Equal(4096, uploaded.Value.PlainSize);
        Assert.Equal(["whole-file-hash"], database.GetUploadedHashes("job-a"));
    }

    [Fact]
    public void RestoreDownloadOffsets_ArePersistedAndClearable()
    {
        using var database = CreateDatabase();

        database.SetDownloadOffset("restore-1", "chunk-a", 12, 40);

        Assert.Equal(12, database.GetDownloadOffset("restore-1", "chunk-a"));
        Assert.Equal(0, database.GetDownloadOffset("restore-1", "missing"));

        database.ClearDownloadOffsets("restore-1");

        Assert.Equal(0, database.GetDownloadOffset("restore-1", "chunk-a"));
    }

    [Fact]
    public void Configs_UpsertIsIdempotentByPathAndMode()
    {
        using var database = CreateDatabase();
        database.UpsertConfig(new FolderConfig(0, "/data/tally", "tally", true, null, null, null, null));
        database.UpsertConfig(new FolderConfig(0, "/data/tally", "tally", false, null, null, null, null));

        var configs = database.GetConfigs();

        Assert.Single(configs);
        Assert.False(configs[0].Enabled);
    }

    [Fact]
    public void GetActiveJobs_IncludesFailedJobsDueForRetryOnlyBelowAttemptLimit()
    {
        using var database = CreateDatabase();
        database.UpsertJob(new LocalJob(
            0, "failed-retry", null, 0, @"C:\data", "folder", "failed", DateTimeOffset.UtcNow.AddMinutes(-1), "error", 1));
        database.UpsertJob(new LocalJob(
            0, "failed-exhausted", null, 0, @"C:\data", "folder", "failed", DateTimeOffset.UtcNow.AddMinutes(-1), "error", 5));

        var active = database.GetActiveJobs();

        Assert.Contains(active, job => job.JobUuid == "failed-retry");
        Assert.DoesNotContain(active, job => job.JobUuid == "failed-exhausted");
        Assert.Equal("failed", database.GetJobStatus("failed-retry"));
    }

    private static LocalDatabase CreateDatabase()
    {
        var path = Path.Combine(Path.GetTempPath(), $"foldersync-{Guid.NewGuid():N}.db");
        return new LocalDatabase(path);
    }
}
