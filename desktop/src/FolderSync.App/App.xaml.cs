using System.IO;
﻿using System.Windows;
using FolderSync.App.Services;
using FolderSync.App.ViewModels;
using FolderSync.App.Views;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Core.Paths;
using Microsoft.Extensions.DependencyInjection;
using Serilog;

namespace FolderSync.App;

public partial class App : System.Windows.Application
{
    public static IServiceProvider Services { get; private set; } = null!;

    protected override void OnStartup(StartupEventArgs e)
    {
        base.OnStartup(e);

        var logDirectory = LocalStatePaths.LogsDirectory;
        Directory.CreateDirectory(logDirectory);
        Log.Logger = new LoggerConfiguration()
            .MinimumLevel.Information()
            .WriteTo.File(Path.Combine(logDirectory, "app-.log"), rollingInterval: Serilog.RollingInterval.Day)
            .CreateLogger();

        var apiUrl = Environment.GetEnvironmentVariable("FS_API_BASE_URL") ?? "https://foldersync.ethiodeploy.app";
        var pipeName = Environment.GetEnvironmentVariable("FS_WORKER_PIPE") ?? "foldersync-worker";
        var databasePath = LocalStatePaths.DatabasePath;

        var services = new ServiceCollection();
        services.AddSingleton(Microsoft.Extensions.Options.Options.Create(new WorkerOptions
        {
            ApiBaseUrl = apiUrl,
            UploadTimeoutSeconds = 60,
        }));
        services.AddSingleton(new LocalDatabase(databasePath));
        services.AddSingleton(new IpcClient(pipeName));
        services.AddHttpClient<FolderSyncApiClient>();
        services.AddSingleton<AppState>();
        services.AddSingleton<INavigationService, NavigationService>();

        services.AddSingleton<LoginViewModel>();
        services.AddSingleton<DashboardViewModel>();
        services.AddSingleton<TallyBackupConfigViewModel>();
        services.AddSingleton<TallyFolderSelectionViewModel>();
        services.AddSingleton<GeneralFolderBackupViewModel>();
        services.AddSingleton<BackupSchedulesViewModel>();
        services.AddSingleton<BackupHistoryViewModel>();
        services.AddSingleton<RestoreManagementViewModel>();
        services.AddSingleton<SyncConflictsViewModel>();
        services.AddSingleton<DeviceInfoViewModel>();
        services.AddSingleton<SubscriptionUsageViewModel>();
        services.AddSingleton<ActivityLogsViewModel>();
        services.AddSingleton<SettingsViewModel>();

        services.AddTransient<LoginPage>();
        services.AddTransient<DashboardPage>();
        services.AddTransient<TallyBackupConfigPage>();
        services.AddTransient<TallyFolderSelectionPage>();
        services.AddTransient<GeneralFolderBackupPage>();
        services.AddTransient<BackupSchedulesPage>();
        services.AddTransient<BackupHistoryPage>();
        services.AddTransient<RestoreManagementPage>();
        services.AddTransient<SyncConflictsPage>();
        services.AddTransient<DeviceInfoPage>();
        services.AddTransient<SubscriptionUsagePage>();
        services.AddTransient<ActivityLogsPage>();
        services.AddTransient<SettingsPage>();
        services.AddTransient<MainWindow>();

        Services = services.BuildServiceProvider();

        var localDatabase = Services.GetRequiredService<LocalDatabase>();
        ThemeService.Apply(localDatabase.GetSetting(ThemeService.SettingKey), localDatabase);

        var mainWindow = Services.GetRequiredService<MainWindow>();
        var navigation = Services.GetRequiredService<INavigationService>();
        navigation.Frame = mainWindow.NavigationFrame;

        mainWindow.Show();
        navigation.NavigateTo<LoginPage>();
    }

    protected override void OnExit(ExitEventArgs e)
    {
        Log.CloseAndFlush();
        base.OnExit(e);
    }
}
