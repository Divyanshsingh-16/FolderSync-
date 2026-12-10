namespace FolderSync.Core.Files;

public sealed record FileFingerprint(long Length, DateTimeOffset LastWriteUtc);

public enum StabilityResult
{
    Stable,
    Changed,
    Missing,
}

/// <summary>
/// A FileSystemWatcher is only a hint. A file is considered stable only when
/// two fingerprints taken apart in time are identical. A single change is
/// retried once before the run is rejected.
/// </summary>
public sealed class FileStabilityDetector
{
    public FileFingerprint Capture(string path)
    {
        var info = new FileInfo(path);
        return new FileFingerprint(info.Length, new DateTimeOffset(info.LastWriteTimeUtc, TimeSpan.Zero));
    }

    public async Task<StabilityResult> WaitUntilStableAsync(
        string path,
        TimeSpan sampleInterval,
        CancellationToken ct)
    {
        for (var attempt = 0; attempt < 2; attempt++)
        {
            if (!File.Exists(path))
            {
                return StabilityResult.Missing;
            }

            var before = Capture(path);
            await Task.Delay(sampleInterval, ct);

            if (!File.Exists(path))
            {
                return StabilityResult.Missing;
            }

            var after = Capture(path);

            if (before == after)
            {
                return StabilityResult.Stable;
            }
        }

        return StabilityResult.Changed;
    }
}
