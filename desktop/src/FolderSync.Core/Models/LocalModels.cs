namespace FolderSync.Core.Models;

public sealed record FolderConfig(
    long Id,
    string Path,
    string Mode,
    bool Enabled,
    string? IncludeRules,
    string? ExcludeRules,
    string? ExtensionFilters,
    DateTimeOffset? NextRunAt);

public sealed record LocalJob(
    long Id,
    string JobUuid,
    string? ApiJobUuid,
    long ConfigId,
    string Path,
    string Mode,
    string Status,
    DateTimeOffset NextRunAt,
    string? LastError,
    int Attempts);

public sealed record UploadRecord(
    string JobUuid,
    string RelativePath,
    string Sha256,
    int PlainSize,
    bool Uploaded);
