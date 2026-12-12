using System.Net;
using System.Text;
using FolderSync.Core.Http;
using FolderSync.Core.Options;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;

namespace FolderSync.Core.Tests.Http;

public class FolderSyncApiClientAuthTest
{
    [Fact]
    public async Task LoginAsync_UsesTokenEndpointAndReadsBootstrapToken()
    {
        var handler = new RecordingHandler(request =>
        {
            var body = request.Content!.ReadAsStringAsync().GetAwaiter().GetResult();
            Assert.Contains("\"device_name\":\"test-device\"", body);
            Assert.Contains("\"email\":\"t@example.test\"", body);
            return Json("{\"token\":\"bootstrap-token\",\"user\":{\"id\":1,\"name\":\"Tester\",\"email\":\"t@example.test\"},\"expires_in_seconds\":600}");
        });

        var client = CreateClient(handler);
        var result = await client.LoginAsync("t@example.test", "not-a-real-password", "test-device", CancellationToken.None);

        Assert.Equal("/api/v1/auth/token", handler.Path);
        Assert.Equal(HttpMethod.Post, handler.Method);
        Assert.Equal("bootstrap-token", result.Token);
        Assert.Equal("Tester", result.User?.Name);
        Assert.Equal(600, result.ExpiresInSeconds);
    }

    [Fact]
    public async Task RegisterDeviceAsync_UsesBootstrapBearerAndReturnsDeviceToken()
    {
        var handler = new RecordingHandler(_ =>
            Json("{\"device\":{\"uuid\":\"device-uuid\",\"name\":\"test-device\"},\"token\":\"device-token\",\"abilities\":[\"backup:write\"],\"expires_in_seconds\":3600}"));

        var client = CreateClient(handler);
        client.SetToken("bootstrap-token");
        var result = await client.RegisterDeviceAsync(
            "test-device",
            new string('a', 64),
            "Windows 11",
            "10.0",
            null,
            CancellationToken.None);

        Assert.Equal("/api/v1/devices/register", handler.Path);
        Assert.Equal("Bearer bootstrap-token", handler.Authorization);
        Assert.Equal("device-token", result.Token);
        Assert.Equal("device-uuid", result.Device?.Uuid);
        Assert.Contains("machine_fingerprint_hash", handler.Body);
        Assert.DoesNotContain("password", handler.Body);
    }

    [Fact]
    public async Task LogoutAsync_PostsLogoutAndClearTokenRemovesHeader()
    {
        var handler = new RecordingHandler(_ => Json("{\"data\":[]}"));
        var client = CreateClient(handler);
        client.SetToken("device-token");

        await client.LogoutAsync(CancellationToken.None);
        Assert.Equal("/api/v1/auth/logout", handler.Path);
        Assert.Equal("Bearer device-token", handler.Authorization);

        client.ClearToken();
        await client.GetDevicesAsync(CancellationToken.None);
        Assert.Null(handler.Authorization);
    }

    [Fact]
    public async Task UploadChunkAsync_SendsHashHeadersAndDisposesResponse()
    {
        var content = new TrackingContent("{\"stored\":true}");
        var handler = new RecordingHandler(_ => new HttpResponseMessage(HttpStatusCode.OK) { Content = content });
        var client = CreateClient(handler);
        client.SetToken("device-token");
        var compressed = new byte[] { 1, 2, 3 };
        var hash = new string('a', 64);

        await client.UploadChunkAsync("job-uuid", hash, compressed, 17, CancellationToken.None);

        Assert.Equal(HttpMethod.Put, handler.Method);
        Assert.Equal("/api/v1/backup-jobs/job-uuid/chunks/" + hash, handler.Path);
        Assert.Equal("Bearer device-token", handler.Authorization);
        Assert.Equal("17", handler.ChunkPlainSize);
        Assert.Equal(hash, handler.ChunkPlainSha256);
        Assert.True(content.Disposed);
    }

    [Fact]
    public async Task UploadManifestAsync_PostsClientChunkManifest()
    {
        var handler = new RecordingHandler(_ => Json("{\"files\":[]}"));
        var client = CreateClient(handler);
        client.SetToken("device-token");
        var hash = new string('b', 64);
        var files = new[]
        {
            new FolderSync.Core.Models.ManifestFileDto(
                "company/ledger.dat", new string('c', 64), 10, "2026-01-01T00:00:00Z",
                new[] { new FolderSync.Core.Models.ManifestChunkDto(hash, 10) }),
        };

        await client.UploadManifestAsync("job-uuid", files, CancellationToken.None);

        Assert.Equal(HttpMethod.Post, handler.Method);
        Assert.Equal("/api/v1/backup-jobs/job-uuid/manifest", handler.Path);
        Assert.Contains("\"path\":\"company/ledger.dat\"", handler.Body);
        Assert.Contains("\"modified_at\":\"2026-01-01T00:00:00Z\"", handler.Body);
        Assert.Contains(hash, handler.Body);
    }

    [Fact]
    public async Task ReadAsync_DisposesSuccessfulResponse()
    {
        var content = new TrackingContent("{\"data\":{\"uuid\":\"job-uuid\"},\"limits\":{\"max_chunk_bytes\":1048576}}");
        var handler = new RecordingHandler(_ => new HttpResponseMessage(HttpStatusCode.OK) { Content = content });
        var client = CreateClient(handler);

        var job = await client.GetJobAsync("job-uuid", CancellationToken.None);

        Assert.Equal("job-uuid", job.Data?.Uuid);
        Assert.Equal(1048576, job.Limits?.MaxChunkBytes);
        Assert.True(content.Disposed);
    }

    [Fact]
    public async Task CheckMissingChunksAsync_BatchesAtMostFiveHundredHashes()
    {
        var requests = 0;
        var handler = new RecordingHandler(_ =>
        {
            requests++;
            return Json("{\"missing\":[]}");
        });
        var client = CreateClient(handler);
        var hashes = Enumerable.Range(0, 1201).Select(index => index.ToString("x64")).ToList();

        var missing = await client.CheckMissingChunksAsync("job-uuid", hashes, CancellationToken.None);

        Assert.Equal(3, requests);
        Assert.Empty(missing);
    }

    private static HttpResponseMessage Json(string json) => new(HttpStatusCode.OK)
    {
        Content = new StringContent(json, Encoding.UTF8, "application/json"),
    };

    private static FolderSyncApiClient CreateClient(HttpMessageHandler handler)
    {
        var options = Microsoft.Extensions.Options.Options.Create(new WorkerOptions
        {
            ApiBaseUrl = "https://api.example.test",
            UploadTimeoutSeconds = 5,
        });
        return new FolderSyncApiClient(new HttpClient(handler), options, NullLogger<FolderSyncApiClient>.Instance);
    }

    private sealed class RecordingHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        public string? Path { get; private set; }
        public HttpMethod? Method { get; private set; }
        public string? Body { get; private set; }
        public string? Authorization { get; private set; }
        public string? LastAuthorization { get; private set; }
        public string? ChunkPlainSize { get; private set; }
        public string? ChunkPlainSha256 { get; private set; }

        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            Path = request.RequestUri?.AbsolutePath;
            Method = request.Method;
            Body = request.Content?.ReadAsStringAsync().GetAwaiter().GetResult();
            Authorization = request.Headers.Authorization?.ToString();
            LastAuthorization = Authorization;
            ChunkPlainSize = ReadHeader(request, "X-Chunk-Plain-Size");
            ChunkPlainSha256 = ReadHeader(request, "X-Chunk-Plain-Sha256");
            return Task.FromResult(responder(request));
        }

        private static string? ReadHeader(HttpRequestMessage request, string name) =>
            request.Headers.TryGetValues(name, out var values) ? string.Join(",", values) : null;
    }

    private sealed class TrackingContent(string json) : StringContent(json, Encoding.UTF8, "application/json")
    {
        public bool Disposed { get; private set; }

        protected override void Dispose(bool disposing)
        {
            if (disposing)
            {
                Disposed = true;
            }

            base.Dispose(disposing);
        }
    }
}
