using System.IO.Pipes;
using System.Text.Json;
using FolderSync.Core.Ipc;
using Xunit;

namespace FolderSync.Core.Tests.Ipc;

public class IpcClientTest
{
    [Fact]
    public async Task SendAsync_CompletesMultipleSequentialFramedRequests()
    {
        var pipeName = $"foldersync-client-test-{Guid.NewGuid():N}";
        using var timeout = new CancellationTokenSource(TimeSpan.FromSeconds(15));
        var commands = new[] { IpcCommands.Ping, IpcCommands.GetStatus };

        var server = Task.Run(async () =>
        {
            foreach (var expected in commands)
            {
                await using var stream = new NamedPipeServerStream(
                    pipeName,
                    PipeDirection.InOut,
                    1,
                    PipeTransmissionMode.Byte,
                    PipeOptions.Asynchronous);
                await stream.WaitForConnectionAsync(timeout.Token);

                var payload = await IpcFraming.ReadMessageAsync(stream, timeout.Token);
                var request = JsonSerializer.Deserialize<IpcRequest>(payload);
                Assert.Equal(expected, request?.Command);

                var response = IpcResponse.Ok(
                    JsonSerializer.SerializeToElement(new { command = request!.Command }, JsonOptions));
                var responsePayload = JsonSerializer.SerializeToUtf8Bytes(response, JsonOptions);
                await IpcFraming.WriteMessageAsync(stream, responsePayload, timeout.Token);
            }
        }, timeout.Token);

        var client = new IpcClient(pipeName);
        foreach (var command in commands)
        {
            var response = await client.SendAsync(new IpcRequest(command, null), timeout.Token);
            Assert.True(response.Success);
            Assert.Equal(command, response.Data!.Value.GetProperty("command").GetString());
        }

        await server;
    }

    private static readonly JsonSerializerOptions JsonOptions = new(JsonSerializerDefaults.Web);
}
