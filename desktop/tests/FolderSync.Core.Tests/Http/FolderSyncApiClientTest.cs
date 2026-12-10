using System.Net;
using System.Text;
using FolderSync.Core.Http;
using FolderSync.Core.Options;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;

namespace FolderSync.Core.Tests.Http;

public class FolderSyncApiClientTest
{
    [Fact]
    public async Task ThrowsApiExceptionWithServerErrorCode()
    {
        using var handler = new StubHandler(_ => new HttpResponseMessage(HttpStatusCode.UnprocessableEntity)
        {
            Content = new StringContent(
                "{\"code\":\"subscription_inactive\",\"title\":\"Subscription inactive\"}",
                Encoding.UTF8,
                "application/json"),
        });
        var client = CreateClient(handler);

        var exception = await Assert.ThrowsAsync<ApiException>(() => client.GetSubscriptionAsync(CancellationToken.None));

        Assert.Equal("subscription_inactive", exception.Code);
        Assert.Equal(422, exception.StatusCode);
        Assert.False(exception.IsTransient);
    }

    [Fact]
    public async Task ReadsSubscriptionQuotaFromSnakeCaseResponse()
    {
        using var handler = new StubHandler(_ => new HttpResponseMessage(HttpStatusCode.OK)
        {
            Content = new StringContent(
                "{\"data\":{\"status\":\"active\",\"plan\":{\"storage_bytes\":5000,\"max_devices\":3},\"usage\":{\"used_bytes\":1200,\"snapshot_count\":4}}}",
                Encoding.UTF8,
                "application/json"),
        });
        var client = CreateClient(handler);

        var subscription = await client.GetSubscriptionAsync(CancellationToken.None);

        Assert.NotNull(subscription);
        Assert.True(subscription.AllowsBackups);
        Assert.Equal(5000, subscription.StorageQuotaBytes);
        Assert.Equal(1200, subscription.UsedBytes);
    }

    [Fact]
    public async Task MarksServerErrorsAsTransientForRetry()
    {
        using var handler = new StubHandler(_ => new HttpResponseMessage(HttpStatusCode.ServiceUnavailable)
        {
            Content = new StringContent("{\"code\":\"maintenance\"}", Encoding.UTF8, "application/json"),
        });
        var client = CreateClient(handler);

        var exception = await Assert.ThrowsAsync<ApiException>(() => client.GetSubscriptionAsync(CancellationToken.None));

        Assert.Equal(503, exception.StatusCode);
        Assert.True(exception.IsTransient);
    }

    private static FolderSyncApiClient CreateClient(HttpMessageHandler handler)
    {
        var options = Microsoft.Extensions.Options.Options.Create(new WorkerOptions
        {
            ApiBaseUrl = "https://api.example.test",
            UploadTimeoutSeconds = 5,
        });
        return new FolderSyncApiClient(new HttpClient(handler), options, NullLogger<FolderSyncApiClient>.Instance);
    }

    private sealed class StubHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            return Task.FromResult(responder(request));
        }
    }
}
