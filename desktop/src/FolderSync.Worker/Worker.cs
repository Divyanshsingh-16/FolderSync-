using FolderSync.Core.Http;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Core.Security;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;

namespace FolderSync.Worker;

/// <summary>
/// Independent background service. It keeps working after the WPF app exits,
/// recovers pending jobs after a reboot, and tolerates network outages.
/// </summary>
public sealed class Worker : BackgroundService
{
    private readonly IServiceScopeFactory _scopeFactory;
    private readonly LocalDatabase _database;
    private readonly FolderReconciler _reconciler;
    private readonly JobRunner _runner;
    private readonly RestoreRunner _restores;
    private readonly FolderSyncRunner _folderSync;
    private readonly WorkerOptions _options;
    private readonly ILogger<Worker> _logger;

    public Worker(
        IServiceScopeFactory scopeFactory,
        LocalDatabase database,
        FolderReconciler reconciler,
        JobRunner runner,
        RestoreRunner restores,
        FolderSyncRunner folderSync,
        IOptions<WorkerOptions> options,
        ILogger<Worker> logger)
    {
        _scopeFactory = scopeFactory;
        _database = database;
        _reconciler = reconciler;
        _runner = runner;
        _restores = restores;
        _folderSync = folderSync;
        _options = options.Value;
        _logger = logger;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        var recovered = _database.RecoverRunningJobs();
        _logger.LogInformation("Recovered {Count} interrupted job(s)", recovered);
        _reconciler.SyncWatchers();

        while (!stoppingToken.IsCancellationRequested)
        {
            try
            {
                await TickAsync(stoppingToken);
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                break;
            }
            catch (Exception exception)
            {
                _logger.LogError(exception, "Worker tick failed");
                _database.Log("Error", "Worker tick failed", exception.Message);
            }

            try
            {
                await Task.Delay(TimeSpan.FromSeconds(_options.PollIntervalSeconds), stoppingToken);
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                break;
            }
        }

        _reconciler.Dispose();
    }

    private async Task TickAsync(CancellationToken ct)
    {
        var encryptedToken = _database.GetSetting("access_token");
        var deviceUuid = _database.GetSetting("device_uuid");

        if (string.IsNullOrWhiteSpace(encryptedToken) || string.IsNullOrWhiteSpace(deviceUuid))
        {
            _logger.LogDebug("Worker is waiting for credentials from the desktop application.");
            return;
        }

        using var scope = _scopeFactory.CreateScope();
        var api = scope.ServiceProvider.GetRequiredService<FolderSyncApiClient>();
        api.SetToken(CredentialStore.Unprotect(encryptedToken));

        var lastReconcile = _database.GetSetting("last_reconcile");
        var reconcileDue = string.IsNullOrWhiteSpace(lastReconcile)
            || DateTimeOffset.Parse(lastReconcile) <= DateTimeOffset.UtcNow.AddMinutes(-_options.ReconcileIntervalMinutes);

        if (reconcileDue)
        {
            await _reconciler.ReconcileAsync(TimeSpan.FromMinutes(_options.ReconcileIntervalMinutes), ct);
            _database.SetSetting("last_reconcile", DateTimeOffset.UtcNow.ToString("O"));
        }

        try
        {
            await api.HeartbeatAsync(deviceUuid, ct);
        }
        catch (Exception exception) when (exception is ApiException or HttpRequestException or TaskCanceledException)
        {
            _logger.LogWarning(exception, "Heartbeat failed; queued work continues from local state.");
        }

        var configs = _database.GetConfigs();
        foreach (var job in _database.GetActiveJobs())
        {
            ct.ThrowIfCancellationRequested();

            if (job.NextRunAt > DateTimeOffset.UtcNow)
            {
                continue;
            }

            var config = configs.FirstOrDefault(item => item.Id == job.ConfigId);
            await _runner.RunAsync(job, config, api, deviceUuid, ct);
        }

        await _folderSync.RunDueAsync(api, ct);
        await _restores.RunPendingAsync(api, ct);
    }
}
