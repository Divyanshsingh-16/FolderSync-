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
    public void Configs_UpsertIsIdempotentByPathAndMode()
    {
        using var database = CreateDatabase();
        database.UpsertConfig(new FolderConfig(0, "/data/tally", "tally", true, null, null, null, null));
        database.UpsertConfig(new FolderConfig(0, "/data/tally", "tally", false, null, null, null, null));

        var configs = database.GetConfigs();

        Assert.Single(configs);
        Assert.False(configs[0].Enabled);
    }

    private static LocalDatabase CreateDatabase()
    {
        var path = Path.Combine(Path.GetTempPath(), $"foldersync-{Guid.NewGuid():N}.db");
        return new LocalDatabase(path);
    }
}
