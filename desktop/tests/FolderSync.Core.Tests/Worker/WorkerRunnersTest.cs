using System.Net;
using System.Security.Cryptography;
using System.Text;
using FolderSync.Core.Http;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Worker;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;
using ZstdSharp;

namespace FolderSync.Core.Tests.Worker;

public class WorkerRunnersTest
{
    [Fact]
    public async Task FolderSyncRunner_PostsLocalManifestForSyncFolders()
    {
        using var source = new TempDirectory();
        await File.WriteAllTextAsync(Path.Combine(source.Path, "ledger.dat"), "ledger payload");
        string? postedBody = null;

        var handler = new DispatchHandler(request =>
        {
            if (request.RequestUri?.AbsolutePath == "/api/v1/folders")
            {
                return Json(System.Text.Json.JsonSerializer.Serialize(new
                {
                    data = new[]
    {
        new
        {
            uuid = "folder-1",
            name = "Sync",
            path = source.Path,
            mode = "sync"
        }
    }
                }));
            }

            if (request.RequestUri?.AbsolutePath == "/api/v1/folders/folder-1/sync-runs")
            {
                postedBody = request.Content?.ReadAsStringAsync().GetAwaiter().GetResult();
                return new HttpResponseMessage(HttpStatusCode.Created) { Content = new StringContent("{}", Encoding.UTF8, "application/json") };
            }

            return new HttpResponseMessage(HttpStatusCode.NotFound);
        });
        var api = CreateClient(handler);
        using var database = new LocalDatabase(Path.Combine(source.Path, "state.db"));
        var runner = new FolderSyncRunner(database, new WorkerOptions(), NullLogger<FolderSyncRunner>.Instance);

        await runner.RunDueAsync(api, CancellationToken.None);

        Assert.NotNull(postedBody);
        Assert.Contains("ledger.dat", postedBody);
        Assert.Contains("sha256", postedBody);
    }

    [Fact]
    public async Task RestoreRunner_DownloadsReassemblesAndCompletes()
    {
        using var target = new TempDirectory();
        var plain = Encoding.UTF8.GetBytes("restored ledger payload");
        var hash = Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant();
        using var compressor = new Compressor(3);
        var compressed = compressor.Wrap(plain).ToArray();
        var calls = new List<string>();

        var handler = new DispatchHandler(request =>
        {
            var path = request.RequestUri?.AbsolutePath ?? string.Empty;
            calls.Add(path);

            if (path == "/api/v1/tally/restores")
            {
                return Json(System.Text.Json.JsonSerializer.Serialize(new
                {
                    data = new[]
     {
        new
        {
            uuid = "restore-1",
            snapshot_uuid = "snap-1",
            target_path = target.Path,
            status = "pending",
            file_ids = (object?)null
        }
    }
                }));
            }
            if (path == "/api/v1/snapshots/snap-1/files")
            {
                return Json($$"""{"data":[{"id":7,"path":"ledger.dat","sha256":"{{hash}}","size_bytes":{{plain.Length}},"chunks":[{"sha256":"{{hash}}","size":{{plain.Length}}}]}]}""");
            }
            if (path == "/api/v1/snapshots/snap-1/chunks/" + hash)
            {
                return new HttpResponseMessage(HttpStatusCode.OK) { Content = new ByteArrayContent(compressed) };
            }
            if (path.Contains("/begin") || path.Contains("/complete") || path.Contains("/fail"))
            {
                return new HttpResponseMessage(HttpStatusCode.OK) { Content = new StringContent("{}", Encoding.UTF8, "application/json") };
            }

            return new HttpResponseMessage(HttpStatusCode.NotFound);
        });

        var api = CreateClient(handler);
        using var database = new LocalDatabase(Path.Combine(target.Path, "state.db"));
        var runner = new RestoreRunner(database, new WorkerOptions(), NullLogger<RestoreRunner>.Instance);

        await runner.RunPendingAsync(api, CancellationToken.None);

        Assert.Equal(plain, await File.ReadAllBytesAsync(Path.Combine(target.Path, "ledger.dat")));
        Assert.Contains("/api/v1/tally/restores/restore-1/complete", calls);
        Assert.DoesNotContain(calls, call => call.Contains("/fail"));
    }

    [Fact]
    public async Task RestoreRunner_ResumesFromPersistedPartialFile()
    {
        using var target = new TempDirectory();
        var plain = Encoding.UTF8.GetBytes("abcdef");
        var hash = Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant();
        using var compressor = new Compressor(3);
        var compressed = compressor.Wrap(plain).ToArray();
        var partial = compressed[..3];
        var staging = Path.Combine(Path.GetTempPath(), $"foldersync-restore-restore-1-{hash}.part");
        await File.WriteAllBytesAsync(staging, partial);
        var requestedRange = string.Empty;

        var handler = new DispatchHandler(request =>
        {
            var path = request.RequestUri?.AbsolutePath ?? string.Empty;
            if (path == "/api/v1/tally/restores")
            {
                return Json(System.Text.Json.JsonSerializer.Serialize(new
                {
                    data = new[]
     {
        new
        {
            uuid = "restore-1",
            snapshot_uuid = "snap-1",
            target_path = target.Path,
            status = "pending",
            file_ids = (object?)null
        }
    }
                }));
            }
            if (path == "/api/v1/snapshots/snap-1/files")
            {
                return Json($$"""{"data":[{"id":7,"path":"ledger.dat","sha256":"{{hash}}","size_bytes":6,"chunks":[{"sha256":"{{hash}}","size":6}]}]}""");
            }
            if (path == "/api/v1/snapshots/snap-1/chunks/" + hash)
            {
                requestedRange = request.Headers.Range?.ToString() ?? string.Empty;
                var response = new HttpResponseMessage(HttpStatusCode.PartialContent)
                {
                    Content = new ByteArrayContent(compressed[3..]),
                };
                response.Content.Headers.ContentRange = new System.Net.Http.Headers.ContentRangeHeaderValue(3, compressed.Length - 1, compressed.Length);
                return response;
            }
            if (path.Contains("/begin") || path.Contains("/complete"))
            {
                return new HttpResponseMessage(HttpStatusCode.OK) { Content = new StringContent("{}", Encoding.UTF8, "application/json") };
            }

            return new HttpResponseMessage(HttpStatusCode.NotFound);
        });

        using var database = new LocalDatabase(Path.Combine(target.Path, "state.db"));
        database.SetDownloadOffset("restore-1", hash, partial.Length, compressed.Length);
        var api = CreateClient(handler);
        var runner = new RestoreRunner(database, new WorkerOptions(), NullLogger<RestoreRunner>.Instance);

        await runner.RunPendingAsync(api, CancellationToken.None);

        Assert.Equal("bytes=3-", requestedRange);
        Assert.Equal(plain, await File.ReadAllBytesAsync(Path.Combine(target.Path, "ledger.dat")));
        Assert.False(File.Exists(staging));
    }

    private static FolderSyncApiClient CreateClient(HttpMessageHandler handler)
    {
        var options = Microsoft.Extensions.Options.Options.Create(new WorkerOptions { ApiBaseUrl = "https://api.example.test", UploadTimeoutSeconds = 5 });
        return new FolderSyncApiClient(new HttpClient(handler), options, NullLogger<FolderSyncApiClient>.Instance);
    }

    private static HttpResponseMessage Json(string body) =>
        new(HttpStatusCode.OK) { Content = new StringContent(body, Encoding.UTF8, "application/json") };

    private sealed class DispatchHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken) =>
            Task.FromResult(responder(request));
    }

    private sealed class TempDirectory : IDisposable
    {
        public TempDirectory()
        {
            Path = System.IO.Path.Combine(System.IO.Path.GetTempPath(), $"runner-{Guid.NewGuid():N}");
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
