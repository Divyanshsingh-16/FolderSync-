using System.Text;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Worker;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;

namespace FolderSync.Core.Tests.Worker;

public class WorkerLifecycleAndIpcTest
{
    [Fact]
    public async Task LoginCommand_RejectsMissingTokenAndDoesNotStoreCredentials()
    {
        using var database = new LocalDatabase(Path.Combine(Path.GetTempPath(), $"ipc-{Guid.NewGuid():N}.db"));
        var server = CreateServer(database);
        using var stream = await FrameAsync("{\"command\":\"login\",\"payload\":{\"token\":\"\",\"device_uuid\":\"device-1\"}}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Equal("A device token is required.", response.Error);
        Assert.Null(database.GetSetting("access_token"));
    }

    [Fact]
    public async Task LoginCommand_RejectsMissingDeviceUuid()
    {
        using var database = new LocalDatabase(Path.Combine(Path.GetTempPath(), $"ipc-{Guid.NewGuid():N}.db"));
        var server = CreateServer(database);
        using var stream = await FrameAsync("{\"command\":\"login\",\"payload\":{\"token\":\"token-1\"}}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Equal("No registered device was found for this account.", response.Error);
    }

    [Fact]
    public async Task LogoutCommand_ClearsStoredCredentials()
    {
        using var database = new LocalDatabase(Path.Combine(Path.GetTempPath(), $"ipc-{Guid.NewGuid():N}.db"));
        database.SetSetting("access_token", "stored");
        database.SetSetting("device_uuid", "device-1");
        var server = CreateServer(database);
        using var stream = await FrameAsync("{\"command\":\"logout\",\"payload\":null}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.True(response.Success);
        Assert.Equal(string.Empty, database.GetSetting("access_token"));
        Assert.Equal(string.Empty, database.GetSetting("device_uuid"));
    }

    [Fact]
    public async Task RefreshRestoresCommand_ReturnsOk()
    {
        using var database = new LocalDatabase(Path.Combine(Path.GetTempPath(), $"ipc-{Guid.NewGuid():N}.db"));
        var server = CreateServer(database);
        using var stream = await FrameAsync("{\"command\":\"refresh_restores\",\"payload\":null}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.True(response.Success);
    }

    [Fact]
    public async Task ResolveConflictCommand_RejectsMissingPayload()
    {
        using var database = new LocalDatabase(Path.Combine(Path.GetTempPath(), $"ipc-{Guid.NewGuid():N}.db"));
        var server = CreateServer(database);
        using var stream = await FrameAsync("{\"command\":\"resolve_conflict\",\"payload\":null}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Equal("A folder and conflict are required.", response.Error);
    }

    [Fact]
    public async Task Worker_StartsAndStopsCleanlyWithCancellation()
    {
        using var root = new TempDirectory();
        using var database = new LocalDatabase(Path.Combine(root.Path, "state.db"));
        var options = Microsoft.Extensions.Options.Options.Create(new WorkerOptions { ApiBaseUrl = "https://api.example.test", PollIntervalSeconds = 60 });

        var services = new ServiceCollection();
        services.AddSingleton<Microsoft.Extensions.Options.IOptions<WorkerOptions>>(options);
        services.AddSingleton(options.Value);
        services.AddSingleton(database);
        services.AddLogging();
        services.AddHttpClient<FolderSyncApiClient>();
        services.AddSingleton<FolderReconciler>();
        services.AddSingleton<JobRunner>();
        services.AddSingleton<RestoreRunner>();
        services.AddSingleton<FolderSyncRunner>();
        await using var provider = services.BuildServiceProvider();

        var worker = new FolderSync.Worker.Worker(
            provider.GetRequiredService<IServiceScopeFactory>(),
            database,
            provider.GetRequiredService<FolderReconciler>(),
            provider.GetRequiredService<JobRunner>(),
            provider.GetRequiredService<RestoreRunner>(),
            provider.GetRequiredService<FolderSyncRunner>(),
            options,
            NullLogger<FolderSync.Worker.Worker>.Instance);

        using var cancellation = new CancellationTokenSource(TimeSpan.FromMilliseconds(150));
        await worker.StartAsync(cancellation.Token);
        await worker.StopAsync(CancellationToken.None);

        Assert.Null(database.GetSetting("access_token"));
    }

    private static WorkerIpcServer CreateServer(LocalDatabase database)
    {
        var services = new ServiceCollection();
        services.AddLogging();
        services.AddHttpClient<FolderSyncApiClient>();
        var provider = services.BuildServiceProvider();

        return new WorkerIpcServer(
            provider.GetRequiredService<IServiceScopeFactory>(),
            database,
            Microsoft.Extensions.Options.Options.Create(new WorkerOptions { ApiBaseUrl = "https://api.example.test" }),
            NullLogger<WorkerIpcServer>.Instance);
    }

    private static async Task<MemoryStream> FrameAsync(string json)
    {
        var stream = new MemoryStream();
        await IpcFraming.WriteMessageAsync(stream, Encoding.UTF8.GetBytes(json), CancellationToken.None);
        stream.Position = 0;
        return stream;
    }

    private sealed class TempDirectory : IDisposable
    {
        public TempDirectory()
        {
            Path = System.IO.Path.Combine(System.IO.Path.GetTempPath(), $"worker-{Guid.NewGuid():N}");
            Directory.CreateDirectory(Path);
        }

        public string Path { get; }

        public void Dispose()
        {
            if (Directory.Exists(Path))
            {
                Directory.Delete(Path, recursive: true);
            }
        }
    }
}
