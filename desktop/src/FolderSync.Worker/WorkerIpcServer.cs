using System.ComponentModel;
using System.IO.Pipes;
using System.Runtime.InteropServices;
using System.Runtime.Versioning;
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
using Microsoft.Win32.SafeHandles;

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

    private sealed record LoginPayload(string Token, string? DeviceUuid, string? UserName);
    private sealed record FolderPayload(string Path, string Mode, string? Include, string? Exclude, string? Extensions);
    private sealed record CancelPayload(string JobUuid);
    private sealed record FolderIdPayload(long Id, bool? Enabled);
    private sealed record ConflictPayload(string FolderUuid);
    private sealed record ResolveConflictPayload(string FolderUuid, string ConflictUuid, string Resolution);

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

            using var requestTimeout = new CancellationTokenSource(IpcTimeouts.Request);
            using var linked = CancellationTokenSource.CreateLinkedTokenSource(stoppingToken, requestTimeout.Token);
            try
            {
                var response = await ReadAndHandleAsync(pipe, linked.Token);
                var responsePayload = JsonSerializer.SerializeToUtf8Bytes(response, Json);
                await IpcFraming.WriteMessageAsync(pipe, responsePayload, linked.Token);
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                break;
            }
            catch (IOException exception)
            {
                _logger.LogDebug(exception, "IPC client disconnected");
            }
            catch (Exception exception)
            {
                _logger.LogError(exception, "IPC request failed");
                await TryWriteErrorAsync(pipe, "The request could not be processed.");
            }
        }
    }

    private async Task TryWriteErrorAsync(PipeStream pipe, string error)
    {
        try
        {
            using var timeout = new CancellationTokenSource(IpcTimeouts.ErrorResponse);
            var payload = JsonSerializer.SerializeToUtf8Bytes(IpcResponse.Fail(error), Json);
            await IpcFraming.WriteMessageAsync(pipe, payload, timeout.Token);
        }
        catch (Exception exception)
        {
            _logger.LogDebug(exception, "Could not send IPC error response");
        }
    }

    private const uint PipeAccessDuplex = 0x00000003;
    private const uint FileFlagOverlapped = 0x40000000;
    private const uint PipeTypeByte = 0x00000000;
    private const uint PipeReadModeByte = 0x00000000;
    private const uint PipeWait = 0x00000000;

    [StructLayout(LayoutKind.Sequential)]
    private struct SecurityAttributes
    {
        public int Length;
        public IntPtr SecurityDescriptor;
        [MarshalAs(UnmanagedType.Bool)]
        public bool InheritHandle;
    }

    [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
    private static extern SafePipeHandle CreateNamedPipe(
        string lpName,
        uint dwOpenMode,
        uint dwPipeMode,
        uint nMaxInstances,
        uint nOutBufferSize,
        uint nInBufferSize,
        uint nDefaultTimeOut,
        IntPtr lpSecurityAttributes);

    /// <summary>
    /// Builds the DACL applied when the pipe is created. Only the service
    /// identity, SYSTEM and Administrators are allowed; Everyone,
    /// Authenticated Users and Anonymous are never granted access.
    /// </summary>
    [SupportedOSPlatform("windows")]
    public static PipeSecurity BuildPipeSecurity(IEnumerable<string>? allowedClientSids = null)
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

        foreach (var value in allowedClientSids ?? [])
        {
            if (string.IsNullOrWhiteSpace(value))
            {
                continue;
            }

            var sid = new SecurityIdentifier(value);
            if (IsBroadSid(sid))
            {
                throw new ArgumentException($"Broad SID '{value}' cannot be granted IPC access.", nameof(allowedClientSids));
            }

            security.AddAccessRule(new PipeAccessRule(sid, PipeAccessRights.ReadWrite, AccessControlType.Allow));
        }

        return security;
    }

    [SupportedOSPlatform("windows")]
    private static bool IsBroadSid(SecurityIdentifier sid)
    {
        return sid.IsWellKnown(WellKnownSidType.WorldSid)
            || sid.IsWellKnown(WellKnownSidType.AuthenticatedUserSid)
            || sid.IsWellKnown(WellKnownSidType.AnonymousSid)
            || sid.IsWellKnown(WellKnownSidType.BuiltinUsersSid)
            || sid.IsWellKnown(WellKnownSidType.NetworkSid)
            || sid.IsWellKnown(WellKnownSidType.InteractiveSid)
            || sid.IsWellKnown(WellKnownSidType.BuiltinGuestsSid);
    }

    private NamedPipeServerStream CreatePipe()
    {
        if (OperatingSystem.IsWindows())
        {
            return CreateWindowsPipe();
        }

        return new NamedPipeServerStream(
            _options.PipeName,
            PipeDirection.InOut,
            1,
            PipeTransmissionMode.Byte,
            PipeOptions.Asynchronous);
    }

    [SupportedOSPlatform("windows")]
    private NamedPipeServerStream CreateWindowsPipe()
    {
        // Apply the DACL at creation time: post-creation SetAccessControl fails
        // because the server handle does not carry WRITE_DAC for standard users.
        var descriptor = BuildPipeSecurity(_options.AllowedClientSids).GetSecurityDescriptorBinaryForm();
        var descriptorPointer = Marshal.AllocHGlobal(descriptor.Length);
        try
        {
            Marshal.Copy(descriptor, 0, descriptorPointer, descriptor.Length);
            var attributes = new SecurityAttributes
            {
                Length = Marshal.SizeOf<SecurityAttributes>(),
                SecurityDescriptor = descriptorPointer,
                InheritHandle = false,
            };
            var attributesPointer = Marshal.AllocHGlobal(attributes.Length);
            try
            {
                Marshal.StructureToPtr(attributes, attributesPointer, false);
                var handle = CreateNamedPipe(
                    $@"\\.\pipe\{_options.PipeName}",
                    PipeAccessDuplex | FileFlagOverlapped,
                    PipeTypeByte | PipeReadModeByte | PipeWait,
                    1,
                    4096,
                    4096,
                    0,
                    attributesPointer);
                var error = Marshal.GetLastWin32Error();
                if (handle.IsInvalid)
                {
                    handle.Dispose();
                    throw new Win32Exception(error, $"Could not create named pipe '{_options.PipeName}'.");
                }

                try
                {
                    return new NamedPipeServerStream(PipeDirection.InOut, true, false, handle);
                }
                catch
                {
                    handle.Dispose();
                    throw;
                }
            }
            finally
            {
                Marshal.FreeHGlobal(attributesPointer);
            }
        }
        finally
        {
            Marshal.FreeHGlobal(descriptorPointer);
        }
    }

    /// <summary>
    /// Reads one framed request and produces a controlled response. Malformed
    /// or empty requests never propagate as service failures.
    /// </summary>
    public async Task<IpcResponse> ReadAndHandleAsync(Stream stream, CancellationToken ct)
    {
        try
        {
            var payload = await IpcFraming.ReadMessageAsync(stream, ct);
            var request = JsonSerializer.Deserialize<IpcRequest>(payload, Json);
            return request is null
                ? IpcResponse.Fail("The request was empty.")
                : await HandleAsync(request, ct);
        }
        catch (JsonException)
        {
            return IpcResponse.Fail("Invalid JSON request.");
        }
        catch (InvalidDataException exception)
        {
            return IpcResponse.Fail(exception.Message);
        }
        catch (EndOfStreamException exception)
        {
            return IpcResponse.Fail(exception.Message);
        }
    }

    private FolderSyncApiClient CreateAuthenticatedApi(IServiceScope scope)
    {
        var api = scope.ServiceProvider.GetRequiredService<FolderSyncApiClient>();
        var stored = _database.GetSetting("access_token");
        if (!string.IsNullOrWhiteSpace(stored))
        {
            api.SetToken(CredentialStore.Unprotect(stored));
        }

        return api;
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
                if (payload is null || string.IsNullOrWhiteSpace(payload.Token))
                {
                    return IpcResponse.Fail("A device token is required.");
                }

                if (string.IsNullOrWhiteSpace(payload.DeviceUuid))
                {
                    return IpcResponse.Fail("No registered device was found for this account.");
                }

                _database.SetSetting("access_token", CredentialStore.Protect(payload.Token));
                _database.SetSetting("device_uuid", payload.DeviceUuid);
                if (!string.IsNullOrWhiteSpace(payload.UserName))
                {
                    _database.SetSetting("user_name", payload.UserName);
                }

                return IpcResponse.Ok(JsonSerializer.SerializeToElement(
                    new { authenticated = true, device_uuid = payload.DeviceUuid }, Json));
            }

            case IpcCommands.Logout:
            {
                using var scope = _scopeFactory.CreateScope();
                var api = scope.ServiceProvider.GetRequiredService<FolderSyncApiClient>();
                var stored = _database.GetSetting("access_token");
                if (!string.IsNullOrWhiteSpace(stored))
                {
                    try
                    {
                        api.SetToken(CredentialStore.Unprotect(stored));
                        await api.LogoutAsync(ct);
                    }
                    catch (Exception exception)
                    {
                        _logger.LogWarning(exception, "API logout failed; clearing local credentials");
                    }
                    finally
                    {
                        api.ClearToken();
                    }
                }

                foreach (var key in new[] { "access_token", "device_uuid", "user_name" })
                {
                    _database.SetSetting(key, string.Empty);
                }

                return IpcResponse.Ok();
            }

            case IpcCommands.ListConflicts:
            {
                var payload = Deserialize<ConflictPayload>(request);
                if (payload is null || string.IsNullOrWhiteSpace(payload.FolderUuid))
                {
                    return IpcResponse.Fail("A sync folder is required.");
                }

                using var scope = _scopeFactory.CreateScope();
                var api = CreateAuthenticatedApi(scope);
                var conflicts = await api.GetConflictsAsync(payload.FolderUuid, ct);
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(conflicts, Json));
            }

            case IpcCommands.ResolveConflict:
            {
                var payload = Deserialize<ResolveConflictPayload>(request);
                if (payload is null || string.IsNullOrWhiteSpace(payload.FolderUuid)
                    || string.IsNullOrWhiteSpace(payload.ConflictUuid))
                {
                    return IpcResponse.Fail("A folder and conflict are required.");
                }

                using var scope = _scopeFactory.CreateScope();
                var api = CreateAuthenticatedApi(scope);
                await api.ResolveConflictAsync(payload.FolderUuid, payload.ConflictUuid, payload.Resolution, ct);
                return IpcResponse.Ok();
            }

            case IpcCommands.RefreshRestores:
                return IpcResponse.Ok();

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

                if (_database.FindConfig(validated, payload.Mode) is not null)
                {
                    return IpcResponse.Fail("This folder is already configured.");
                }

                var id = _database.UpsertConfig(new FolderConfig(
                    0, validated, payload.Mode, true, payload.Include, payload.Exclude, payload.Extensions, null));
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(new { id }, Json));
            }

            case IpcCommands.ListFolders:
                return IpcResponse.Ok(JsonSerializer.SerializeToElement(_database.GetConfigs(), Json));

            case IpcCommands.SetFolderEnabled:
            {
                var payload = Deserialize<FolderIdPayload>(request);
                if (payload is null || payload.Id <= 0 || payload.Enabled is null)
                {
                    return IpcResponse.Fail("A folder id and enabled value are required.");
                }

                return _database.SetConfigEnabled(payload.Id, payload.Enabled.Value)
                    ? IpcResponse.Ok()
                    : IpcResponse.Fail("The folder configuration was not found.");
            }

            case IpcCommands.RemoveFolder:
            {
                var payload = Deserialize<FolderIdPayload>(request);
                if (payload is null || payload.Id <= 0)
                {
                    return IpcResponse.Fail("A folder id is required.");
                }

                return _database.DeleteConfig(payload.Id)
                    ? IpcResponse.Ok()
                    : IpcResponse.Fail("The folder configuration was not found.");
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
                    authenticated = !string.IsNullOrWhiteSpace(_database.GetSetting("access_token")),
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
