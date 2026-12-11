using System.Buffers.Binary;
using System.Text;
using System.Text.Json;
using FolderSync.Core.Ipc;
using FolderSync.Core.Options;
using FolderSync.Worker;
using Microsoft.Extensions.Logging.Abstractions;
using Microsoft.Extensions.Options;
using Xunit;

namespace FolderSync.Core.Tests.Ipc;

public class WorkerIpcServerProtocolTest
{
    [Fact]
    public async Task ReadAndHandleAsync_Ping_ReturnsRunning()
    {
        var server = CreateServer();
        using var stream = await FrameAsync("{\"command\":\"ping\",\"payload\":null}");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.True(response.Success);
        Assert.NotNull(response.Data);
        Assert.Equal("running", response.Data!.Value.GetProperty("status").GetString());
    }

    [Fact]
    public async Task ReadAndHandleAsync_InvalidJson_ReturnsControlledError()
    {
        var server = CreateServer();
        using var stream = await FrameAsync("this is not json");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Equal("Invalid JSON request.", response.Error);
    }

    [Fact]
    public async Task ReadAndHandleAsync_NullRequest_ReturnsControlledError()
    {
        var server = CreateServer();
        using var stream = await FrameAsync("null");

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Equal("The request was empty.", response.Error);
    }

    [Theory]
    [InlineData(0)]
    [InlineData(int.MaxValue)]
    public async Task ReadAndHandleAsync_InvalidFrameLength_ReturnsControlledError(int length)
    {
        var server = CreateServer();
        var header = new byte[IpcFraming.HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, length);
        using var stream = new MemoryStream(header);

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Contains("Invalid IPC message length", response.Error, StringComparison.Ordinal);
    }

    [Fact]
    public async Task ReadAndHandleAsync_DisconnectedClient_ReturnsControlledError()
    {
        var server = CreateServer();
        var header = new byte[IpcFraming.HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, 64);
        using var stream = new MemoryStream(header.Concat(Encoding.UTF8.GetBytes("{}")).ToArray());

        var response = await server.ReadAndHandleAsync(stream, CancellationToken.None);

        Assert.False(response.Success);
        Assert.Contains("disconnected", response.Error, StringComparison.OrdinalIgnoreCase);
    }

    private static WorkerIpcServer CreateServer()
    {
        return new WorkerIpcServer(
            null!,
            null!,
            Microsoft.Extensions.Options.Options.Create(new WorkerOptions()),
            NullLogger<WorkerIpcServer>.Instance);
    }

    private static async Task<MemoryStream> FrameAsync(string json)
    {
        var stream = new MemoryStream();
        await IpcFraming.WriteMessageAsync(stream, Encoding.UTF8.GetBytes(json), CancellationToken.None);
        stream.Position = 0;
        return stream;
    }
}
