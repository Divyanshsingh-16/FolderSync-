using FolderSync.Core.Models;
using FolderSync.Core.Persistence;
using Microsoft.Extensions.Logging;

namespace FolderSync.Worker;

/// <summary>
/// FileSystemWatcher events are hints only. Periodic reconciliation is the
/// source of truth: it re-scans configured folders and queues stable work even
/// if events were missed while the service was stopped.
/// </summary>
public sealed class FolderReconciler : IDisposable
{
    private readonly LocalDatabase _database;
    private readonly ILogger<FolderReconciler> _logger;
    private readonly Dictionary<long, FileSystemWatcher> _watchers = [];
    private readonly HashSet<long> _dirty = [];
    private readonly object _gate = new();

    public FolderReconciler(LocalDatabase database, ILogger<FolderReconciler> logger)
    {
        _database = database;
        _logger = logger;
    }

    public void SyncWatchers()
    {
        var configs = _database.GetConfigs().Where(config => config.Enabled).ToList();
        var ids = configs.Select(config => config.Id).ToHashSet();

        foreach (var stale in _watchers.Keys.Where(id => !ids.Contains(id)).ToList())
        {
            _watchers[stale].Dispose();
            _watchers.Remove(stale);
        }

        foreach (var config in configs)
        {
            if (!Directory.Exists(config.Path) || _watchers.ContainsKey(config.Id))
            {
                continue;
            }

            var watcher = new FileSystemWatcher(config.Path)
            {
                IncludeSubdirectories = true,
                NotifyFilter = NotifyFilters.LastWrite | NotifyFilters.FileName | NotifyFilters.Size,
            };
            watcher.Created += (_, _) => MarkDirty(config.Id);
            watcher.Changed += (_, _) => MarkDirty(config.Id);
            watcher.Deleted += (_, _) => MarkDirty(config.Id);
            watcher.Renamed += (_, _) => MarkDirty(config.Id);
            watcher.Error += (_, args) => _logger.LogWarning(args.GetException(), "Watcher error for {Path}", config.Path);
            watcher.EnableRaisingEvents = true;
            _watchers[config.Id] = watcher;
        }
    }

    public Task ReconcileAsync(TimeSpan interval, CancellationToken ct)
    {
        ct.ThrowIfCancellationRequested();
        SyncWatchers();

        var activePaths = _database.GetActiveJobs()
            .Select(job => job.Path)
            .ToHashSet(StringComparer.OrdinalIgnoreCase);

        lock (_gate)
        {
            foreach (var config in _database.GetConfigs().Where(config => config.Enabled))
            {
                var due = config.NextRunAt is null || config.NextRunAt <= DateTimeOffset.UtcNow;
                var dirty = _dirty.Contains(config.Id);

                if ((!due && !dirty) || activePaths.Contains(config.Path))
                {
                    continue;
                }

                if (!Directory.Exists(config.Path) && !File.Exists(config.Path))
                {
                    _logger.LogWarning("Configured path no longer exists: {Path}", config.Path);
                    continue;
                }

                _database.UpsertJob(new LocalJob(
                    0,
                    Guid.NewGuid().ToString("N"),
                    null,
                    config.Id,
                    config.Path,
                    config.Mode,
                    "queued",
                    DateTimeOffset.UtcNow,
                    null,
                    0));
                _database.UpdateConfigNextRun(config.Id, DateTimeOffset.UtcNow.Add(interval));
                _dirty.Remove(config.Id);
                _logger.LogInformation("Queued reconciliation job for {Path}", config.Path);
            }
        }

        return Task.CompletedTask;
    }

    private void MarkDirty(long configId)
    {
        lock (_gate)
        {
            _dirty.Add(configId);
        }
    }

    public void Dispose()
    {
        foreach (var watcher in _watchers.Values)
        {
            watcher.Dispose();
        }
        _watchers.Clear();
    }
}
