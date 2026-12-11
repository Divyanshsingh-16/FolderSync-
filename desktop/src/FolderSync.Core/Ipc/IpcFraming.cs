using System.Buffers.Binary;
using System.IO;

namespace FolderSync.Core.Ipc;

/// <summary>
/// Length-prefixed framing for named-pipe JSON messages. The four-byte header
/// is big-endian so client and server agree independent of machine endianness.
/// </summary>
public static class IpcFraming
{
    public const int HeaderSize = 4;
    public const int MaxMessageSize = 1024 * 1024;

    public static async Task WriteMessageAsync(Stream stream, byte[] payload, CancellationToken ct)
    {
        ArgumentNullException.ThrowIfNull(stream);
        ArgumentNullException.ThrowIfNull(payload);

        if (payload.Length == 0)
        {
            throw new ArgumentException("An IPC message cannot be empty.", nameof(payload));
        }

        if (payload.Length > MaxMessageSize)
        {
            throw new InvalidDataException($"IPC message exceeds the {MaxMessageSize} byte limit.");
        }

        var header = new byte[HeaderSize];
        BinaryPrimitives.WriteInt32BigEndian(header, payload.Length);
        await stream.WriteAsync(header, ct);
        await stream.WriteAsync(payload, ct);
        await stream.FlushAsync(ct);
    }

    public static async Task<byte[]> ReadMessageAsync(Stream stream, CancellationToken ct)
    {
        ArgumentNullException.ThrowIfNull(stream);

        var header = new byte[HeaderSize];
        await ReadExactlyAsync(stream, header, ct);

        var length = BinaryPrimitives.ReadInt32BigEndian(header);
        if (length <= 0 || length > MaxMessageSize)
        {
            throw new InvalidDataException($"Invalid IPC message length: {length}.");
        }

        var payload = new byte[length];
        await ReadExactlyAsync(stream, payload, ct);
        return payload;
    }

    private static async Task ReadExactlyAsync(Stream stream, byte[] buffer, CancellationToken ct)
    {
        var offset = 0;
        while (offset < buffer.Length)
        {
            var read = await stream.ReadAsync(buffer.AsMemory(offset, buffer.Length - offset), ct);
            if (read == 0)
            {
                throw new EndOfStreamException("The IPC peer disconnected before the message was complete.");
            }

            offset += read;
        }
    }
}

public static class IpcTimeouts
{
    public static readonly TimeSpan Connect = TimeSpan.FromSeconds(5);
    public static readonly TimeSpan Request = TimeSpan.FromSeconds(10);
    public static readonly TimeSpan ErrorResponse = TimeSpan.FromSeconds(2);
}
