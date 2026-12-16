using System.Security.Cryptography;
using System.Text;
using FolderSync.Core.Files;
using Xunit;
using ZstdSharp;

namespace FolderSync.Core.Tests.Files;

public class RestoreAssemblerTest
{
    [Fact]
    public async Task AssembleAsync_ReassemblesVerifiesAndBacksUpExistingFile()
    {
        using var root = new TempDirectory();
        var first = Encoding.UTF8.GetBytes("first chunk payload ");
        var second = Encoding.UTF8.GetBytes("second chunk payload");
        var plain = first.Concat(second).ToArray();
        var item = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(),
            plain.Length,
            new[] { MakeChunk(first), MakeChunk(second) });

        var destination = Path.Combine(root.Path, "company", "ledger.dat");
        Directory.CreateDirectory(Path.GetDirectoryName(destination)!);
        await File.WriteAllTextAsync(destination, "old data");

        var result = await new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None);

        Assert.Equal(plain, await File.ReadAllBytesAsync(destination));
        Assert.Equal(item.Sha256, result.Sha256);
        Assert.Equal(plain.Length, result.Size);
        Assert.Equal("old data", await File.ReadAllTextAsync(destination + ".foldersync-backup"));
        Assert.False(File.Exists(destination + ".foldersync-staging"));
    }

    [Fact]
    public async Task AssembleAsync_RejectsCorruptChunkWithoutReplacingDestination()
    {
        using var root = new TempDirectory();
        var plain = Encoding.UTF8.GetBytes("ledger payload");
        var destination = Path.Combine(root.Path, "company", "ledger.dat");
        Directory.CreateDirectory(Path.GetDirectoryName(destination)!);
        await File.WriteAllTextAsync(destination, "original");
        var item = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(),
            plain.Length,
            new[] { new RestoreChunk(new string('a', 64), plain.Length, Compress(plain)) });

        await Assert.ThrowsAsync<InvalidOperationException>(() =>
            new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None));

        Assert.Equal("original", await File.ReadAllTextAsync(destination));
        Assert.False(File.Exists(destination + ".foldersync-staging"));
    }

    [Fact]
    public async Task AssembleAsync_RejectsTraversalPath()
    {
        using var root = new TempDirectory();
        var item = new RestoreItem("../escape.dat", new string('a', 64), 0, []);

        await Assert.ThrowsAsync<InvalidOperationException>(() =>
            new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None));
    }

    [Fact]
    public async Task AssembleAsync_RejectsSymlinkEscapeInDestination()
    {
        using var root = new TempDirectory();
        using var outside = new TempDirectory();
        Directory.CreateSymbolicLink(Path.Combine(root.Path, "company"), outside.Path);
        var plain = Encoding.UTF8.GetBytes("payload");
        var item = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(),
            plain.Length,
            [MakeChunk(plain)]);

        await Assert.ThrowsAsync<InvalidOperationException>(() =>
            new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None));

        Assert.False(File.Exists(Path.Combine(outside.Path, "ledger.dat")));
    }

    [Fact]
    public async Task AssembleAsync_KeepsPreviousBackupWhenRestoringSameFileAgain()
    {
        using var root = new TempDirectory();
        var plain = Encoding.UTF8.GetBytes("current payload");
        var destination = Path.Combine(root.Path, "company", "ledger.dat");
        Directory.CreateDirectory(Path.GetDirectoryName(destination)!);
        await File.WriteAllTextAsync(destination, "original");

        // First restore replaces "original" and preserves it as a backup.
        var first = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(),
            plain.Length,
            new[] { MakeChunk(plain) });
        await new RestoreAssembler().AssembleAsync(first, root.Path, CancellationToken.None);
        Assert.Equal("original", await File.ReadAllTextAsync(destination + ".foldersync-backup"));

        // Second restore targets the same file; the previous backup must be kept.
        var updated = Encoding.UTF8.GetBytes("updated payload");
        var second = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(updated)).ToLowerInvariant(),
            updated.Length,
            new[] { MakeChunk(updated) });
        await new RestoreAssembler().AssembleAsync(second, root.Path, CancellationToken.None);

        Assert.Equal("original", await File.ReadAllTextAsync(destination + ".foldersync-backup"));
        Assert.Equal("updated payload", await File.ReadAllTextAsync(destination));
    }

    [Fact]
    public async Task AssembleAsync_WholeFileHashMismatchLeavesDestinationIntact()
    {
        using var root = new TempDirectory();
        var destination = Path.Combine(root.Path, "company", "ledger.dat");
        Directory.CreateDirectory(Path.GetDirectoryName(destination)!);
        await File.WriteAllTextAsync(destination, "original");

        var item = new RestoreItem(
            "company/ledger.dat",
            new string('f', 64), // does not match the actual content
            5,
            new[] { MakeChunk(Encoding.UTF8.GetBytes("hello")) });

        await Assert.ThrowsAsync<InvalidOperationException>(() =>
            new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None));

        Assert.Equal("original", await File.ReadAllTextAsync(destination));
        Assert.False(File.Exists(destination + ".foldersync-staging"));
    }

    [Fact]
    public async Task AssembleAsync_WholeFileSizeMismatchLeavesDestinationIntact()
    {
        using var root = new TempDirectory();
        var destination = Path.Combine(root.Path, "company", "ledger.dat");
        Directory.CreateDirectory(Path.GetDirectoryName(destination)!);
        await File.WriteAllTextAsync(destination, "original");

        var plain = Encoding.UTF8.GetBytes("payload");
        var item = new RestoreItem(
            "company/ledger.dat",
            Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(),
            999, // declared size does not match actual chunk size
            new[] { MakeChunk(plain) });

        await Assert.ThrowsAsync<InvalidOperationException>(() =>
            new RestoreAssembler().AssembleAsync(item, root.Path, CancellationToken.None));

        Assert.Equal("original", await File.ReadAllTextAsync(destination));
        Assert.False(File.Exists(destination + ".foldersync-staging"));
    }

    private static RestoreChunk MakeChunk(byte[] plain) =>
        new(Convert.ToHexString(SHA256.HashData(plain)).ToLowerInvariant(), plain.Length, Compress(plain));

    private static byte[] Compress(byte[] plain)
    {
        using var compressor = new Compressor(3);
        return compressor.Wrap(plain).ToArray();
    }

    private sealed class TempDirectory : IDisposable
    {
        public TempDirectory()
        {
            Path = System.IO.Path.Combine(System.IO.Path.GetTempPath(), $"restore-{Guid.NewGuid():N}");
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
