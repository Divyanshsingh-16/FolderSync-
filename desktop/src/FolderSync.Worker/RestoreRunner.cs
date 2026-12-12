using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using Microsoft.Extensions.Logging;

namespace FolderSync.Worker;

/// <summary>
/// Executes approved restore jobs: downloads verified chunks, reassembles
/// files into a staging area, safely replaces targets and reports status.
/// </summary>
public sealed class RestoreRunner
{
    private readonly LocalDatabase _database;
    private readonly WorkerOptions _options;
    private readonly ILogger<RestoreRunner> _logger;
    private readonly RestoreAssembler _assembler = new();

    public RestoreRunner(LocalDatabase database, WorkerOptions options, ILogger<RestoreRunner> logger)
    {
        _database = database;
        _options = options;
        _logger = logger;
    }

    public async Task RunPendingAsync(FolderSyncApiClient api, CancellationToken ct)
    {
        var restores = await WithRetryAsync(() => api.GetRestoresAsync(ct), ct);
        var pending = restores.FirstOrDefault(restore =>
            string.Equals(restore.Status, "pending", StringComparison.OrdinalIgnoreCase));

        if (pending is null)
        {
            return;
        }

        await RunAsync(api, pending, ct);
    }

    private async Task RunAsync(FolderSyncApiClient api, RestoreDto restore, CancellationToken ct)
    {
        if (string.IsNullOrWhiteSpace(restore.SnapshotUuid) || string.IsNullOrWhiteSpace(restore.TargetPath))
        {
            await TryFailAsync(api, restore.Uuid, "restore_invalid_request", ct);
            return;
        }

        try
        {
            await WithRetryAsync(() => api.BeginRestoreAsync(restore.Uuid, ct), ct);

            var files = await WithRetryAsync(
                () => api.GetSnapshotFilesAsync(restore.SnapshotUuid, ct), ct);
            var selected = restore.FileIds is null || restore.FileIds.Count == 0
                ? files
                : files.Where(file => restore.FileIds.Contains(file.Id)).ToList();
            var restoredFiles = 0;

            foreach (var file in selected)
            {
                ct.ThrowIfCancellationRequested();

                var chunks = new List<RestoreChunk>();
                foreach (var reference in file.Chunks ?? [])
                {
                    var compressed = await DownloadWithResumeAsync(
                        api, restore.Uuid, restore.SnapshotUuid, reference.Sha256, ct);
                    chunks.Add(new RestoreChunk(reference.Sha256, reference.Size, compressed));
                }

                var item = new RestoreItem(
                    file.Path,
                    file.Sha256 ?? string.Empty,
                    file.SizeBytes,
                    chunks);

                await _assembler.AssembleAsync(item, restore.TargetPath, ct);
                restoredFiles++;
                _database.Log("Information", "Restored file", $"{restore.Uuid}: {file.Path}");
            }

            await WithRetryAsync(() => api.CompleteRestoreAsync(restore.Uuid, restoredFiles, ct), ct);
            _database.Log("Information", "Restore completed", $"{restore.Uuid}: {restoredFiles} file(s)");
        }
        catch (OperationCanceledException) when (ct.IsCancellationRequested)
        {
            throw;
        }
        catch (Exception exception)
        {
            _logger.LogError(exception, "Restore {Restore} failed", restore.Uuid);
            _database.Log("Error", "Restore failed", $"{restore.Uuid}: {exception.Message}");
            await TryFailAsync(api, restore.Uuid, "restore_failed", ct);
        }
    }

    private async Task<byte[]> DownloadWithResumeAsync(
        FolderSyncApiClient api,
        string restoreUuid,
        string snapshotUuid,
        string sha256,
        CancellationToken ct)
    {
        var staging = Path.Combine(
            Path.GetTempPath(), $"foldersync-restore-{restoreUuid}-{sha256}.part");
        var offset = File.Exists(staging) ? new FileInfo(staging).Length : 0;
        var persisted = _database.GetDownloadOffset(restoreUuid, sha256);
        if (offset != persisted)
        {
            offset = 0;
            File.Delete(staging);
        }

        try
        {
            while (true)
            {
                var result = await WithRetryAsync(
                    () => api.DownloadChunkRangeAsync(snapshotUuid, sha256, offset, ct), ct);

                if (result.From != offset)
                {
                    // Server returned a different range; restart the download.
                    offset = 0;
                    File.Delete(staging);
                }

                if (result.Bytes.Length == 0)
                {
                    throw new InvalidOperationException($"Empty chunk response for {sha256}.");
                }

                await using (var stream = new FileStream(
                    staging, FileMode.Append, FileAccess.Write, FileShare.None, 81920, FileOptions.Asynchronous))
                {
                    await stream.WriteAsync(result.Bytes, ct);
                }

                offset += result.Bytes.Length;
                _database.SetDownloadOffset(restoreUuid, sha256, offset, result.Total);

                if (offset >= result.Total)
                {
                    break;
                }
            }

            var bytes = await File.ReadAllBytesAsync(staging, ct);
            _database.ClearDownloadOffsets(restoreUuid);
            File.Delete(staging);
            return bytes;
        }
        catch
        {
            if (File.Exists(staging))
            {
                File.Delete(staging);
            }
            _database.SetDownloadOffset(restoreUuid, sha256, 0, 0);
            throw;
        }
    }

    private async Task TryFailAsync(FolderSyncApiClient api, string restoreUuid, string code, CancellationToken ct)
    {
        try
        {
            await api.FailRestoreAsync(restoreUuid, code, ct);
        }
        catch (Exception exception)
        {
            _logger.LogWarning(exception, "Could not report failure for restore {Restore}", restoreUuid);
        }
    }

    private async Task<T> WithRetryAsync<T>(Func<Task<T>> action, CancellationToken ct)
    {
        var delays = _options.RetryBackoffSeconds;
        for (var attempt = 0; ; attempt++)
        {
            try
            {
                return await action();
            }
            catch (ApiException exception) when (exception.IsTransient && attempt < delays.Length)
            {
                await Task.Delay(TimeSpan.FromSeconds(delays[attempt]), ct);
            }
            catch (HttpRequestException) when (attempt < delays.Length)
            {
                await Task.Delay(TimeSpan.FromSeconds(delays[attempt]), ct);
            }
            catch (TaskCanceledException) when (!ct.IsCancellationRequested && attempt < delays.Length)
            {
                await Task.Delay(TimeSpan.FromSeconds(delays[attempt]), ct);
            }
        }
    }

    private async Task WithRetryAsync(Func<Task> action, CancellationToken ct)
    {
        await WithRetryAsync(async () =>
        {
            await action();
            return true;
        }, ct);
    }
}
