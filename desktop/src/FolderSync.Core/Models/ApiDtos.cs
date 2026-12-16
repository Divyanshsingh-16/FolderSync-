using System.Text.Json.Serialization;

namespace FolderSync.Core.Models;

public sealed record DataEnvelope<T>(
    [property: JsonPropertyName("data")] T? Data);

public sealed record ApiProblem(
    [property: JsonPropertyName("code")] string? Code,
    [property: JsonPropertyName("title")] string? Title,
    [property: JsonPropertyName("detail")] string? Detail,
    [property: JsonPropertyName("message")] string? Message);

public sealed record TokenResponse(
    [property: JsonPropertyName("token")] string Token);

public sealed record UserDto(
    [property: JsonPropertyName("id")] long Id,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("email")] string? Email);

public sealed record LoginResponse(
    [property: JsonPropertyName("token")] string Token,
    [property: JsonPropertyName("user")] UserDto? User,
    [property: JsonPropertyName("expires_in_seconds")] int ExpiresInSeconds = 0);

public sealed record DeviceRegistrationResponse(
    [property: JsonPropertyName("device")] DeviceDto? Device,
    [property: JsonPropertyName("token")] string Token,
    [property: JsonPropertyName("abilities")] List<string>? Abilities,
    [property: JsonPropertyName("expires_in_seconds")] int ExpiresInSeconds = 0);

public sealed record PlanDto(
    [property: JsonPropertyName("code")] string? Code,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("storage_bytes")] long StorageBytes,
    [property: JsonPropertyName("max_devices")] int MaxDevices,
    [property: JsonPropertyName("features")] Dictionary<string, bool>? Features);

public sealed record UsageDto(
    [property: JsonPropertyName("used_bytes")] long UsedBytes,
    [property: JsonPropertyName("snapshot_count")] int SnapshotCount);

public sealed record SubscriptionDto(
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("plan")] PlanDto? Plan,
    [property: JsonPropertyName("usage")] UsageDto? Usage,
    [property: JsonPropertyName("storage_usage")] UsageDto? StorageUsage)
{
    public bool AllowsBackups => Status is "active" or "trialing";

    public long StorageQuotaBytes => Plan?.StorageBytes ?? 0;

    public long UsedBytes => (Usage ?? StorageUsage)?.UsedBytes ?? 0;
}

public sealed record SubscriptionResponse(
    [property: JsonPropertyName("data")] SubscriptionDto? Data)
{
    public SubscriptionDto? Value => Data;
}

public sealed record DeviceDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("last_seen_at")] DateTimeOffset? LastSeenAt);

public sealed record DeviceListResponse(
    [property: JsonPropertyName("data")] List<DeviceDto>? Data);

public sealed record BackupJobDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("file_count")] int FileCount,
    [property: JsonPropertyName("total_bytes")] long TotalBytes,
    [property: JsonPropertyName("capture_method")] string? CaptureMethod,
    [property: JsonPropertyName("error_code")] string? ErrorCode,
    [property: JsonPropertyName("expires_at")] DateTimeOffset? ExpiresAt,
    [property: JsonPropertyName("created_at")] DateTimeOffset? CreatedAt);

public sealed record JobLimitsDto(
    [property: JsonPropertyName("max_chunk_bytes")] int MaxChunkBytes,
    [property: JsonPropertyName("max_manifest_bytes")] int MaxManifestBytes,
    [property: JsonPropertyName("check_batch_size")] int CheckBatchSize);

public sealed record JobResponse(
    [property: JsonPropertyName("data")] BackupJobDto? Data,
    [property: JsonPropertyName("limits")] JobLimitsDto? Limits);

public sealed record ManifestChunkDto(
    [property: JsonPropertyName("sha256")] string Sha256,
    [property: JsonPropertyName("size")] int Size);

public sealed record ManifestFileDto(
    [property: JsonPropertyName("path")] string Path,
    [property: JsonPropertyName("sha256")] string Sha256,
    [property: JsonPropertyName("size")] long Size,
    [property: JsonPropertyName("modified_at")] string? ModifiedAt,
    [property: JsonPropertyName("chunks")] IReadOnlyList<ManifestChunkDto> Chunks);

public sealed record JobListResponse(
    [property: JsonPropertyName("data")] List<BackupJobDto>? Data);

public sealed record ChunkRangeResult(byte[] Bytes, long Total, long From, long To);

public sealed record ChunkCheckResponse(
    [property: JsonPropertyName("missing")] List<string>? Missing);

public sealed record ChunkUploadResponse(
    [property: JsonPropertyName("stored")] bool Stored,
    [property: JsonPropertyName("deduplicated")] bool Deduplicated,
    [property: JsonPropertyName("sha256")] string? Sha256);

public sealed record TallyCompanyDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("device_uuid")] string? DeviceUuid,
    [property: JsonPropertyName("status")] string? Status);

public sealed record CompanyListResponse(
    [property: JsonPropertyName("data")] List<TallyCompanyDto>? Data);

public sealed record CompanyResponse(
    [property: JsonPropertyName("data")] TallyCompanyDto? Data);

public sealed record BackupHistoryDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("name")] string? Name,
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("capture_method")] string? CaptureMethod,
    [property: JsonPropertyName("tally_closed_attested")] bool TallyClosedAttested,
    [property: JsonPropertyName("activity_detected")] bool ActivityDetected,
    [property: JsonPropertyName("snapshot_uuid")] string? SnapshotUuid,
    [property: JsonPropertyName("created_at")] DateTimeOffset? CreatedAt);

public sealed record BackupHistoryResponse(
    [property: JsonPropertyName("data")] List<BackupHistoryDto>? Data);

public sealed record BackupScheduleDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("cron_expression")] string? CronExpression,
    [property: JsonPropertyName("timezone")] string? Timezone,
    [property: JsonPropertyName("capture_method")] string? CaptureMethod,
    [property: JsonPropertyName("enabled")] bool Enabled,
    [property: JsonPropertyName("next_run_at")] DateTimeOffset? NextRunAt,
    [property: JsonPropertyName("last_run_at")] DateTimeOffset? LastRunAt,
    [property: JsonPropertyName("device_uuid")] string? DeviceUuid);

public sealed record ScheduleListResponse(
    [property: JsonPropertyName("data")] List<BackupScheduleDto>? Data);

public sealed record SnapshotFileDto(
    [property: JsonPropertyName("id")] long Id,
    [property: JsonPropertyName("path")] string Path,
    [property: JsonPropertyName("sha256")] string? Sha256,
    [property: JsonPropertyName("size_bytes")] long SizeBytes,
    [property: JsonPropertyName("chunks")] List<ManifestChunkDto>? Chunks);

public sealed record SnapshotFileListResponse(
    [property: JsonPropertyName("data")] List<SnapshotFileDto>? Data);

public sealed record FolderConfigDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("name")] string Name,
    [property: JsonPropertyName("path")] string Path,
    [property: JsonPropertyName("mode")] string Mode);

public sealed record FolderConfigListResponse(
    [property: JsonPropertyName("data")] List<FolderConfigDto>? Data);

public sealed record FolderSyncConflictDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("folder_uuid")] string? FolderUuid,
    [property: JsonPropertyName("relative_path")] string RelativePath,
    [property: JsonPropertyName("resolution")] string? Resolution,
    [property: JsonPropertyName("local_modified_at")] DateTimeOffset? LocalModifiedAt,
    [property: JsonPropertyName("remote_modified_at")] DateTimeOffset? RemoteModifiedAt);

public sealed record FolderSyncConflictListResponse(
    [property: JsonPropertyName("data")] List<FolderSyncConflictDto>? Data);

public sealed record RestoreDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("snapshot_uuid")] string? SnapshotUuid,
    [property: JsonPropertyName("mode")] string? Mode,
    [property: JsonPropertyName("target_path")] string? TargetPath,
    [property: JsonPropertyName("file_ids")] List<long>? FileIds,
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("verification_result")] string? VerificationResult,
    [property: JsonPropertyName("original_preserved")] bool OriginalPreserved,
    [property: JsonPropertyName("completed_at")] DateTimeOffset? CompletedAt,
    [property: JsonPropertyName("restored_files")] int? RestoredFiles);

public sealed record RestoreListResponse(
    [property: JsonPropertyName("data")] List<RestoreDto>? Data);

public sealed record SnapshotDto(
    [property: JsonPropertyName("uuid")] string Uuid,
    [property: JsonPropertyName("status")] string? Status,
    [property: JsonPropertyName("file_count")] int FileCount,
    [property: JsonPropertyName("chunk_count")] int ChunkCount,
    [property: JsonPropertyName("total_bytes")] long TotalBytes,
    [property: JsonPropertyName("stored_bytes")] long StoredBytes,
    [property: JsonPropertyName("legal_hold")] bool LegalHold,
    [property: JsonPropertyName("created_at")] DateTimeOffset? CreatedAt);

public sealed record SnapshotListResponse(
    [property: JsonPropertyName("data")] List<SnapshotDto>? Data);

public sealed record DeviceResponse(
    [property: JsonPropertyName("data")] DeviceDto? Data);
