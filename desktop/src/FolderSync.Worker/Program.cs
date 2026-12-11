using FolderSync.Core.Http;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Worker;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Options;
using Serilog;

Log.Logger = new LoggerConfiguration()
    .ReadFrom.Configuration(new ConfigurationBuilder()
        .SetBasePath(Directory.GetCurrentDirectory())
        .AddJsonFile("appsettings.json", optional: false)
        .AddJsonFile($"appsettings.{Environment.GetEnvironmentVariable("DOTNET_ENVIRONMENT") ?? "Production"}.json", optional: true)
        .AddEnvironmentVariables()
        .Build())
    .CreateLogger();

try
{
    var builder = Host.CreateApplicationBuilder(args);

    builder.Services.AddWindowsService(options => options.ServiceName = WorkerOptions.WindowsServiceName);

    var section = builder.Configuration.GetSection(WorkerOptions.SectionName);
    var workerOptions = section.Get<WorkerOptions>() ?? new WorkerOptions();
    builder.Services.AddSingleton(workerOptions);
    builder.Services.Configure<WorkerOptions>(section);

    var databasePath = string.IsNullOrWhiteSpace(workerOptions.DatabasePath)
        ? Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData), "FolderSync", "foldersync.db")
        : workerOptions.DatabasePath;
    builder.Services.AddSingleton(new LocalDatabase(databasePath));

    builder.Services.AddHttpClient<FolderSyncApiClient>();
    builder.Services.AddSingleton<FolderReconciler>();
    builder.Services.AddSingleton<JobRunner>();
    builder.Services.AddSingleton<WorkerIpcServer>();
    builder.Services.AddHostedService(sp => sp.GetRequiredService<WorkerIpcServer>());
    builder.Services.AddHostedService<Worker>();

    builder.Logging.ClearProviders();
    builder.Logging.AddSerilog(Log.Logger);

    var host = builder.Build();
    await host.RunAsync();
}
catch (Exception exception)
{
    Log.Fatal(exception, "FolderSyncWorker failed to start");
}
finally
{
    await Log.CloseAndFlushAsync();
}
