using FolderSync.Core.Paths;
using Xunit;

namespace FolderSync.Core.Tests.Paths;

[Collection("EnvironmentVariableTests")]
public class LocalStatePathsTest
{
    [Fact]
    public void DatabasePath_UsesSharedProgramDataLocation()
    {
        var overrides = new EnvOverride(
            (LocalStatePaths.DatabasePathOverride, null),
            (LocalStatePaths.ConfigurationDatabasePathOverride, null));
        try
        {
            var expected = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),
                "FolderSync",
                "foldersync.db");

            Assert.Equal(Path.GetFullPath(expected), Path.GetFullPath(LocalStatePaths.DatabasePath));
        }
        finally
        {
            overrides.Restore();
        }
    }

    [Fact]
    public void DatabasePath_HonoursExplicitOverride()
    {
        var overridePath = Path.Combine(Path.GetTempPath(), $"foldersync-{Guid.NewGuid():N}.db");
        var overrides = new EnvOverride(
            (LocalStatePaths.DatabasePathOverride, overridePath),
            (LocalStatePaths.ConfigurationDatabasePathOverride, null));
        try
        {
            Assert.Equal(Path.GetFullPath(overridePath), LocalStatePaths.DatabasePath);
        }
        finally
        {
            overrides.Restore();
        }
    }

    [Fact]
    public void LogsDirectory_UsesSharedProgramDataLocation()
    {
        var overrides = new EnvOverride((LocalStatePaths.LogsDirectoryOverride, null));
        try
        {
            var expected = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),
                "FolderSync",
                "logs");

            Assert.Equal(Path.GetFullPath(expected), Path.GetFullPath(LocalStatePaths.LogsDirectory));
        }
        finally
        {
            overrides.Restore();
        }
    }

    private sealed class EnvOverride
    {
        private readonly (string Name, string? Value)[] _values;
        private readonly (string Name, string? Original)[] _originals;

        public EnvOverride(params (string Name, string? Value)[] values)
        {
            _values = values;
            _originals = values.Select(item => (item.Name, Environment.GetEnvironmentVariable(item.Name))).ToArray();
            foreach (var (name, value) in _values)
            {
                Environment.SetEnvironmentVariable(name, value);
            }
        }

        public void Restore()
        {
            foreach (var (name, original) in _originals)
            {
                Environment.SetEnvironmentVariable(name, original);
            }
        }
    }
}
