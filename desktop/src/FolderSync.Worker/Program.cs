using FolderSync.Core.Http;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Core.Paths;
using FolderSync.Worker;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Options;
using Serilog;

Log.Logger = new LoggerConfiguration()
    .ReadFrom.Configuration(WorkerConfiguration.BuildSerilogConfiguration(AppContext.BaseDirectory))
    .CreateLogger();

try
{
    var builder = WorkerConfiguration.CreateBuilder(args, AppContext.BaseDirectory);

    builder.Services.AddWindowsService(options => options.ServiceName = WorkerOptions.WindowsServiceName);

    var section = builder.Configuration.GetSection(WorkerOptions.SectionName);
    var workerOptions = section.Get<WorkerOptions>() ?? new WorkerOptions();
    workerOptions.Validate();
    builder.Services.AddSingleton(workerOptions);
    builder.Services.Configure<WorkerOptions>(section);

    var databasePath = string.IsNullOrWhiteSpace(workerOptions.DatabasePath)
        ? LocalStatePaths.DatabasePath
        : workerOptions.DatabasePath;
    builder.Services.AddSingleton(new LocalDatabase(databasePath));

    builder.Services.AddHttpClient<FolderSyncApiClient>();
    builder.Services.AddSingleton<FolderReconciler>();
    builder.Services.AddSingleton<JobRunner>();
    builder.Services.AddSingleton<RestoreRunner>();
    builder.Services.AddSingleton<FolderSyncRunner>();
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
    Environment.ExitCode = 1;
}
finally
{
    await Log.CloseAndFlushAsync();
}
