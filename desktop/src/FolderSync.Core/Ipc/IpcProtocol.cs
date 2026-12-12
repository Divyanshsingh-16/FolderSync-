using System.IO.Pipes;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace FolderSync.Core.Ipc;

public static class IpcCommands
{
    public const string Ping = "ping";
    public const string Login = "login";
    public const string AddFolder = "add_folder";
    public const string ListFolders = "list_folders";
    public const string SetFolderEnabled = "set_folder_enabled";
    public const string RemoveFolder = "remove_folder";
    public const string GetStatus = "get_status";
    public const string CancelJob = "cancel_job";
    public const string Logout = "logout";
    public const string ListConflicts = "list_conflicts";
    public const string ResolveConflict = "resolve_conflict";
    public const string RefreshRestores = "refresh_restores";
}

public sealed record IpcRequest(
    [property: JsonPropertyName("command")] string Command,
    [property: JsonPropertyName("payload")] JsonElement? Payload);

public sealed record IpcResponse(
    [property: JsonPropertyName("success")] bool Success,
    [property: JsonPropertyName("error")] string? Error,
    [property: JsonPropertyName("data")] JsonElement? Data)
{
    public static IpcResponse Ok(JsonElement? data = null) => new(true, null, data);

    public static IpcResponse Fail(string error) => new(false, error, null);
}

/// <summary>
/// Local IPC is restricted to the current user by the named-pipe ACL in the
/// worker. The UI sends commands only; all paths are revalidated by the worker.
/// </summary>
public sealed class IpcClient
{
    private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web);
    private readonly string _pipeName;

    public IpcClient(string pipeName)
    {
        _pipeName = pipeName;
    }

    public async Task<IpcResponse> SendAsync(IpcRequest request, CancellationToken ct)
    {
        ArgumentNullException.ThrowIfNull(request);

        await using var client = new NamedPipeClientStream(".", _pipeName, PipeDirection.InOut, PipeOptions.Asynchronous);
        using var connectTimeout = new CancellationTokenSource(IpcTimeouts.Connect);
        using var connectLinked = CancellationTokenSource.CreateLinkedTokenSource(ct, connectTimeout.Token);
        await client.ConnectAsync(connectLinked.Token);

        using var requestTimeout = new CancellationTokenSource(IpcTimeouts.Request);
        using var requestLinked = CancellationTokenSource.CreateLinkedTokenSource(ct, requestTimeout.Token);

        var payload = JsonSerializer.SerializeToUtf8Bytes(request, Json);
        await IpcFraming.WriteMessageAsync(client, payload, requestLinked.Token);

        var responsePayload = await IpcFraming.ReadMessageAsync(client, requestLinked.Token);
        return JsonSerializer.Deserialize<IpcResponse>(responsePayload, Json)
            ?? IpcResponse.Fail("The worker returned an empty response.");
    }
}
