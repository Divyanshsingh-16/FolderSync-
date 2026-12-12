namespace FolderSync.Core.Files;

/// <summary>
/// Cross-platform capture: validates the source and records a plain-folder
/// capture. Consistency truthfulness is enforced by the API, not by this class.
/// </summary>
public sealed class PlainFolderSourceCapture : ISourceCapture
{
    public string CaptureMethod => "plain_folder";

    public bool IsSupported => true;

    public Task<CaptureResult> CaptureAsync(string sourcePath, CancellationToken ct)
    {
        ct.ThrowIfCancellationRequested();
        var validated = PathValidator.NormalizeAndValidate(sourcePath);

        if (!Directory.Exists(validated) && !File.Exists(validated))
        {
            throw new DirectoryNotFoundException($"Source path does not exist: {validated}");
        }

        return Task.FromResult(new CaptureResult(validated, CaptureMethod, null));
    }

    public ValueTask DisposeAsync() => ValueTask.CompletedTask;
}
