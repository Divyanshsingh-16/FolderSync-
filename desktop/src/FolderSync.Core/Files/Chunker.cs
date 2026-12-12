using System.Security.Cryptography;
using ZstdSharp;

namespace FolderSync.Core.Files;

public sealed record FileChunk(string Sha256, int PlainSize, byte[] Compressed);

/// <summary>
/// Fixed-size content chunker with SHA-256 per chunk and zstd compression,
/// matching the Laravel storage engine's chunk contract.
/// </summary>
public sealed class Chunker
{
    private readonly int _chunkSize;

    public Chunker(int chunkSize = 1024 * 1024)
    {
        if (chunkSize <= 0)
        {
            throw new ArgumentOutOfRangeException(nameof(chunkSize));
        }
        _chunkSize = chunkSize;
    }

    public IEnumerable<FileChunk> Chunk(string path, CancellationToken ct)
    {
        using var stream = File.OpenRead(path);
        foreach (var chunk in Chunk(stream, ct))
        {
            yield return chunk;
        }
    }

    /// <summary>
    /// Reads exactly up to <see cref="_chunkSize"/> plaintext bytes per chunk.
    /// Stream.Read is allowed to return fewer bytes than requested, so a single
    /// call cannot define a fixed-size chunk boundary.
    /// </summary>
    public IEnumerable<FileChunk> Chunk(Stream stream, CancellationToken ct)
    {
        var buffer = new byte[_chunkSize];

        while (true)
        {
            var filled = 0;
            while (filled < buffer.Length)
            {
                var read = stream.Read(buffer, filled, buffer.Length - filled);
                if (read == 0)
                {
                    break;
                }

                filled += read;
            }

            if (filled == 0)
            {
                yield break;
            }

            ct.ThrowIfCancellationRequested();

            var plain = buffer.AsSpan(0, filled).ToArray();
            var sha256 = Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant();
            using var compressor = new Compressor(3);
            var compressed = compressor.Wrap(plain).ToArray();

            yield return new FileChunk(sha256, filled, compressed);
        }
    }
}
