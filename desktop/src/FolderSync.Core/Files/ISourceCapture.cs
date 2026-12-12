namespace FolderSync.Core.Files;

public sealed record CaptureResult(string SourcePath, string CaptureMethod, string? SnapshotId);

/// <summary>
/// Abstraction over the mechanism used to obtain a consistent view of a backup
/// source. Implementations must always clean up temporary snapshots.
/// </summary>
public interface ISourceCapture : IAsyncDisposable
{
    string CaptureMethod { get; }

    bool IsSupported { get; }

    Task<CaptureResult> CaptureAsync(string sourcePath, CancellationToken ct);
}
