using System.Net;
using System.Text;
using FolderSync.Core.Http;
using FolderSync.Core.Options;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;

namespace FolderSync.Core.Tests.Http;

public class FolderSyncApiClientRestoreTest
{
    [Fact]
    public async Task DownloadChunkAsync_ReadsVerifiedBytesFromSnapshotEndpoint()
    {
        using var handler = new StubHandler(request =>
        {
            Assert.Equal(HttpMethod.Get, request.Method);
            Assert.Equal("/api/v1/snapshots/snap-1/chunks/abc", request.RequestUri?.AbsolutePath);
            return new HttpResponseMessage(HttpStatusCode.OK) { Content = new ByteArrayContent([1, 2, 3]) };
        });
        var client = CreateClient(handler);

        var bytes = await client.DownloadChunkAsync("snap-1", "abc", CancellationToken.None);

        Assert.Equal(new byte[] { 1, 2, 3 }, bytes);
    }

    [Fact]
    public async Task RestoreStatusCalls_PostExpectedPayloads()
    {
        var bodies = new List<string>();
        using var handler = new StubHandler(request =>
        {
            bodies.Add(request.Content?.ReadAsStringAsync().GetAwaiter().GetResult() ?? string.Empty);
            return new HttpResponseMessage(HttpStatusCode.OK) { Content = new StringContent("{}", Encoding.UTF8, "application/json") };
        });
        var client = CreateClient(handler);

        await client.BeginRestoreAsync("restore-1", CancellationToken.None);
        await client.CompleteRestoreAsync("restore-1", 2, CancellationToken.None);
        await client.FailRestoreAsync("restore-1", "restore_failed", CancellationToken.None);

        Assert.Equal(3, bodies.Count);
        Assert.Contains("restored_files", bodies[1]);
        Assert.Contains("restore_failed", bodies[2]);
    }

    [Fact]
    public async Task CreateRestoreAsync_SendsSelectedFileIds()
    {
        using var handler = new StubHandler(request =>
            new HttpResponseMessage(HttpStatusCode.Created)
            {
                Content = new StringContent(
                    "{\"data\":{\"uuid\":\"restore-1\",\"status\":\"pending\"}}", Encoding.UTF8, "application/json"),
            });
        var client = CreateClient(handler);

        await client.CreateRestoreAsync("snap-1", "alternate", "C:\\Restore", false, CancellationToken.None, [7, 8]);

        Assert.Contains("file_ids", handler.LastBody);
    }

    [Fact]
    public async Task GetSnapshotFilesAsync_ReadsChunkReferences()
    {
        using var handler = new StubHandler(_ => new HttpResponseMessage(HttpStatusCode.OK)
        {
            Content = new StringContent(
                "{\"data\":[{\"id\":7,\"path\":\"company/ledger.dat\",\"sha256\":\"abc\",\"size_bytes\":10,\"chunks\":[{\"sha256\":\"abc\",\"size\":10}]}]}",
                Encoding.UTF8, "application/json"),
        });
        var client = CreateClient(handler);

        var files = await client.GetSnapshotFilesAsync("snap-1", CancellationToken.None);

        Assert.Single(files);
        Assert.Equal("company/ledger.dat", files[0].Path);
        Assert.Equal(10, files[0].Chunks?[0].Size);
    }

    [Fact]
    public async Task GetConflictsAsync_AndResolveConflictAsync_UseFolderRoutes()
    {
        using var handler = new StubHandler(request => new HttpResponseMessage(HttpStatusCode.OK)
        {
            Content = new StringContent("{\"data\":[]}", Encoding.UTF8, "application/json"),
        });
        var client = CreateClient(handler);

        await client.GetConflictsAsync("folder-1", CancellationToken.None);
        var listPath = handler.LastPath;
        await client.ResolveConflictAsync("folder-1", "conflict-1", "keep_remote", CancellationToken.None);

        Assert.Equal("/api/v1/folders/folder-1/conflicts", listPath);
        Assert.Equal("/api/v1/folders/folder-1/conflicts/conflict-1/resolve", handler.LastPath);
        Assert.Contains("keep_remote", handler.LastBody);
    }

    [Fact]
    public async Task StartFolderSyncAsync_PostsLocalManifest()
    {
        using var handler = new StubHandler(_ => new HttpResponseMessage(HttpStatusCode.OK)
        {
            Content = new StringContent("{}", Encoding.UTF8, "application/json"),
        });
        var client = CreateClient(handler);
        var files = new object[] { new { path = "ledger.dat", sha256 = new string('a', 64), size = 10L, modified_at = "2026-01-01T00:00:00Z" } };

        await client.StartFolderSyncAsync("folder-1", files, CancellationToken.None);

        Assert.Equal("/api/v1/folders/folder-1/sync-runs", handler.LastPath);
        Assert.Contains("ledger.dat", handler.LastBody);
    }

    [Fact]
    public async Task DownloadChunkRangeAsync_ReadsPartialResponseRange()
    {
        using var handler = new StubHandler(request =>
        {
            Assert.Equal("bytes=4-", request.Headers.Range?.ToString());
            var response = new HttpResponseMessage(HttpStatusCode.PartialContent)
            {
                Content = new ByteArrayContent([5, 6]),
            };
            response.Content.Headers.ContentRange = new System.Net.Http.Headers.ContentRangeHeaderValue(4, 5, 6);
            return response;
        });
        var client = CreateClient(handler);

        var result = await client.DownloadChunkRangeAsync("snap-1", "abc", 4, CancellationToken.None);

        Assert.Equal(new byte[] { 5, 6 }, result.Bytes);
        Assert.Equal(6, result.Total);
        Assert.Equal(4, result.From);
        Assert.Equal(5, result.To);
    }

    private static FolderSyncApiClient CreateClient(HttpMessageHandler handler)
    {
        var options = Microsoft.Extensions.Options.Options.Create(new WorkerOptions { ApiBaseUrl = "https://api.example.test", UploadTimeoutSeconds = 5 });
        return new FolderSyncApiClient(new HttpClient(handler), options, NullLogger<FolderSyncApiClient>.Instance);
    }

    private sealed class StubHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        public string? LastPath { get; private set; }
        public string? LastBody { get; private set; }

        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            LastPath = request.RequestUri?.AbsolutePath;
            LastBody = request.Content?.ReadAsStringAsync().GetAwaiter().GetResult();
            return Task.FromResult(responder(request));
        }
    }
}
