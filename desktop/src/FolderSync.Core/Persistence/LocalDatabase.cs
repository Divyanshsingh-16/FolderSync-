using FolderSync.Core.Models;
using Microsoft.Data.Sqlite;

namespace FolderSync.Core.Persistence;

/// <summary>
/// Local SQLite state owned by the Windows service. It survives restarts and
/// is the source of truth for pending work when the API is unreachable.
/// </summary>
public sealed class LocalDatabase : IDisposable
{
    private readonly string _connectionString;

    public LocalDatabase(string databasePath)
    {
        var full = Path.GetFullPath(databasePath);
        Directory.CreateDirectory(Path.GetDirectoryName(full)!);
        _connectionString = $"Data Source={full};Cache=Shared;Pooling=False";
        Initialize();
    }

    public string? GetSetting(string key)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT value FROM settings WHERE key = $key;";
        command.Parameters.AddWithValue("$key", key);
        return command.ExecuteScalar() as string;
    }

    public void SetSetting(string key, string value)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            INSERT INTO settings(key, value) VALUES ($key, $value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value;
            """;
        command.Parameters.AddWithValue("$key", key);
        command.Parameters.AddWithValue("$value", value);
        command.ExecuteNonQuery();
    }

    public long UpsertConfig(FolderConfig config)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            INSERT INTO sync_configs(path, mode, enabled, include_rules, exclude_rules, extension_filters, next_run_at)
            VALUES ($path, $mode, $enabled, $include, $exclude, $extensions, $next)
            ON CONFLICT(path, mode) DO UPDATE SET
                enabled = excluded."enabled", include_rules = excluded."include_rules",
                exclude_rules = excluded."exclude_rules", extension_filters = excluded."extension_filters",
                next_run_at = excluded."next_run_at";
            SELECT id FROM sync_configs WHERE path = $path AND mode = $mode;
            """;
        command.Parameters.AddWithValue("$path", config.Path);
        command.Parameters.AddWithValue("$mode", config.Mode);
        command.Parameters.AddWithValue("$enabled", config.Enabled ? 1 : 0);
        command.Parameters.AddWithValue("$include", (object?) config.IncludeRules ?? DBNull.Value);
        command.Parameters.AddWithValue("$exclude", (object?) config.ExcludeRules ?? DBNull.Value);
        command.Parameters.AddWithValue("$extensions", (object?) config.ExtensionFilters ?? DBNull.Value);
        command.Parameters.AddWithValue("$next", (object?) config.NextRunAt?.ToString("O") ?? DBNull.Value);
        var result = command.ExecuteScalar();
        return Convert.ToInt64(result);
    }

    public IReadOnlyList<FolderConfig> GetConfigs()
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT * FROM sync_configs ORDER BY id;";
        using var reader = command.ExecuteReader();
        var configs = new List<FolderConfig>();
        while (reader.Read())
        {
            configs.Add(new FolderConfig(
                reader.GetInt64(0),
                reader.GetString(1),
                reader.GetString(2),
                reader.GetInt32(3) == 1,
                reader.IsDBNull(4) ? null : reader.GetString(4),
                reader.IsDBNull(5) ? null : reader.GetString(5),
                reader.IsDBNull(6) ? null : reader.GetString(6),
                reader.IsDBNull(7) ? null : DateTimeOffset.Parse(reader.GetString(7))));
        }
        return configs;
    }

    public FolderConfig? FindConfig(string path, string mode)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT * FROM sync_configs WHERE path = $path AND mode = $mode LIMIT 1;";
        command.Parameters.AddWithValue("$path", path);
        command.Parameters.AddWithValue("$mode", mode);
        using var reader = command.ExecuteReader();
        return reader.Read() ? ReadConfig(reader) : null;
    }

    public FolderConfig? GetConfig(long id)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT * FROM sync_configs WHERE id = $id LIMIT 1;";
        command.Parameters.AddWithValue("$id", id);
        using var reader = command.ExecuteReader();
        return reader.Read() ? ReadConfig(reader) : null;
    }

    public bool SetConfigEnabled(long id, bool enabled)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "UPDATE sync_configs SET enabled = $enabled WHERE id = $id;";
        command.Parameters.AddWithValue("$enabled", enabled ? 1 : 0);
        command.Parameters.AddWithValue("$id", id);
        return command.ExecuteNonQuery() > 0;
    }

    public bool DeleteConfig(long id)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "DELETE FROM sync_configs WHERE id = $id;";
        command.Parameters.AddWithValue("$id", id);
        return command.ExecuteNonQuery() > 0;
    }

    private static FolderConfig ReadConfig(SqliteDataReader reader)
    {
        return new FolderConfig(
            reader.GetInt64(0),
            reader.GetString(1),
            reader.GetString(2),
            reader.GetInt32(3) == 1,
            reader.IsDBNull(4) ? null : reader.GetString(4),
            reader.IsDBNull(5) ? null : reader.GetString(5),
            reader.IsDBNull(6) ? null : reader.GetString(6),
            reader.IsDBNull(7) ? null : DateTimeOffset.Parse(reader.GetString(7)));
    }

    public void UpdateConfigNextRun(long configId, DateTimeOffset nextRunAt)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "UPDATE sync_configs SET next_run_at = $next WHERE id = $id;";
        command.Parameters.AddWithValue("$next", nextRunAt.ToString("O"));
        command.Parameters.AddWithValue("$id", configId);
        command.ExecuteNonQuery();
    }

    public void UpsertJob(LocalJob job)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            INSERT INTO jobs(job_uuid, api_job_uuid, config_id, path, mode, status, next_run_at, last_error, attempts)
            VALUES ($uuid, $api, $config, $path, $mode, $status, $next, $error, $attempts)
            ON CONFLICT(job_uuid) DO UPDATE SET api_job_uuid = excluded."api_job_uuid",
                status = excluded."status", next_run_at = excluded."next_run_at",
                last_error = excluded."last_error", attempts = excluded."attempts";
            """;
        command.Parameters.AddWithValue("$uuid", job.JobUuid);
        command.Parameters.AddWithValue("$api", (object?) job.ApiJobUuid ?? DBNull.Value);
        command.Parameters.AddWithValue("$config", job.ConfigId);
        command.Parameters.AddWithValue("$path", job.Path);
        command.Parameters.AddWithValue("$mode", job.Mode);
        command.Parameters.AddWithValue("$status", job.Status);
        command.Parameters.AddWithValue("$next", job.NextRunAt.ToString("O"));
        command.Parameters.AddWithValue("$error", (object?) job.LastError ?? DBNull.Value);
        command.Parameters.AddWithValue("$attempts", job.Attempts);
        command.ExecuteNonQuery();
    }

    public IReadOnlyList<LocalJob> GetActiveJobs()
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            SELECT id, job_uuid, api_job_uuid, config_id, path, mode, status, next_run_at, last_error, attempts
            FROM jobs WHERE status IN ('queued', 'running')
               OR (status = 'failed' AND attempts < 5)
            ORDER BY id;
            """;
        using var reader = command.ExecuteReader();
        return ReadJobs(reader);
    }

    public string? GetJobStatus(string jobUuid)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT status FROM jobs WHERE job_uuid = $uuid LIMIT 1;";
        command.Parameters.AddWithValue("$uuid", jobUuid);
        return command.ExecuteScalar() as string;
    }

    public int RecoverRunningJobs()
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "UPDATE jobs SET status = 'queued' WHERE status = 'running';";
        return command.ExecuteNonQuery();
    }

    public void CancelJob(string jobUuid)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "UPDATE jobs SET status = 'cancelled' WHERE job_uuid = $uuid;";
        command.Parameters.AddWithValue("$uuid", jobUuid);
        command.ExecuteNonQuery();
    }

    public void MarkUploaded(string jobUuid, string relativePath, string sha256, long plainSize)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            INSERT INTO uploads(job_uuid, relative_path, sha256, plain_size, uploaded)
            VALUES ($job, $path, $sha, $size, 1)
            ON CONFLICT(job_uuid, relative_path) DO UPDATE SET
                sha256 = excluded."sha256", plain_size = excluded."plain_size", uploaded = 1;
            """;
        command.Parameters.AddWithValue("$job", jobUuid);
        command.Parameters.AddWithValue("$path", relativePath);
        command.Parameters.AddWithValue("$sha", sha256);
        command.Parameters.AddWithValue("$size", plainSize);
        command.ExecuteNonQuery();
    }

    public (string Sha256, long PlainSize)? GetUploadedFile(string jobUuid, string relativePath)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            SELECT sha256, plain_size FROM uploads
            WHERE job_uuid = $job AND relative_path = $path AND uploaded = 1 LIMIT 1;
            """;
        command.Parameters.AddWithValue("$job", jobUuid);
        command.Parameters.AddWithValue("$path", relativePath);
        using var reader = command.ExecuteReader();
        return reader.Read()
            ? (reader.GetString(0), reader.GetInt64(1))
            : null;
    }

    public HashSet<string> GetUploadedHashes(string jobUuid)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "SELECT sha256 FROM uploads WHERE job_uuid = $job AND uploaded = 1;";
        command.Parameters.AddWithValue("$job", jobUuid);
        using var reader = command.ExecuteReader();
        var hashes = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
        while (reader.Read())
        {
            hashes.Add(reader.GetString(0));
        }
        return hashes;
    }

    public long GetDownloadOffset(string restoreUuid, string chunkSha256)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            SELECT offset_bytes FROM restore_downloads
            WHERE restore_uuid = $restore AND chunk_sha256 = $chunk LIMIT 1;
            """;
        command.Parameters.AddWithValue("$restore", restoreUuid);
        command.Parameters.AddWithValue("$chunk", chunkSha256);
        return command.ExecuteScalar() is long value ? value : 0;
    }

    public void SetDownloadOffset(string restoreUuid, string chunkSha256, long offset, long totalBytes)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            INSERT INTO restore_downloads(restore_uuid, chunk_sha256, offset_bytes, total_bytes, updated_at)
            VALUES ($restore, $chunk, $offset, $total, $updated)
            ON CONFLICT(restore_uuid, chunk_sha256) DO UPDATE SET
                offset_bytes = excluded."offset_bytes", total_bytes = excluded."total_bytes",
                updated_at = excluded."updated_at";
            """;
        command.Parameters.AddWithValue("$restore", restoreUuid);
        command.Parameters.AddWithValue("$chunk", chunkSha256);
        command.Parameters.AddWithValue("$offset", offset);
        command.Parameters.AddWithValue("$total", totalBytes);
        command.Parameters.AddWithValue("$updated", DateTimeOffset.UtcNow.ToString("O"));
        command.ExecuteNonQuery();
    }

    public void ClearDownloadOffsets(string restoreUuid)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "DELETE FROM restore_downloads WHERE restore_uuid = $restore;";
        command.Parameters.AddWithValue("$restore", restoreUuid);
        command.ExecuteNonQuery();
    }

    public IReadOnlyList<(string Timestamp, string Level, string Message, string? Detail)> GetActivityLogs(int limit = 100)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            SELECT timestamp, level, message, detail FROM activity_log
            ORDER BY id DESC LIMIT $limit;
            """;
        command.Parameters.AddWithValue("$limit", limit);
        using var reader = command.ExecuteReader();
        var logs = new List<(string, string, string, string?)>();
        while (reader.Read())
        {
            logs.Add((reader.GetString(0), reader.GetString(1), reader.GetString(2),
                reader.IsDBNull(3) ? null : reader.GetString(3)));
        }
        return logs;
    }

    public void Log(string level, string message, string? detail = null)
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = "INSERT INTO activity_log(timestamp, level, message, detail) VALUES ($ts, $level, $message, $detail);";
        command.Parameters.AddWithValue("$ts", DateTimeOffset.UtcNow.ToString("O"));
        command.Parameters.AddWithValue("$level", level);
        command.Parameters.AddWithValue("$message", message);
        command.Parameters.AddWithValue("$detail", (object?) detail ?? DBNull.Value);
        command.ExecuteNonQuery();
    }

    public void Dispose()
    {
        // Connections are short-lived and disposed per operation.
    }

    private SqliteConnection Open()
    {
        var connection = new SqliteConnection(_connectionString);
        connection.Open();
        return connection;
    }

    private void Initialize()
    {
        using var connection = Open();
        using var command = connection.CreateCommand();
        command.CommandText = """
            CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS sync_configs (
                id INTEGER PRIMARY KEY AUTOINCREMENT, path TEXT NOT NULL, mode TEXT NOT NULL,
                enabled INTEGER NOT NULL, include_rules TEXT, exclude_rules TEXT,
                extension_filters TEXT, next_run_at TEXT, UNIQUE(path, mode));
            CREATE TABLE IF NOT EXISTS jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT, job_uuid TEXT NOT NULL UNIQUE,
                api_job_uuid TEXT, config_id INTEGER NOT NULL, path TEXT NOT NULL, mode TEXT NOT NULL,
                status TEXT NOT NULL, next_run_at TEXT NOT NULL, last_error TEXT,
                attempts INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE IF NOT EXISTS uploads (
                job_uuid TEXT NOT NULL, relative_path TEXT NOT NULL, sha256 TEXT NOT NULL,
                plain_size INTEGER NOT NULL, uploaded INTEGER NOT NULL,
                PRIMARY KEY(job_uuid, relative_path));
            CREATE TABLE IF NOT EXISTS restore_downloads (
                restore_uuid TEXT NOT NULL, chunk_sha256 TEXT NOT NULL,
                offset_bytes INTEGER NOT NULL, total_bytes INTEGER NOT NULL,
                updated_at TEXT NOT NULL, PRIMARY KEY(restore_uuid, chunk_sha256));
            CREATE TABLE IF NOT EXISTS activity_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT, timestamp TEXT NOT NULL,
                level TEXT NOT NULL, message TEXT NOT NULL, detail TEXT);
            """;
        command.ExecuteNonQuery();
    }

    private static IReadOnlyList<LocalJob> ReadJobs(SqliteDataReader reader)
    {
        var jobs = new List<LocalJob>();
        while (reader.Read())
        {
            jobs.Add(new LocalJob(
                reader.GetInt64(0),
                reader.GetString(1),
                reader.IsDBNull(2) ? null : reader.GetString(2),
                reader.GetInt64(3),
                reader.GetString(4),
                reader.GetString(5),
                reader.GetString(6),
                DateTimeOffset.Parse(reader.GetString(7)),
                reader.IsDBNull(8) ? null : reader.GetString(8),
                reader.GetInt32(9)));
        }
        return jobs;
    }
}
