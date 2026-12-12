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
            // File.Exists followed by Capture is a TOCTOU race. Observe the
            // file once and treat any disappearance or access failure as Missing.
            if (!TryCapture(path, out var before))
            {
                return StabilityResult.Missing;
            }

            await Task.Delay(sampleInterval, ct);

            if (!TryCapture(path, out var after))
            {
                return StabilityResult.Missing;
            }

            if (before == after)
            {
                return StabilityResult.Stable;
            }
        }

        return StabilityResult.Changed;
    }

    private bool TryCapture(string path, out FileFingerprint fingerprint)
    {
        try
        {
            if (!File.Exists(path))
            {
                fingerprint = new FileFingerprint(0, DateTimeOffset.MinValue);
                return false;
            }

            fingerprint = Capture(path);
            return true;
        }
        catch (Exception exception) when (exception is IOException or UnauthorizedAccessException)
        {
            fingerprint = new FileFingerprint(0, DateTimeOffset.MinValue);
            return false;
        }
    }
}
