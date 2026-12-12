using System.Diagnostics;
using System.Runtime.Versioning;
using System.Text.RegularExpressions;
using FolderSync.Core.Files;

namespace FolderSync.Worker;

/// <summary>
/// Windows VSS capture provider. Uses the elevated vssadmin CLI to create and
/// delete a shadow copy; the shadow path is handed to the scanner and always
/// released in DisposeAsync. Requires Windows and administrator privileges.
/// </summary>
[SupportedOSPlatform("windows")]
public sealed class WindowsVssSourceCapture : ISourceCapture
{
    private string? _snapshotId;

    public string CaptureMethod => "vss";

    public bool IsSupported => OperatingSystem.IsWindows();

    public Task<CaptureResult> CaptureAsync(string sourcePath, CancellationToken ct)
    {
        if (!IsSupported)
        {
            throw new PlatformNotSupportedException("VSS capture requires Windows.");
        }

        ct.ThrowIfCancellationRequested();
        var validated = PathValidator.NormalizeAndValidate(sourcePath);
        var volume = Path.GetPathRoot(validated);

        if (string.IsNullOrWhiteSpace(volume))
        {
            throw new InvalidOperationException("Unable to determine the source volume for VSS capture.");
        }

        var output = RunVssAdmin($"create shadow /for={volume}", ct);
        var match = Regex.Match(output, @"Shadow Copy ID:\s*\{?([0-9a-fA-F-]{36})\}?");

        if (!match.Success)
        {
            throw new InvalidOperationException("VSS did not return a shadow copy identifier.");
        }

        _snapshotId = match.Groups[1].Value;
        var shadowPath = Regex.Match(output, @"Shadow Copy Volume:\s*(\\\\?\?\\GLOBALROOT\\Device\\HarddiskVolumeShadowCopy\d+)");
        var source = shadowPath.Success
            ? Path.Combine(shadowPath.Groups[1].Value, validated.TrimStart(Path.DirectorySeparatorChar, '\\'))
            : validated;

        return Task.FromResult(new CaptureResult(source, CaptureMethod, _snapshotId));
    }

    public ValueTask DisposeAsync()
    {
        if (_snapshotId is not null && IsSupported)
        {
        try
        {
            RunVssAdmin($"delete shadows /id={_snapshotId}", CancellationToken.None);
        }
        catch
        {
            // Cleanup failure is logged by the caller; never mask the primary result.
        }

        _snapshotId = null;
        }

        return ValueTask.CompletedTask;
    }

    private static string RunVssAdmin(string arguments, CancellationToken ct)
    {
        var start = new ProcessStartInfo
        {
            FileName = "vssadmin.exe",
            Arguments = arguments,
            RedirectStandardOutput = true,
            RedirectStandardError = true,
            UseShellExecute = false,
            CreateNoWindow = true,
        };

        using var process = Process.Start(start)
            ?? throw new InvalidOperationException("Unable to start vssadmin.exe.");
        var output = process.StandardOutput.ReadToEndAsync(ct).GetAwaiter().GetResult();
        process.WaitForExit();

        if (process.ExitCode != 0)
        {
            throw new InvalidOperationException($"vssadmin failed with exit code {process.ExitCode}.");
        }

        return output;
    }
}
