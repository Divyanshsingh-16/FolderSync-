using System.IO.Pipes;
using System.Security.AccessControl;
using System.Security.Principal;
using System.Text.Json;
using FolderSync.Core.Files;
using FolderSync.Core.Http;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Core.Security;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;

namespace FolderSync.Worker;

/// <summary>
/// Secured named-pipe IPC. Only the current user, SYSTEM and Administrators
/// may connect; the UI never supplies an unvalidated filesystem path.
/// </summary>
public sealed class WorkerIpcServer : BackgroundService
{
    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);

    private readonly IServiceScopeFactory _scopeFactory;
    private readonly LocalDatabase _database;
    private readonly WorkerOptions _options;
    private readonly ILogger<WorkerIpcServer> _logger;

    private sealed record LoginPayload(string Email, string Password, string? DeviceUuid);
    private sealed record FolderPayload(string Path, string Mode, string? Include, string? Exclude, string? Extensions);
    private sealed record CancelPayload(string JobUuid);

    public WorkerIpcServer(
        IServiceScopeFactory scopeFactory,
        LocalDatabase database,
        IOptions<WorkerOptions> options,
        ILogger<WorkerIpcServer> logger)
    {
        _scopeFactory = scopeFactory;
        _database = database;
        _options = options.Value;
        _logger = logger;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        _logger.LogInformation("FolderSync IPC server listening on {Pipe}", _options.PipeName);

        while (!stoppingToken.IsCancellationRequested)
        {
            await using var pipe = CreatePipe();

            try
            {
                await pipe.WaitForConnectionAsync(stoppingToken);
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                break;
            }

            try
            {
                var request = await JsonSerializer.DeserializeAsync<IpcRequest>(pipe, Json, stoppingToken);
                var response = request is null
                    ? IpcResponse.Fail("The request was empty.")
                    : await HandleAsync(request, stoppingToken);
                await JsonSerializer.SerializeAsync(pipe, response, Json, stoppingToken);
                await pipe.FlushAsync(stoppingToken);
            }
            catch (Exception exception)
            {
                _logger.LogError(exception, "IPC request failed");
            }
        }
    }

    private NamedPipeServerStream CreatePipe()
    {
        var pipe = new NamedPipeServerStream(
            _options.PipeName,
            PipeDirection.InOut,
            1,
            PipeTransmissionMode.Byte,
            PipeOptions.Asynchronous);

        if (OperatingSystem.IsWindows())
        {
            var security = new PipeSecurity();
            var current = WindowsIdentity.GetCurrent();
            if (current.User is not null)
            {
                security.AddAccessRule(new PipeAccessRule(current.User, PipeAccessRights.ReadWrite, AccessControlType.Allow));
            }
            security.AddAccessRule(new PipeAccessRule(
                new SecurityIdentifier(WellKnownSidType.LocalSystemSid, null),
                PipeAccessRights.FullControl, AccessControlType.Allow));
            security.AddAccessRule(new PipeAccessRule(
                new SecurityIdentifier(WellKnownSidType.BuiltinAdministratorsSid, null),
                PipeAccessRights.FullControl, AccessControlType.Allow));
            pipe.SetAccessControl(security);
        }

        return pipe;
    }

    private async Task<IpcResponse> HandleAsync(IpcRequest request, CancellationToken ct)
    {
        switch (request.Command)
        {
            case IpcCommands.Ping:
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(new { status = "running" }, Json));

            case IpcCommands.Login:
            {
                var payload = Deserialize<LoginPayload>(request);
                if (payload is null || string.IsNullOrWhiteSpace(payload.Email) || string.IsNullOrWhiteSpace(payload.Password))
                {
                    return IpcResponse.Fail("Email and password are required.");
                }

                using var scope = _scopeFactory.CreateScope();
                var api = scope.ServiceProvider.GetRequiredService<FolderSyncApiClient>();
                var login = await api.LoginAsync(payload.Email, payload.Password, ct);
                _database.SetSetting("access_token", CredentialStore.Protect(login.Token));

                var deviceUuid = payload.DeviceUuid;
                if (string.IsNullOrWhiteSpace(deviceUuid))
                {
                    api.SetToken(login.Token);
                    var devices = await api.GetDevicesAsync(ct);
                    deviceUuid = devices.FirstOrDefault()?.Uuid;
                }

                if (string.IsNullOrWhiteSpace(deviceUuid))
                {
                    return IpcResponse.Fail("No registered device was found for this account.");
                }

                _database.SetSetting("device_uuid", deviceUuid);
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(new { authenticated = true }, Json));
            }

            case IpcCommands.AddFolder:
            {
                var payload = Deserialize<FolderPayload>(request);
                if (payload is null)
                {
                    return IpcResponse.Fail("A folder configuration is required.");
                }

                string validated;
                try
                {
                    validated = PathValidator.NormalizeAndValidate(payload.Path);
                }
                catch (ArgumentException exception)
                {
                    return IpcResponse.Fail(exception.Message);
                }

                var id = _database.UpsertConfig(new FolderConfig(
                    0, validated, payload.Mode, true, payload.Include, payload.Exclude, payload.Extensions, null));
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(new { id }, Json));
            }

            case IpcCommands.CancelJob:
            {
                var payload = Deserialize<CancelPayload>(request);
                if (payload is null || string.IsNullOrWhiteSpace(payload.JobUuid))
                {
                    return IpcResponse.Fail("A job UUID is required.");
                }

                _database.CancelJob(payload.JobUuid);
                return IpcResponse.Ok();
            }

            case IpcCommands.GetStatus:
            {
                var jobs = _database.GetActiveJobs();
                var data = new
                {
                    active_jobs = jobs.Count,
                    authenticated = _database.GetSetting("access_token") is not null,
                    last_error = jobs.FirstOrDefault(j => j.LastError is not null)?.LastError,
                };
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(data, Json));
            }

            default:
                return IpcResponse.Fail($"Unknown command: {request.Command}");
        }
    }

    private static T? Deserialize<T>(IpcRequest request)
        where T : class
    {
        return request.Payload.HasValue
            ? request.Payload.Value.Deserialize<T>(Json)
            : null;
    }
}
