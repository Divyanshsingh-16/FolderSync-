using System.Security.Cryptography;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using Microsoft.Extensions.Logging;

namespace FolderSync.Worker;

/// <summary>
/// Starts due two-way sync runs from the desktop agent, which owns the local
/// filesystem manifest. The server remains authoritative for the transfer plan.
/// </summary>
public sealed class FolderSyncRunner
{
    private readonly LocalDatabase _database;
    private readonly WorkerOptions _options;
    private readonly ILogger<FolderSyncRunner> _logger;

    public FolderSyncRunner(LocalDatabase database, WorkerOptions options, ILogger<FolderSyncRunner> logger)
    {
        _database = database;
        _options = options;
        _logger = logger;
    }

    public async Task RunDueAsync(FolderSyncApiClient api, CancellationToken ct)
    {
        var folders = await api.GetFoldersAsync(ct);
        var due = folders.FirstOrDefault(folder =>
            string.Equals(folder.Mode, "sync", StringComparison.OrdinalIgnoreCase));

        if (due is null || string.IsNullOrWhiteSpace(due.Path))
        {
            return;
        }

        if (!Directory.Exists(due.Path))
        {
            _logger.LogWarning("Sync folder {Folder} no longer exists", due.Path);
            return;
        }

        var files = new List<object>();
        foreach (var file in Directory.EnumerateFiles(due.Path, "*", SearchOption.AllDirectories))
        {
            ct.ThrowIfCancellationRequested();
            var relative = Path.GetRelativePath(due.Path, file).Replace(Path.DirectorySeparatorChar, '/');
            if (!PathValidator.IsSafeRelativePath(relative))
            {
                continue;
            }

            await using var stream = new FileStream(
                file, FileMode.Open, FileAccess.Read, FileShare.ReadWrite, 81920, FileOptions.Asynchronous);
            var hash = Convert.ToHexString(await SHA256.HashDataAsync(stream, ct)).ToLowerInvariant();

            files.Add(new
            {
                path = relative,
                sha256 = hash,
                size = new FileInfo(file).Length,
                modified_at = new DateTimeOffset(File.GetLastWriteTimeUtc(file), TimeSpan.Zero).ToString("O"),
            });
        }

        if (files.Count == 0)
        {
            return;
        }

        await api.StartFolderSyncAsync(due.Uuid, files, ct);
        _database.Log("Information", "Sync run started", due.Uuid);
    }
}
