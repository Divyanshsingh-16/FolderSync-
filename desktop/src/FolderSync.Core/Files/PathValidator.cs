namespace FolderSync.Core.Files;

/// <summary>
/// Paths supplied by the WPF UI or IPC are untrusted. Every path must be
/// normalized and validated here before the service touches the filesystem.
/// </summary>
public static class PathValidator
{
    public static string NormalizeAndValidate(string? path)
    {
        if (string.IsNullOrWhiteSpace(path))
        {
            throw new ArgumentException("A folder path is required.", nameof(path));
        }

        var candidate = path.Trim();

        if (candidate.IndexOfAny(Path.GetInvalidPathChars()) >= 0)
        {
            throw new ArgumentException("The folder path contains invalid characters.", nameof(path));
        }

        foreach (var segment in candidate.Split(['/', '\\'], StringSplitOptions.RemoveEmptyEntries))
        {
            if (segment is ".." or ".")
            {
                throw new ArgumentException("Relative traversal segments are not allowed.", nameof(path));
            }
        }

        var full = Path.GetFullPath(candidate);

        if (!Path.IsPathRooted(full))
        {
            throw new ArgumentException("An absolute folder path is required.", nameof(path));
        }

        if (OperatingSystem.IsWindows())
        {
            var root = Path.GetPathRoot(full);
            if (string.Equals(full, root, StringComparison.OrdinalIgnoreCase))
            {
                throw new ArgumentException("A drive root cannot be used as a backup folder.", nameof(path));
            }

            EnsureNoReparsePoint(full);

            var name = Path.GetFileName(full);
            if (name is not null && (name.EndsWith('.') || IsReservedDeviceName(name)))
            {
                throw new ArgumentException("The folder name is a reserved Windows device name.", nameof(path));
            }
        }

        return full;
    }

    /// <summary>
    /// Rejects any path component that is a symbolic link or reparse point,
    /// which could otherwise be used to escape the intended restore target.
    /// </summary>
    private static void EnsureNoReparsePoint(string full)
    {
        var current = full;
        while (current.Length > 3)
        {
            if (Directory.Exists(current) && (File.GetAttributes(current) & FileAttributes.ReparsePoint) != 0)
            {
                throw new ArgumentException("The folder path contains a symbolic link or reparse point.");
            }

            var parent = Path.GetDirectoryName(current);
            if (parent is null || parent == current)
            {
                break;
            }

            current = parent;
        }
    }

    public static bool IsSafeRelativePath(string? path)
    {
        if (string.IsNullOrWhiteSpace(path) || path.StartsWith('/') || path.StartsWith('\\'))
        {
            return false;
        }

        var segments = path.Split(['/', '\\'], StringSplitOptions.RemoveEmptyEntries);

        if (segments.Length == 0)
        {
            return false;
        }

        return segments.All(segment =>
            segment is not (".." or ".") &&
            segment.IndexOfAny(Path.GetInvalidFileNameChars()) < 0);
    }

    private static bool IsReservedDeviceName(string name)
    {
        var bare = name.Split('.')[0];
        string[] reserved =
        [
            "CON", "PRN", "AUX", "NUL",
            "COM1", "COM2", "COM3", "COM4", "COM5", "COM6", "COM7", "COM8", "COM9",
            "LPT1", "LPT2", "LPT3", "LPT4", "LPT5", "LPT6", "LPT7", "LPT8", "LPT9",
        ];
        return reserved.Contains(bare, StringComparer.OrdinalIgnoreCase);
    }
}
