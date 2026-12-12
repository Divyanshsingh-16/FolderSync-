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

            var result = await DetectWithContinuousWriterAsync(path, TimeSpan.FromMilliseconds(150));

            Assert.Equal(StabilityResult.Changed, result);
        }
        finally
        {
            File.Delete(path);
        }
    }

    [Fact]
    public async Task WaitUntilStableAsync_ReturnsChangedWhenModifiedDuringSampleWindow()
    {
        var path = Path.GetTempFileName();
        try
        {
            await File.WriteAllTextAsync(path, "initial");

            var result = await DetectWithContinuousWriterAsync(path, TimeSpan.FromMilliseconds(100));

            Assert.Equal(StabilityResult.Changed, result);
        }
        finally
        {
            File.Delete(path);
        }
    }

    private static async Task<StabilityResult> DetectWithContinuousWriterAsync(string path, TimeSpan sampleInterval)
    {
        var detector = new FileStabilityDetector();
        using var stop = new CancellationTokenSource();
        var writer = new Thread(() =>
        {
            while (!stop.IsCancellationRequested)
            {
                File.AppendAllText(path, "more data");
                Thread.Sleep(5);
            }
        })
        {
            IsBackground = true,
        };

        writer.Start();
        try
        {
            SpinWait.SpinUntil(() => new FileInfo(path).Length > 7, TimeSpan.FromSeconds(5));
            return await detector.WaitUntilStableAsync(path, sampleInterval, CancellationToken.None);
        }
        finally
        {
            stop.Cancel();
            writer.Join();
        }
    }

    [Fact]
    public async Task WaitUntilStableAsync_ReturnsMissingWhenFileDisappearsDuringSampling()
    {
        var path = Path.GetTempFileName();
        try
        {
            await File.WriteAllTextAsync(path, "tally data");
            var detector = new FileStabilityDetector();
            _ = Task.Run(async () =>
            {
                await Task.Delay(50);
                File.Delete(path);
            });

            var result = await detector.WaitUntilStableAsync(path, TimeSpan.FromMilliseconds(300), CancellationToken.None);

            Assert.Equal(StabilityResult.Missing, result);
        }
        finally
        {
            if (File.Exists(path))
            {
                File.Delete(path);
            }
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
