using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class FileStabilityDetectorTest
{
    [Fact]
    public async Task WaitUntilStableAsync_ReturnsStableForUnchangedFile()
    {
        var path = Path.GetTempFileName();
        try
        {
            await File.WriteAllTextAsync(path, "unchanged tally data");
            var detector = new FileStabilityDetector();

            var result = await detector.WaitUntilStableAsync(path, TimeSpan.FromMilliseconds(20), CancellationToken.None);

            Assert.Equal(StabilityResult.Stable, result);
        }
        finally
        {
            File.Delete(path);
        }
    }

    [Fact]
    public async Task WaitUntilStableAsync_ReturnsChangedForActivelyModifiedFile()
    {
        var path = Path.GetTempFileName();
        try
        {
            await File.WriteAllTextAsync(path, "initial");
            var detector = new FileStabilityDetector();
            var writer = Task.Run(async () =>
            {
                for (var index = 0; index < 6; index++)
                {
                    await Task.Delay(15);
                    await File.AppendAllTextAsync(path, "more data");
                }
            });

            var result = await detector.WaitUntilStableAsync(path, TimeSpan.FromMilliseconds(20), CancellationToken.None);
            await writer;

            Assert.Equal(StabilityResult.Changed, result);
        }
        finally
        {
            File.Delete(path);
        }
    }

    [Fact]
    public async Task WaitUntilStableAsync_ReturnsMissingForDeletedFile()
    {
        var detector = new FileStabilityDetector();
        var path = Path.Combine(Path.GetTempPath(), $"missing-{Guid.NewGuid():N}.dat");

        var result = await detector.WaitUntilStableAsync(path, TimeSpan.FromMilliseconds(20), CancellationToken.None);

        Assert.Equal(StabilityResult.Missing, result);
    }
}
