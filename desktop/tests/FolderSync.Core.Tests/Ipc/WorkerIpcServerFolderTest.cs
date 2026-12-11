using System.Text;
using System.Text.Json;
using FolderSync.Core.Ipc;
using FolderSync.Core.Models;
using FolderSync.Core.Options;
using FolderSync.Core.Persistence;
using FolderSync.Worker;
using Microsoft.Extensions.Logging.Abstractions;
using Xunit;

namespace FolderSync.Core.Tests.Ipc;

public class WorkerIpcServerFolderTest
{
    [Fact]
    public async Task FolderCommands_AddRejectsDuplicate_ListToggleAndRemove()
    {
        var databasePath = Path.Combine(Path.GetTempPath(), $"foldersync-ipc-{Guid.NewGuid():N}.db");
        using var database = new LocalDatabase(databasePath);
        var server = new WorkerIpcServer(
            null!,
            database,
            Microsoft.Extensions.Options.Options.Create(new WorkerOptions()),
            NullLogger<WorkerIpcServer>.Instance);

        var added = await HandleAsync(server, IpcCommands.AddFolder, new
        {
            path = Path.Combine(Path.GetTempPath(), "foldersync-test-folder"),
            mode = "folder",
            include = (string?)null,
            exclude = (string?)null,
            extensions = (string?)null,
        });
        Assert.True(added.Success, added.Error);

        var duplicate = await HandleAsync(server, IpcCommands.AddFolder, new
        {
            path = Path.Combine(Path.GetTempPath(), "foldersync-test-folder"),
            mode = "folder",
            include = (string?)null,
            exclude = (string?)null,
            extensions = (string?)null,
        });
        Assert.False(duplicate.Success);
        Assert.Contains("already configured", duplicate.Error, StringComparison.OrdinalIgnoreCase);
        Assert.Single(database.GetConfigs());

        var listed = await HandleAsync(server, IpcCommands.ListFolders, null);
        Assert.True(listed.Success, listed.Error);
        var folders = JsonSerializer.Deserialize<List<FolderConfig>>(
            listed.Data!.Value.GetRawText(),
            new JsonSerializerOptions(JsonSerializerDefaults.Web))!;
        var folder = Assert.Single(folders);
        Assert.True(folder.Enabled);

        var disabled = await HandleAsync(server, IpcCommands.SetFolderEnabled, new { id = folder.Id, enabled = false });
        Assert.True(disabled.Success, disabled.Error);
        Assert.False(Assert.Single(database.GetConfigs()).Enabled);

        var removed = await HandleAsync(server, IpcCommands.RemoveFolder, new { id = folder.Id, enabled = (bool?)null });
        Assert.True(removed.Success, removed.Error);
        Assert.Empty(database.GetConfigs());
    }

    private static async Task<IpcResponse> HandleAsync(WorkerIpcServer server, string command, object? payload)
    {
        var request = new IpcRequest(
            command,
            payload is null ? null : JsonSerializer.SerializeToElement(payload, new JsonSerializerOptions(JsonSerializerDefaults.Web)));
        var stream = new MemoryStream();
        await IpcFraming.WriteMessageAsync(
            stream,
            Encoding.UTF8.GetBytes(JsonSerializer.Serialize(request, new JsonSerializerOptions(JsonSerializerDefaults.Web))),
            CancellationToken.None);
        stream.Position = 0;
        return await server.ReadAndHandleAsync(stream, CancellationToken.None);
    }
}
