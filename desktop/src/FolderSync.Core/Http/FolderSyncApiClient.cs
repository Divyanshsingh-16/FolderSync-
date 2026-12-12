using System.Net.Http.Headers;
using System.Text;
using System.Text.Json;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;

namespace FolderSync.Core.Http;

/// <summary>
/// Client for the documented Laravel API contracts (routes/api.php,
/// docs/api/openapi.yaml). No request is faked locally.
/// </summary>
public sealed class FolderSyncApiClient
{
    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);

    private readonly HttpClient _http;
    private readonly ILogger<FolderSyncApiClient> _logger;
    private readonly string _apiPrefix;

    public FolderSyncApiClient(HttpClient http, IOptions<WorkerOptions> options, ILogger<FolderSyncApiClient> logger)
    {
        _http = http;
        _logger = logger;
        _apiPrefix = "/api/v1";

        var baseUrl = options.Value.ApiBaseUrl.TrimEnd('/') + "/";
        _http.BaseAddress = new Uri(baseUrl, UriKind.Absolute);
        _http.Timeout = TimeSpan.FromSeconds(options.Value.UploadTimeoutSeconds);
    }

    public void SetToken(string token)
    {
        _http.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", token);
    }

    /// <summary>
    /// Desktop clients must use the token endpoint. The session-based
    /// /auth/login route does not return a token for non-session clients.
    /// </summary>
    public async Task<LoginResponse> LoginAsync(
        string email,
        string password,
        string deviceName,
        CancellationToken ct)
    {
        var response = await PostAsync($"{_apiPrefix}/auth/token", new
        {
            email,
            password,
            device_name = deviceName,
        }, ct);
        return await ReadAsync<LoginResponse>(response, ct);
    }

    /// <summary>
    /// Exchanges the short-lived device:register token for a device token.
    /// The bootstrap token must already be set with <see cref="SetToken"/>.
    /// </summary>
    public async Task<DeviceRegistrationResponse> RegisterDeviceAsync(
        string deviceName,
        string machineFingerprintHash,
        string osVersion,
        string clientVersion,
        string? tenantUuid,
        CancellationToken ct)
    {
        var response = await PostAsync($"{_apiPrefix}/devices/register", new
        {
            device_name = deviceName,
            machine_fingerprint_hash = machineFingerprintHash,
            os_version = osVersion,
            client_version = clientVersion,
            tenant_uuid = tenantUuid,
        }, ct);
        return await ReadAsync<DeviceRegistrationResponse>(response, ct);
    }

    public async Task LogoutAsync(CancellationToken ct)
    {
        await PostNoContentAsync($"{_apiPrefix}/auth/logout", new { }, ct);
    }

    public void ClearToken()
    {
        _http.DefaultRequestHeaders.Authorization = null;
    }

    public async Task<IReadOnlyList<DeviceDto>> GetDevicesAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/devices", ct);
        var payload = await ReadAsync<DeviceListResponse>(response, ct);
        return payload.Data ?? [];
    }

    public async Task<SubscriptionDto?> GetSubscriptionAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/subscription", ct);
        var payload = await ReadAsync<SubscriptionResponse>(response, ct);
        return payload.Data;
    }

    public async Task<IReadOnlyList<BackupJobDto>> GetPendingJobsAsync(string deviceUuid, CancellationToken ct = default)
    {
        var response = await GetAsync($"{_apiPrefix}/devices/{Uri.EscapeDataString(deviceUuid)}/pending-jobs", ct);
        var payload = await ReadAsync<JobListResponse>(response, ct);
        return payload.Data ?? [];
    }

    public async Task<BackupJobDto> CreateJobAsync(
        string name,
        string deviceUuid,
        long expectedBytes,
        int expectedFiles,
        CancellationToken ct,
        string? idempotencyKey = null)
    {
        var response = await PostAsync(
            $"{_apiPrefix}/backup-jobs",
            new
            {
                name,
                device_id = deviceUuid,
                expected_bytes = expectedBytes,
                expected_files = expectedFiles,
            },
            ct,
            idempotencyKey ?? Guid.NewGuid().ToString("N"));
        var payload = await ReadAsync<JobResponse>(response, ct);
        return payload.Data ?? throw new ApiException("invalid_response", "The API did not return a job.", 502);
    }

    public async Task<JobResponse> GetJobAsync(string jobUuid, CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}", ct);
        return await ReadAsync<JobResponse>(response, ct);
    }

    public async Task<IReadOnlyList<string>> CheckMissingChunksAsync(string jobUuid, IEnumerable<string> hashes, CancellationToken ct)
    {
        var missing = new List<string>();
        foreach (var batch in hashes.Distinct().Chunk(500))
        {
            var response = await PostAsync(
                $"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/chunks/check",
                new { sha256 = batch },
                ct);
            var payload = await ReadAsync<ChunkCheckResponse>(response, ct);
            missing.AddRange(payload.Missing ?? []);
        }

        return missing;
    }

    public async Task UploadChunkAsync(
        string jobUuid,
        string sha256,
        byte[] compressed,
        int plainSize,
        CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Put,
            $"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/chunks/{Uri.EscapeDataString(sha256)}");
        request.Headers.TryAddWithoutValidation("X-Chunk-Plain-Size", plainSize.ToString());
        request.Headers.TryAddWithoutValidation("X-Chunk-Plain-Sha256", sha256);
        request.Content = new ByteArrayContent(compressed);
        request.Content.Headers.ContentType = new MediaTypeHeaderValue("application/octet-stream");
        await SendNoContentAsync(request, ct);
    }

    public async Task UploadManifestAsync(
        string jobUuid,
        IReadOnlyList<ManifestFileDto> files,
        CancellationToken ct)
    {
        await PostNoContentAsync(
            $"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/manifest",
            new { files },
            ct);
    }

    public async Task UploadFileAsync(
        string jobUuid,
        string relativePath,
        byte[] content,
        DateTimeOffset modifiedAt,
        CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Post,
            $"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/files");
        request.Headers.TryAddWithoutValidation("X-File-Path", relativePath);
        request.Headers.TryAddWithoutValidation("X-File-Modified-At", modifiedAt.ToString("O"));
        request.Content = new ByteArrayContent(content);
        request.Content.Headers.ContentType = new MediaTypeHeaderValue("application/octet-stream");
        await SendNoContentAsync(request, ct);
    }

    public async Task UploadFileAsync(
        string jobUuid,
        string relativePath,
        Stream content,
        DateTimeOffset modifiedAt,
        CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Post,
            $"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/files");
        request.Headers.TryAddWithoutValidation("X-File-Path", relativePath);
        request.Headers.TryAddWithoutValidation("X-File-Modified-At", modifiedAt.ToString("O"));
        request.Content = new StreamContent(content);
        request.Content.Headers.ContentType = new MediaTypeHeaderValue("application/octet-stream");
        await SendNoContentAsync(request, ct);
    }

    public async Task CompleteJobAsync(string jobUuid, CancellationToken ct)
    {
        await PostNoContentAsync($"{_apiPrefix}/backup-jobs/{Uri.EscapeDataString(jobUuid)}/complete", new { }, ct);
    }

    public async Task HeartbeatAsync(string deviceUuid, CancellationToken ct)
    {
        await PostNoContentAsync($"{_apiPrefix}/devices/{Uri.EscapeDataString(deviceUuid)}/heartbeat", new { }, ct);
    }

    public async Task<IReadOnlyList<TallyCompanyDto>> GetCompaniesAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/tally/companies", ct);
        return (await ReadAsync<CompanyListResponse>(response, ct)).Data ?? [];
    }

    public async Task<TallyCompanyDto> CreateCompanyAsync(
        string name,
        string deviceUuid,
        string dataPath,
        string? tallyVersion,
        string captureMethod,
        CancellationToken ct)
    {
        var response = await PostAsync($"{_apiPrefix}/tally/companies", new
        {
            name,
            device_id = deviceUuid,
            data_path = dataPath,
            tally_version = tallyVersion,
            preferred_capture_method = captureMethod,
        }, ct);
        return (await ReadAsync<DataEnvelope<TallyCompanyDto>>(response, ct)).Data
            ?? throw new ApiException("invalid_response", "The API did not return a Tally company.", 502);
    }

    public async Task<IReadOnlyList<BackupScheduleDto>> GetSchedulesAsync(string companyUuid, CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/tally/companies/{Uri.EscapeDataString(companyUuid)}/schedules", ct);
        return (await ReadAsync<ScheduleListResponse>(response, ct)).Data ?? [];
    }

    public async Task<BackupScheduleDto> CreateScheduleAsync(
        string companyUuid,
        string cronExpression,
        string timezone,
        string captureMethod,
        CancellationToken ct)
    {
        var response = await PostAsync(
            $"{_apiPrefix}/tally/companies/{Uri.EscapeDataString(companyUuid)}/schedules",
            new { cron_expression = cronExpression, timezone, capture_method = captureMethod },
            ct);
        return (await ReadAsync<DataEnvelope<BackupScheduleDto>>(response, ct)).Data
            ?? throw new ApiException("invalid_response", "The API did not return a schedule.", 502);
    }

    public async Task<IReadOnlyList<BackupHistoryDto>> GetBackupHistoryAsync(string companyUuid, CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/tally/companies/{Uri.EscapeDataString(companyUuid)}/backups", ct);
        return (await ReadAsync<BackupHistoryResponse>(response, ct)).Data ?? [];
    }

    public async Task<BackupJobDto> StartTallyBackupAsync(
        string companyUuid,
        string captureMethod,
        bool tallyClosedAttested,
        bool activityDetected,
        CancellationToken ct)
    {
        var response = await PostAsync(
            $"{_apiPrefix}/tally/companies/{Uri.EscapeDataString(companyUuid)}/backups",
            new
            {
                capture_method = captureMethod,
                tally_closed_attested = tallyClosedAttested,
                activity_detected = activityDetected,
            },
            ct,
            Guid.NewGuid().ToString("N"));
        return (await ReadAsync<JobResponse>(response, ct)).Data
            ?? throw new ApiException("invalid_response", "The API did not return a backup job.", 502);
    }

    public async Task<IReadOnlyList<RestoreDto>> GetRestoresAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/tally/restores", ct);
        return (await ReadAsync<RestoreListResponse>(response, ct)).Data ?? [];
    }

    public async Task<RestoreDto> CreateRestoreAsync(
        string snapshotUuid,
        string mode,
        string targetPath,
        bool tallyClosedAttested,
        CancellationToken ct,
        IReadOnlyList<long>? fileIds = null)
    {
        var response = await PostAsync($"{_apiPrefix}/tally/restores", new
        {
            snapshot_uuid = snapshotUuid,
            mode,
            target_path = targetPath,
            file_ids = fileIds,
            tally_closed_attested = tallyClosedAttested,
            warn_acknowledged = true,
        }, ct);
        return (await ReadAsync<DataEnvelope<RestoreDto>>(response, ct)).Data
            ?? throw new ApiException("invalid_response", "The API did not return a restore.", 502);
    }

    public async Task<IReadOnlyList<SnapshotFileDto>> GetSnapshotFilesAsync(string snapshotUuid, CancellationToken ct)
    {
        var response = await GetAsync(
            $"{_apiPrefix}/snapshots/{Uri.EscapeDataString(snapshotUuid)}/files", ct);
        var payload = await ReadAsync<SnapshotFileListResponse>(response, ct);
        return payload.Data ?? [];
    }

    public async Task<byte[]> DownloadChunkAsync(string snapshotUuid, string sha256, CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Get,
            $"{_apiPrefix}/snapshots/{Uri.EscapeDataString(snapshotUuid)}/chunks/{Uri.EscapeDataString(sha256)}");
        using var response = await SendAsync(request, ct);
        return await response.Content.ReadAsByteArrayAsync(ct);
    }

    /// <summary>
    /// Downloads a chunk with an HTTP Range request. Returns the bytes received
    /// plus the server-declared total and the exact covered range so the caller
    /// can persist progress and resume after a restart.
    /// </summary>
    public async Task<ChunkRangeResult> DownloadChunkRangeAsync(
        string snapshotUuid,
        string sha256,
        long offset,
        CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Get,
            $"{_apiPrefix}/snapshots/{Uri.EscapeDataString(snapshotUuid)}/chunks/{Uri.EscapeDataString(sha256)}");
        request.Headers.Range = new System.Net.Http.Headers.RangeHeaderValue(offset, null);
        using var response = await SendAsync(request, ct);
        var bytes = await response.Content.ReadAsByteArrayAsync(ct);

        if (response.StatusCode != System.Net.HttpStatusCode.PartialContent || response.Content.Headers.ContentRange is null)
        {
            // Server ignored the range: treat as a complete body starting at zero.
            return new ChunkRangeResult(bytes, bytes.Length, 0, bytes.Length);
        }

        var range = response.Content.Headers.ContentRange;
        return new ChunkRangeResult(bytes, range.Length ?? bytes.Length, range.From ?? 0, range.To ?? (range.From ?? 0) + bytes.Length - 1);
    }

    public async Task BeginRestoreAsync(string restoreUuid, CancellationToken ct)
    {
        await PostNoContentAsync($"{_apiPrefix}/tally/restores/{Uri.EscapeDataString(restoreUuid)}/begin", new { }, ct);
    }

    public async Task CompleteRestoreAsync(string restoreUuid, int restoredFiles, CancellationToken ct)
    {
        await PostNoContentAsync(
            $"{_apiPrefix}/tally/restores/{Uri.EscapeDataString(restoreUuid)}/complete",
            new { verification_result = "passed", restored_files = restoredFiles },
            ct);
    }

    public async Task FailRestoreAsync(string restoreUuid, string errorCode, CancellationToken ct)
    {
        await PostNoContentAsync(
            $"{_apiPrefix}/tally/restores/{Uri.EscapeDataString(restoreUuid)}/fail",
            new { error_code = errorCode },
            ct);
    }

    public async Task<IReadOnlyList<FolderConfigDto>> GetFoldersAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/folders", ct);
        var payload = await ReadAsync<FolderConfigListResponse>(response, ct);
        return payload.Data ?? [];
    }

    public async Task StartFolderSyncAsync(
        string folderUuid,
        IReadOnlyList<object> files,
        CancellationToken ct)
    {
        await PostNoContentAsync(
            $"{_apiPrefix}/folders/{Uri.EscapeDataString(folderUuid)}/sync-runs",
            new { files },
            ct);
    }

    public async Task<IReadOnlyList<FolderSyncConflictDto>> GetConflictsAsync(string folderUuid, CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/folders/{Uri.EscapeDataString(folderUuid)}/conflicts", ct);
        var payload = await ReadAsync<FolderSyncConflictListResponse>(response, ct);
        return payload.Data ?? [];
    }

    public async Task ResolveConflictAsync(string folderUuid, string conflictUuid, string resolution, CancellationToken ct)
    {
        await PostNoContentAsync(
            $"{_apiPrefix}/folders/{Uri.EscapeDataString(folderUuid)}/conflicts/{Uri.EscapeDataString(conflictUuid)}/resolve",
            new { resolution },
            ct);
    }

    public async Task<IReadOnlyList<SnapshotDto>> GetSnapshotsAsync(CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/snapshots", ct);
        return (await ReadAsync<SnapshotListResponse>(response, ct)).Data ?? [];
    }

    public async Task<DeviceDto?> GetDeviceAsync(string deviceUuid, CancellationToken ct)
    {
        var response = await GetAsync($"{_apiPrefix}/devices/{Uri.EscapeDataString(deviceUuid)}", ct);
        return (await ReadAsync<DeviceResponse>(response, ct)).Data;
    }

    private async Task<HttpResponseMessage> GetAsync(string path, CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Get, path);
        return await SendAsync(request, ct);
    }

    private async Task<HttpResponseMessage> PostAsync(string path, object body, CancellationToken ct, string? idempotencyKey = null)
    {
        using var request = new HttpRequestMessage(HttpMethod.Post, path)
        {
            Content = new StringContent(JsonSerializer.Serialize(body, Json), Encoding.UTF8, "application/json"),
        };
        if (idempotencyKey is not null)
        {
            request.Headers.TryAddWithoutValidation("X-Idempotency-Key", idempotencyKey);
        }
        return await SendAsync(request, ct);
    }

    private async Task PostNoContentAsync(string path, object body, CancellationToken ct)
    {
        using var request = new HttpRequestMessage(HttpMethod.Post, path)
        {
            Content = new StringContent(JsonSerializer.Serialize(body, Json), Encoding.UTF8, "application/json"),
        };
        await SendNoContentAsync(request, ct);
    }

    private async Task SendNoContentAsync(HttpRequestMessage request, CancellationToken ct)
    {
        using var response = await SendAsync(request, ct);
    }

    private async Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken ct)
    {
        var response = await _http.SendAsync(request, ct);

        if (response.IsSuccessStatusCode)
        {
            return response;
        }

        var status = (int) response.StatusCode;
        string? code = null;
        string? detail = null;

        try
        {
            var body = await response.Content.ReadAsStringAsync(ct);
            var problem = JsonSerializer.Deserialize<ApiProblem>(body, Json);
            code = problem?.Code;
            detail = problem?.Detail ?? problem?.Message ?? problem?.Title;
        }
        catch (JsonException exception)
        {
            _logger.LogWarning(exception, "Could not parse API error response for {Path}", request.RequestUri);
        }
        finally
        {
            response.Dispose();
        }

        throw new ApiException(code ?? $"http_{status}", detail ?? $"API request failed with status {status}.", status);
    }

    private static async Task<T> ReadAsync<T>(HttpResponseMessage response, CancellationToken ct)
    {
        using (response)
        {
            var body = await response.Content.ReadAsStringAsync(ct);
            return JsonSerializer.Deserialize<T>(body, Json)
                ?? throw new ApiException("invalid_response", "The API returned an empty response.", 502);
        }
    }
}
