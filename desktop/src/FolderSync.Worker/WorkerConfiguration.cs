using Microsoft.Extensions.Configuration;
using Microsoft.Extensions.Hosting;

namespace FolderSync.Worker;

/// <summary>
/// Configuration sources for the worker. Windows Services start with
/// C:\Windows\System32 as the working directory, so both Serilog and the
/// generic host must resolve appsettings files from the executable folder.
/// Environment variables remain the last provider and therefore override
/// file values.
/// </summary>
public static class WorkerConfiguration
{
    public static HostApplicationBuilder CreateBuilder(string[] args, string contentRootPath)
    {
        return Host.CreateApplicationBuilder(new HostApplicationBuilderSettings
        {
            Args = args,
            ContentRootPath = contentRootPath,
        });
    }

    public static IConfigurationRoot BuildSerilogConfiguration(string basePath)
    {
        var environment = Environment.GetEnvironmentVariable("DOTNET_ENVIRONMENT") ?? "Production";

        return new ConfigurationBuilder()
            .SetBasePath(basePath)
            .AddJsonFile("appsettings.json", optional: false)
            .AddJsonFile($"appsettings.{environment}.json", optional: true)
            .AddEnvironmentVariables()
            .Build();
    }
}
