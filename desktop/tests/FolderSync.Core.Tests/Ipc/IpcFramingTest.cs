using System.Buffers.Binary;
using FolderSync.Core.Ipc;
using Xunit;

namespace FolderSync.Core.Tests.Ipc;

public class IpcFramingTest
{
    [Fact]
    public async Task WriteThenRead_RoundTripsPayload()
    {
        var payload = "{\"command\":\"ping\",\"payload\":null}"u8.ToArray();
        using var stream = new MemoryStream();

        await IpcFraming.WriteMessageAsync(stream, payload, CancellationToken.None);
        stream.Position = 0;
        var result = await IpcFraming.ReadMessageAsync(stream, CancellationToken.None);

        Assert.Equal(payload, result);
    }

    [Fact]
    public async Task ReadMessageAsync_HandlesFragmentedWrites()
    {
        var payload = "fragmented-message"u8.ToArray();
        var header = new byte[IpcFraming.HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, payload.Length);
        using var stream = new MemoryStream();
        await stream.WriteAsync(header.AsMemory(0, 2));
        await stream.WriteAsync(header.AsMemory(2, 2));
        await stream.WriteAsync(payload.AsMemory(0, 5));
        await stream.WriteAsync(payload.AsMemory(5));
        stream.Position = 0;

        var result = await IpcFraming.ReadMessageAsync(stream, CancellationToken.None);

        Assert.Equal(payload, result);
    }

    [Theory]
    [InlineData(0)]
    [InlineData(-1)]
    [InlineData(IpcFraming.MaxMessageSize + 1)]
    public async Task ReadMessageAsync_RejectsInvalidLength(int length)
    {
        var header = new byte[IpcFraming.HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, length);
        using var stream = new MemoryStream(header);

        await Assert.ThrowsAsync<InvalidDataException>(
            () => IpcFraming.ReadMessageAsync(stream, CancellationToken.None));
    }

    [Fact]
    public async Task ReadMessageAsync_ThrowsWhenPeerDisconnectsMidMessage()
    {
        var header = new byte[IpcFraming.HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, 32);
        using var stream = new MemoryStream(header.Concat("short"u8.ToArray()).ToArray());

        await Assert.ThrowsAsync<EndOfStreamException>(
            () => IpcFraming.ReadMessageAsync(stream, CancellationToken.None));
    }

    [Fact]
    public async Task WriteMessageAsync_RejectsEmptyAndOversizedPayloads()
    {
        using var stream = new MemoryStream();

        await Assert.ThrowsAsync<ArgumentException>(
            () => IpcFraming.WriteMessageAsync(stream, [], CancellationToken.None));
        await Assert.ThrowsAsync<InvalidDataException>(
            () => IpcFraming.WriteMessageAsync(stream, new byte[IpcFraming.MaxMessageSize + 1], CancellationToken.None));
        Assert.Equal(0, stream.Length);
    }
}
