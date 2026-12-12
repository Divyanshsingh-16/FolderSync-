using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using Microsoft.Extensions.Logging;

namespace FolderSync.Worker;

/// <summary>
/// Executes one local job against the Laravel API. All network operations are
/// retried with backoff; local state makes interrupted uploads resumable.
/// </summary>
public sealed class JobRunner
{
    private const int DefaultChunkBytes = 1024 * 1024;

    private readonly LocalDatabase _database;
    private readonly WorkerOptions _options;
    private readonly ILogger<JobRunner> _logger;
    private readonly FileStabilityDetector _stability = new();
    private readonly Chunker _chunker;

    public JobRunner(LocalDatabase database, WorkerOptions options, ILogger<JobRunner> logger)
    {
        _database = database;
        _options = options;
        _logger = logger;
        _chunker = new Chunker(DefaultChunkBytes);
    }

    public async Task RunAsync(
        LocalJob job,
        FolderConfig? config,
        FolderSyncApiClient api,
        string deviceUuid,
        CancellationToken ct)
    {
        ct.ThrowIfCancellationRequested();

        try
        {
            var root = PathValidator.NormalizeAndValidate(job.Path);
            var isFile = File.Exists(root);
            if (!isFile && !Directory.Exists(root))
            {
                throw new InvalidOperationException("The configured path no longer exists.");
            }

            var subscription = await WithRetryAsync(() => api.GetSubscriptionAsync(ct), ct);
            if (subscription is null || !subscription.AllowsBackups)
            {
                throw new InvalidOperationException("subscription_inactive: the subscription does not allow new backups.");
            }

            var files = isFile ? [root] : EnumerateFiles(root, config).ToList();
            if (files.Count == 0)
            {
                throw new InvalidOperationException("No files matched the configured rules.");
            }

            var totalBytes = files.Sum(file => new FileInfo(file).Length);
            if (subscription.StorageQuotaBytes > 0 &&
                subscription.UsedBytes + totalBytes > subscription.StorageQuotaBytes)
            {
                throw new InvalidOperationException("storage_quota_exceeded: the backup would exceed the plan quota.");
            }

            var apiJobUuid = job.ApiJobUuid;
            if (apiJobUuid is null)
            {
                var idempotencyKey = Convert.ToHexString(SHA256.HashData(Encoding.UTF8.GetBytes(job.JobUuid))).ToLowerInvariant();
                var created = await WithRetryAsync(
                    () => api.CreateJobAsync(job.Path, deviceUuid, totalBytes, files.Count, ct, idempotencyKey), ct);
                apiJobUuid = created.Uuid;
                job = job with { ApiJobUuid = apiJobUuid, Attempts = job.Attempts + 1 };
                _database.UpsertJob(job);
            }

            job = job with { Status = "running", Attempts = job.Attempts + 1 };
            _database.UpsertJob(job);

            var chunker = await CreateChunkerAsync(api, apiJobUuid, ct);
            var uploaded = _database.GetUploadedHashes(apiJobUuid);
            var manifestFiles = new List<ManifestFileDto>();
            var completedFiles = new List<(string Path, string Sha256, long Size)>();

            foreach (var file in files)
            {
                ct.ThrowIfCancellationRequested();

                var relativePath = isFile
                    ? Path.GetFileName(file)
                    : Path.GetRelativePath(root, file).Replace(Path.DirectorySeparatorChar, '/');

                if (!PathValidator.IsSafeRelativePath(relativePath))
                {
                    _logger.LogWarning("Skipping unsafe path {Path}", relativePath);
                    continue;
                }

                var result = await _stability.WaitUntilStableAsync(
                    file, TimeSpan.FromMilliseconds(_options.StabilityCheckMilliseconds), ct);

                if (result == StabilityResult.Missing)
                {
                    continue;
                }

                if (result == StabilityResult.Changed)
                {
                    throw new InvalidOperationException("source.changed_during_capture: the file changed during capture.");
                }

                var fileSize = new FileInfo(file).Length;
                var fileSha256 = await ComputeFileSha256Async(file, ct);

                if (uploaded.Contains(fileSha256))
                {
                    continue;
                }

                var chunks = chunker.Chunk(file, ct).ToList();
                var hashes = chunks.Select(chunk => chunk.Sha256).Distinct(StringComparer.OrdinalIgnoreCase).ToList();
                var missing = await WithRetryAsync(() => api.CheckMissingChunksAsync(apiJobUuid, hashes, ct), ct);
                _logger.LogDebug("Chunk check for {Path}: {Missing} missing", relativePath, missing.Count);

                if (_database.GetJobStatus(job.JobUuid) == "cancelled")
                {
                    _database.UpsertJob(job with { Status = "cancelled" });
                    _logger.LogInformation("Backup job {Job} was cancelled", job.JobUuid);
                    return;
                }

                var missingSet = new HashSet<string>(missing, StringComparer.OrdinalIgnoreCase);
                var uploadedChunks = new HashSet<string>(StringComparer.OrdinalIgnoreCase);

                foreach (var chunk in chunks)
                {
                    ct.ThrowIfCancellationRequested();

                    if (!missingSet.Contains(chunk.Sha256) || !uploadedChunks.Add(chunk.Sha256))
                    {
                        continue;
                    }

                    var hash = chunk.Sha256;
                    var compressed = chunk.Compressed;
                    var plainSize = chunk.PlainSize;
                    await WithRetryAsync(
                        () => api.UploadChunkAsync(apiJobUuid, hash, compressed, plainSize, ct), ct);
                }

                manifestFiles.Add(new ManifestFileDto(
                    relativePath,
                    fileSha256,
                    fileSize,
                    new DateTimeOffset(File.GetLastWriteTimeUtc(file), TimeSpan.Zero).ToString("O"),
                    chunks.Select(chunk => new ManifestChunkDto(chunk.Sha256, chunk.PlainSize)).ToList()));
                completedFiles.Add((relativePath, fileSha256, fileSize));
            }

            if (manifestFiles.Count > 0)
            {
                await WithRetryAsync(() => api.UploadManifestAsync(apiJobUuid, manifestFiles, ct), ct);

                // Only persist resume state after the server accepted the manifest;
                // otherwise a later run would skip a file that was never committed.
                foreach (var completed in completedFiles)
                {
                    _database.MarkUploaded(apiJobUuid, completed.Path, completed.Sha256, completed.Size);
                }
            }

            await WithRetryAsync(async () => await api.CompleteJobAsync(apiJobUuid, ct), ct);

            _database.UpsertJob(job with { Status = "completed", NextRunAt = DateTimeOffset.UtcNow.AddHours(24) });
            _database.Log("Information", "Backup completed", apiJobUuid);
            _logger.LogInformation("Completed backup job {Job}", apiJobUuid);
        }
        catch (OperationCanceledException) when (ct.IsCancellationRequested)
        {
            _database.UpsertJob(job with { Status = "queued" });
            throw;
        }
        catch (Exception exception)
        {
            _database.UpsertJob(job with
            {
                Status = "failed",
                LastError = exception.Message,
                NextRunAt = DateTimeOffset.UtcNow.AddMinutes(15),
            });
            _database.Log("Error", "Backup failed", exception.Message);
            _logger.LogError(exception, "Backup job {Job} failed", job.JobUuid);
        }
    }

    private async Task<Chunker> CreateChunkerAsync(FolderSyncApiClient api, string jobUuid, CancellationToken ct)
    {
        var response = await WithRetryAsync(() => api.GetJobAsync(jobUuid, ct), ct);
        var serverLimit = response.Limits?.MaxChunkBytes ?? DefaultChunkBytes;
        if (serverLimit <= 0)
        {
            return _chunker;
        }

        var size = Math.Min(DefaultChunkBytes, serverLimit);
        return size == DefaultChunkBytes ? _chunker : new Chunker(size);
    }

    private static async Task<string> ComputeFileSha256Async(string path, CancellationToken ct)
    {
        await using var stream = new FileStream(
            path, FileMode.Open, FileAccess.Read, FileShare.ReadWrite, 81920, FileOptions.Asynchronous);
        return Convert.ToHexString(await SHA256.HashDataAsync(stream, ct)).ToLowerInvariant();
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
                _logger.LogWarning(exception, "Transient API failure, retry {Attempt}", attempt + 1);
                await Task.Delay(TimeSpan.FromSeconds(delays[attempt]), ct);
            }
            catch (HttpRequestException exception) when (attempt < delays.Length)
            {
                _logger.LogWarning(exception, "Network failure, retry {Attempt}", attempt + 1);
                await Task.Delay(TimeSpan.FromSeconds(delays[attempt]), ct);
            }
            catch (TaskCanceledException exception) when (!ct.IsCancellationRequested && attempt < delays.Length)
            {
                _logger.LogWarning(exception, "API timeout, retry {Attempt}", attempt + 1);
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

    private static IEnumerable<string> EnumerateFiles(string root, FolderConfig? config)
    {
        var includes = ParsePatterns(config?.IncludeRules);
        var excludes = ParsePatterns(config?.ExcludeRules);
        var extensions = ParsePatterns(config?.ExtensionFilters);

        foreach (var file in Directory.EnumerateFiles(root, "*", SearchOption.AllDirectories))
        {
            if (extensions.Count > 0 && !extensions.Any(pattern => GlobMatches(file, pattern)))
            {
                continue;
            }

            if (includes.Count > 0 && !includes.Any(pattern => GlobMatches(file, pattern)))
            {
                continue;
            }

            if (excludes.Any(pattern => GlobMatches(file, pattern)))
            {
                continue;
            }

            yield return file;
        }
    }

    private static List<string> ParsePatterns(string? value)
    {
        return string.IsNullOrWhiteSpace(value)
            ? []
            : value.Split([',', ';', '\n'], StringSplitOptions.TrimEntries | StringSplitOptions.RemoveEmptyEntries).ToList();
    }

    private static bool GlobMatches(string value, string pattern)
    {
        var relative = Path.IsPathRooted(pattern)
            ? value
            : Path.GetFileName(value);
        var escaped = Regex.Escape(pattern).Replace("\\*", ".*").Replace("\\?", ".");
        return Regex.IsMatch(relative, $"^{escaped}$", RegexOptions.IgnoreCase | RegexOptions.CultureInvariant);
    }
}
