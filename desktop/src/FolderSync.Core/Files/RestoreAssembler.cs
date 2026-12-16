using System.Security.Cryptography;
using ZstdSharp;

namespace FolderSync.Core.Files;

public sealed record RestoreChunk(string Sha256, int PlainSize, byte[] Compressed);

public sealed record RestoreItem(
    string Path,
    string Sha256,
    long Size,
    IReadOnlyList<RestoreChunk> Chunks);

public sealed record RestoreResult(string Destination, string Sha256, long Size);

/// <summary>
/// Reassembles a manifest item from verified chunks into a staging file, then
/// replaces the destination atomically after backing up any existing file.
/// </summary>
public sealed class RestoreAssembler
{
    private static void EnsureNoSymlinkEscape(string root, string destinationDirectory)
    {
        var current = destinationDirectory;
        while (current.Length > root.Length && current.StartsWith(root, StringComparison.Ordinal))
        {
            if (Directory.Exists(current) && (File.GetAttributes(current) & FileAttributes.ReparsePoint) != 0)
            {
                throw new InvalidOperationException("The restore destination contains a symbolic link.");
            }

            var parent = Path.GetDirectoryName(current);
            if (parent is null || parent == current)
            {
                break;
            }

            current = parent;
        }
    }

    public async Task<RestoreResult> AssembleAsync(
        RestoreItem item,
        string targetRoot,
        CancellationToken ct)
    {
        ArgumentNullException.ThrowIfNull(item);

        if (!PathValidator.IsSafeRelativePath(item.Path))
        {
            throw new InvalidOperationException("The manifest path is not a safe relative path.");
        }

        var root = Path.GetFullPath(targetRoot);
        var relative = item.Path.Replace('/', Path.DirectorySeparatorChar);
        var destination = Path.GetFullPath(Path.Combine(root, relative));

        if (!destination.StartsWith(root + Path.DirectorySeparatorChar, StringComparison.Ordinal))
        {
            throw new InvalidOperationException("The manifest path escapes the restore target.");
        }

        var destinationDirectory = Path.GetDirectoryName(destination)!;
        EnsureNoSymlinkEscape(root, destinationDirectory);
        Directory.CreateDirectory(destinationDirectory);

        var staging = destination + ".foldersync-staging";
        var context = IncrementalHash.CreateHash(HashAlgorithmName.SHA256);
        long written = 0;

        try
        {
            await using (var output = new FileStream(
                staging, FileMode.Create, FileAccess.Write, FileShare.None, 81920, FileOptions.Asynchronous))
            {
                foreach (var chunk in item.Chunks)
                {
                    ct.ThrowIfCancellationRequested();

                    using var decompressor = new Decompressor();
                    var plain = decompressor.Unwrap(chunk.Compressed).ToArray();
                    var hash = Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant();

                    if (!string.Equals(hash, chunk.Sha256, StringComparison.OrdinalIgnoreCase))
                    {
                        throw new InvalidOperationException($"Chunk {chunk.Sha256} failed SHA-256 verification.");
                    }

                    if (plain.Length != chunk.PlainSize)
                    {
                        throw new InvalidOperationException($"Chunk {chunk.Sha256} has an unexpected size.");
                    }

                    await output.WriteAsync(plain, ct);
                    context.AppendData(plain);
                    written += plain.Length;
                }
            }

            var fileHash = Convert.ToHexString(context.GetHashAndReset()).ToLowerInvariant();

            if (!string.Equals(fileHash, item.Sha256, StringComparison.OrdinalIgnoreCase))
            {
                throw new InvalidOperationException("The restored file failed whole-file SHA-256 verification.");
            }

            if (written != item.Size)
            {
                throw new InvalidOperationException("The restored file size does not match its manifest.");
            }

            if (File.Exists(destination))
            {
                var backup = destination + ".foldersync-backup";
                var backupIndex = 0;
                while (File.Exists(backup))
                {
                    backupIndex++;
                    backup = $"{destination}.foldersync-backup.{backupIndex}";
                }

                File.Move(destination, backup);
            }

            File.Move(staging, destination, overwrite: true);
            return new RestoreResult(destination, fileHash, written);
        }
        finally
        {
            context.Dispose();
            if (File.Exists(staging))
            {
                File.Delete(staging);
            }
        }
    }
}
