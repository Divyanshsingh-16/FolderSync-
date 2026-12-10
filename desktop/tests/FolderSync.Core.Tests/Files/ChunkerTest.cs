using System.Security.Cryptography;
using System.Text;
using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class ChunkerTest
{
    [Fact]
    public void Chunk_ProducesStableHashesAndPreservesContentOrder()
    {
        var first = Encoding.UTF8.GetBytes("first chunk payload ");
        var second = Encoding.UTF8.GetBytes("second chunk payload");
        var path = Path.GetTempFileName();
        try
        {
            File.WriteAllBytes(path, first.Concat(second).ToArray());
            var chunker = new Chunker(first.Length);

            var chunks = chunker.Chunk(path, CancellationToken.None).ToList();

            Assert.Equal(2, chunks.Count);
            Assert.Equal(Convert.ToHexString(SHA256.HashData(first)).ToLowerInvariant(), chunks[0].Sha256);
            Assert.Equal(Convert.ToHexString(SHA256.HashData(second)).ToLowerInvariant(), chunks[1].Sha256);
            Assert.All(chunks, chunk => Assert.NotEmpty(chunk.Compressed));
        }
        finally
        {
            File.Delete(path);
        }
    }
}
