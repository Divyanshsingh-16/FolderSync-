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
        var buffer = new byte[_chunkSize];

        int read;
        while ((read = stream.Read(buffer, 0, buffer.Length)) > 0)
        {
            ct.ThrowIfCancellationRequested();

            var plain = buffer.AsSpan(0, read).ToArray();
            var sha256 = Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant();
            using var compressor = new Compressor(3);
            var compressed = compressor.Wrap(plain).ToArray();

            yield return new FileChunk(sha256, read, compressed);
        }
    }
}
