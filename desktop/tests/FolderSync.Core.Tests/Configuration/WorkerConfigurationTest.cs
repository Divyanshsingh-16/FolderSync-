using FolderSync.Worker;
using Xunit;

namespace FolderSync.Core.Tests.Configuration;

[Collection("EnvironmentVariableTests")]
public class WorkerConfigurationTest
{
    private const string ApiOverride = "http://test-api.invalid:8001";
    private const string DatabaseOverride = @"C:\FolderSync\evidence\env-override.db";
    private const string PipeOverride = "env-override-pipe";

    [Fact]
    public void CreateBuilder_LoadsExecutableDirectoryFilesAndAppliesEnvironmentOverrides()
    {
        using var fixture = new ConfigFixture();
        var builder = WorkerConfiguration.CreateBuilder([], fixture.Root);

        Assert.Equal(
            Path.GetFullPath(fixture.Root),
            Path.GetFullPath(builder.Environment.ContentRootPath));
        Assert.Equal(ApiOverride, builder.Configuration["FolderSync:ApiBaseUrl"]);
        Assert.Equal(DatabaseOverride, builder.Configuration["FolderSync:DatabasePath"]);
        Assert.Equal(PipeOverride, builder.Configuration["FolderSync:PipeName"]);
        Assert.Equal("30", builder.Configuration["FolderSync:PollIntervalSeconds"]);
    }

    [Fact]
    public void BuildSerilogConfiguration_UsesBasePathAndEnvironmentOverrides()
    {
        using var fixture = new ConfigFixture();

        var configuration = WorkerConfiguration.BuildSerilogConfiguration(fixture.Root);

        Assert.Equal("Warning", configuration["Serilog:MinimumLevel:Default"]);
        Assert.Equal(
            "%PROGRAMDATA%/FolderSync/logs/worker-.log",
            configuration["Serilog:WriteTo:1:Args:path"]);
        Assert.Equal(PipeOverride, configuration["FolderSync:PipeName"]);
    }

    [Fact]
    public void SerilogLogPath_ResolvesToProgramDataFolderSyncLogs()
    {
        using var fixture = new ConfigFixture();

        var configuration = WorkerConfiguration.BuildSerilogConfiguration(fixture.Root);
        using var disposableConfiguration = (IDisposable)configuration;
        var configuredPath = configuration["Serilog:WriteTo:1:Args:path"]!;
        var expanded = Environment.ExpandEnvironmentVariables(configuredPath);
        var expected = Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),
            "FolderSync",
            "logs",
            "worker-.log");

        Assert.Equal(Path.GetFullPath(expected), Path.GetFullPath(expanded));
    }

    private sealed class ConfigFixture : IDisposable
    {
        private readonly string _originalCwd;
        private readonly Dictionary<string, string?> _originalEnvironment = new();

        public ConfigFixture()
        {
            Root = Path.Combine(Path.GetTempPath(), $"foldersync-config-{Guid.NewGuid():N}");
            DifferentCwd = Path.Combine(Root, "different-cwd");
            Directory.CreateDirectory(DifferentCwd);

            File.WriteAllText(Path.Combine(Root, "appsettings.json"), """
            {
              "Serilog": {
                "MinimumLevel": { "Default": "Information" },
                "WriteTo": [
                  { "Name": "Console" },
                  { "Name": "File", "Args": { "path": "%PROGRAMDATA%/FolderSync/logs/worker-.log", "rollingInterval": "Day" } }
                ]
              },
              "FolderSync": {
                "ApiBaseUrl": "https://from-appsettings.invalid",
                "DatabasePath": "",
                "PipeName": "from-appsettings",
                "PollIntervalSeconds": 30
              }
            }
            """);
            File.WriteAllText(Path.Combine(Root, "appsettings.ValidationTest.json"), """
            {
              "FolderSync": { "PipeName": "from-environment-file" }
            }
            """);

            _originalCwd = Directory.GetCurrentDirectory();
            Directory.SetCurrentDirectory(DifferentCwd);

            SetEnvironmentVariable("DOTNET_ENVIRONMENT", "ValidationTest");
            SetEnvironmentVariable("FolderSync__ApiBaseUrl", ApiOverride);
            SetEnvironmentVariable("FolderSync__DatabasePath", DatabaseOverride);
            SetEnvironmentVariable("FolderSync__PipeName", PipeOverride);
            SetEnvironmentVariable("Serilog__MinimumLevel__Default", "Warning");
        }

        public string Root { get; }
        public string DifferentCwd { get; }

        public void Dispose()
        {
            // Restore original directory FIRST, before cleaning up temp directory
            try
            {
                Directory.SetCurrentDirectory(_originalCwd);
            }
            catch
            {
                // If we can't restore original CWD, try to get out of the temp directory
                try { Directory.SetCurrentDirectory(Path.GetTempPath()); } catch { }
            }

            foreach (var entry in _originalEnvironment)
            {
                try { Environment.SetEnvironmentVariable(entry.Key, entry.Value); } catch { }
            }

            if (Directory.Exists(Root))
            {
                try { Directory.Delete(Root, recursive: true); } catch { }
            }
        }

        private void SetEnvironmentVariable(string name, string value)
        {
            _originalEnvironment[name] = Environment.GetEnvironmentVariable(name);
            Environment.SetEnvironmentVariable(name, value);
        }
    }
}
