using System.Text.RegularExpressions;

namespace FolderSync.Core.Files;

public sealed record TallyInstallation(string Edition, string Path);

/// <summary>
/// Best-effort discovery of local Tally installations. Windows-specific probes
/// are guarded so unsupported platforms fail safe with an empty result; manual
/// configuration remains the authoritative fallback.
/// </summary>
public sealed class TallyCompanyDiscovery
{
    public bool IsSupported => OperatingSystem.IsWindows();

    public Task<IReadOnlyList<TallyInstallation>> DiscoverAsync(CancellationToken ct)
    {
        ct.ThrowIfCancellationRequested();

        if (!IsSupported)
        {
            return Task.FromResult<IReadOnlyList<TallyInstallation>>([]);
        }

        var results = new List<TallyInstallation>();
        foreach (var root in CandidateRoots())
        {
            if (!Directory.Exists(root))
            {
                continue;
            }

            foreach (var directory in Directory.EnumerateDirectories(root))
            {
                ct.ThrowIfCancellationRequested();
                var edition = Path.GetFileName(directory);

                if (!edition.Contains("Tally", StringComparison.OrdinalIgnoreCase))
                {
                    continue;
                }

                var ini = Path.Combine(directory, "Tally.ini");
                if (File.Exists(ini))
                {
                    foreach (var path in ParseTallyIni(File.ReadAllText(ini)))
                    {
                        if (Directory.Exists(path))
                        {
                            results.Add(new TallyInstallation(edition, path));
                        }
                    }
                }
            }
        }

        return Task.FromResult<IReadOnlyList<TallyInstallation>>(results.DistinctBy(item => item.Path).ToList());
    }

    /// <summary>
    /// Queries the Windows registry via reg.exe for Tally installations. Uses a
    /// process rather than a direct registry API so the abstraction compiles and
    /// fails safe on non-Windows platforms.
    /// </summary>
    public async Task<IReadOnlyList<TallyInstallation>> DiscoverFromRegistryAsync(CancellationToken ct)
    {
        if (!IsSupported)
        {
            return [];
        }

        using var process = System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo
        {
            FileName = "reg.exe",
            Arguments = "query \"HKLM\\SOFTWARE\\Tally Solutions\" /s",
            RedirectStandardOutput = true,
            RedirectStandardError = true,
            UseShellExecute = false,
            CreateNoWindow = true,
        });

        if (process is null)
        {
            return [];
        }

        var output = await process.StandardOutput.ReadToEndAsync(ct);
        await process.WaitForExitAsync(ct);

        return ParseRegistryOutput(output)
            .Where(Directory.Exists)
            .Select(path => new TallyInstallation("Tally", path))
            .ToList();
    }

    /// <summary>
    /// Extracts candidate filesystem paths from reg.exe query output.
    /// </summary>
    public static IReadOnlyList<string> ParseRegistryOutput(string output)
    {
        var paths = new List<string>();
        foreach (Match match in Regex.Matches(output, @"(?im)^\s*(?:DataPath|InstallPath|Path)\s+REG_SZ\s+(.+?)\s*$"))
        {
            var value = match.Groups[1].Value.Trim();
            if (value.Length > 0)
            {
                paths.Add(value);
            }
        }

        return paths.Distinct().ToList();
    }

    public static IReadOnlyList<string> ParseTallyIni(string content)
    {
        var paths = new List<string>();
        foreach (Match match in Regex.Matches(content, @"(?im)^\s*(?:DataPath|CompanyDataPath)\s*=\s*(.+?)\s*$"))
        {
            var value = match.Groups[1].Value.Trim();
            if (value.Length > 0)
            {
                paths.Add(value);
            }
        }

        return paths;
    }

    private static IEnumerable<string> CandidateRoots()
    {
        var programFiles = Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles);
        var programFilesX86 = Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86);

        if (!string.IsNullOrWhiteSpace(programFiles))
        {
            yield return programFiles;
        }

        if (!string.IsNullOrWhiteSpace(programFilesX86))
        {
            yield return programFilesX86;
        }
    }
}
