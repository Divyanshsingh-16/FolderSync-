using System.Security.Cryptography;
using System.Text;
using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class ChunkerTest
{
    [Fact]
    public void Chunk_FillsFixedSizeChunksWhenStreamReturnsShortReads()
    {
        var first = Encoding.UTF8.GetBytes(new string('a', 64));
        var second = Encoding.UTF8.GetBytes(new string('b', 64));
        using var stream = new ShortReadStream(first.Concat(second).ToArray(), 7);

        var chunks = new Chunker(64).Chunk(stream, CancellationToken.None).ToList();

        Assert.Equal(2, chunks.Count);
        Assert.Equal(64, chunks[0].PlainSize);
        Assert.Equal(64, chunks[1].PlainSize);
        Assert.Equal(Convert.ToHexString(SHA256.HashData(first)).ToLowerInvariant(), chunks[0].Sha256);
        Assert.Equal(Convert.ToHexString(SHA256.HashData(second)).ToLowerInvariant(), chunks[1].Sha256);
    }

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

    private sealed class ShortReadStream(byte[] bytes, int maxPerRead) : Stream
    {
        private int _position;

        public override bool CanRead => true;
        public override bool CanSeek => false;
        public override bool CanWrite => false;
        public override long Length => bytes.Length;
        public override long Position { get => _position; set => throw new NotSupportedException(); }

        public override int Read(byte[] buffer, int offset, int count)
        {
            var available = Math.Min(Math.Min(count, maxPerRead), bytes.Length - _position);
            if (available <= 0)
            {
                return 0;
            }

            Array.Copy(bytes, _position, buffer, offset, available);
            _position += available;
            return available;
        }

        public override void Flush() { }
        public override long Seek(long offset, SeekOrigin origin) => throw new NotSupportedException();
        public override void SetLength(long value) => throw new NotSupportedException();
        public override void Write(byte[] buffer, int offset, int count) => throw new NotSupportedException();
    }
}
