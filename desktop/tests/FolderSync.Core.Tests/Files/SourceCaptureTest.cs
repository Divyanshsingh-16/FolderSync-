using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class SourceCaptureTest
{
    [Fact]
    public async Task PlainFolderCapture_ValidatesAndReturnsSource()
    {
        using var directory = new TempDirectory();
        ISourceCapture capture = new PlainFolderSourceCapture();

        var result = await capture.CaptureAsync(directory.Path, CancellationToken.None);

        Assert.Equal("plain_folder", result.CaptureMethod);
        Assert.Equal(directory.Path, result.SourcePath);
        Assert.Null(result.SnapshotId);
    }

    [Fact]
    public async Task PlainFolderCapture_RejectsMissingPath()
    {
        ISourceCapture capture = new PlainFolderSourceCapture();
        var missing = Path.Combine(Path.GetTempPath(), $"missing-{Guid.NewGuid():N}");

        await Assert.ThrowsAsync<DirectoryNotFoundException>(() =>
            capture.CaptureAsync(missing, CancellationToken.None));
    }

    [Fact]
    public async Task TallyDiscovery_FailsSafeOnUnsupportedPlatforms()
    {
        var discovery = new TallyCompanyDiscovery();

        if (!OperatingSystem.IsWindows())
        {
            Assert.False(discovery.IsSupported);
            Assert.Empty(await discovery.DiscoverAsync(CancellationToken.None));
        }
        else
        {
            Assert.True(discovery.IsSupported);
        }
    }

    [Fact]
    public void TallyDiscovery_ParsesDataPathsFromIni()
    {
        var paths = TallyCompanyDiscovery.ParseTallyIni("""
            [Tally]
            DataPath=C:\Tally\Data\CompanyA
            CompanyDataPath = D:\Tally\CompanyB
            Ignore=whatever
            """);

        Assert.Equal(new[] { @"C:\Tally\Data\CompanyA", @"D:\Tally\CompanyB" }, paths);
    }

    [Fact]
    public async Task TallyDiscovery_RegistryQueryFailsSafeOffWindows()
    {
        var discovery = new TallyCompanyDiscovery();

        var result = await discovery.DiscoverFromRegistryAsync(CancellationToken.None);

        if (!OperatingSystem.IsWindows())
        {
            Assert.Empty(result);
        }
    }

    [Fact]
    public void TallyDiscovery_ParsesRegistryOutput()
    {
        var output = """
            HKEY_LOCAL_MACHINE\SOFTWARE\Tally Solutions\TallyPrime
                DataPath    REG_SZ    C:\Tally\Prime\Data
                InstallPath REG_SZ    C:\Program Files\TallyPrime
            """;

        var paths = TallyCompanyDiscovery.ParseRegistryOutput(output);

        Assert.Contains(@"C:\Tally\Prime\Data", paths);
        Assert.Contains(@"C:\Program Files\TallyPrime", paths);
    }

    private sealed class TempDirectory : IDisposable
    {
        public TempDirectory()
        {
            Path = System.IO.Path.Combine(System.IO.Path.GetTempPath(), $"capture-{Guid.NewGuid():N}");
            Directory.CreateDirectory(Path);
        }

        public string Path { get; }

        public void Dispose()
        {
            if (Directory.Exists(Path))
            {
                Directory.Delete(Path, recursive: true);
            }
        }
    }
}
