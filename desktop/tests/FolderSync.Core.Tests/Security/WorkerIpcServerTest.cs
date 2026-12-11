using System.IO.Pipes;
using System.Runtime.Versioning;
using System.Security.AccessControl;
using System.Security.Principal;
using FolderSync.Worker;
using Xunit;

namespace FolderSync.Core.Tests.Security;

public class WorkerIpcServerTest
{
    [Fact]
    [SupportedOSPlatform("windows")]
    public void BuildPipeSecurity_AllowsOnlyServiceIdentitySystemAndAdministrators()
    {
        if (!OperatingSystem.IsWindows())
        {
            return;
        }

        var rules = WorkerIpcServer.BuildPipeSecurity()
            .GetAccessRules(true, true, typeof(SecurityIdentifier))
            .Cast<PipeAccessRule>()
            .ToList();

        Assert.DoesNotContain(rules, rule => rule.AccessControlType == AccessControlType.Deny);

        var current = WindowsIdentity.GetCurrent().User!.Value;
        Assert.Contains(rules, rule =>
            ((SecurityIdentifier)rule.IdentityReference).Value == current &&
            (rule.PipeAccessRights & PipeAccessRights.ReadWrite) == PipeAccessRights.ReadWrite &&
            rule.AccessControlType == AccessControlType.Allow);
        Assert.Contains(rules, rule =>
            ((SecurityIdentifier)rule.IdentityReference).Value == "S-1-5-18" &&
            rule.PipeAccessRights == PipeAccessRights.FullControl &&
            rule.AccessControlType == AccessControlType.Allow);
        Assert.Contains(rules, rule =>
            ((SecurityIdentifier)rule.IdentityReference).Value == "S-1-5-32-544" &&
            rule.PipeAccessRights == PipeAccessRights.FullControl &&
            rule.AccessControlType == AccessControlType.Allow);

        var sids = rules
            .Where(rule => rule.AccessControlType == AccessControlType.Allow)
            .Select(rule => ((SecurityIdentifier)rule.IdentityReference).Value)
            .ToHashSet();
        Assert.DoesNotContain("S-1-1-0", sids);   // Everyone
        Assert.DoesNotContain("S-1-5-11", sids);  // Authenticated Users
        Assert.DoesNotContain("S-1-5-7", sids);   // Anonymous Logon
        Assert.DoesNotContain("S-1-5-32-545", sids); // Users
    }

    [Fact]
    [SupportedOSPlatform("windows")]
    public void BuildPipeSecurity_AddsExplicitClientSid()
    {
        const string clientSid = "S-1-5-21-1111111111-2222222222-3333333333-1001";

        var rules = WorkerIpcServer.BuildPipeSecurity([clientSid])
            .GetAccessRules(true, true, typeof(SecurityIdentifier))
            .Cast<PipeAccessRule>();

        Assert.Contains(rules, rule =>
            ((SecurityIdentifier)rule.IdentityReference).Value == clientSid &&
            (rule.PipeAccessRights & PipeAccessRights.ReadWrite) == PipeAccessRights.ReadWrite &&
            rule.AccessControlType == AccessControlType.Allow);
    }

    [Theory]
    [SupportedOSPlatform("windows")]
    [InlineData("S-1-1-0")]
    [InlineData("S-1-5-11")]
    [InlineData("S-1-5-7")]
    [InlineData("S-1-5-32-545")]
    public void BuildPipeSecurity_RejectsBroadSid(string sid)
    {
        Assert.Throws<ArgumentException>(() => WorkerIpcServer.BuildPipeSecurity([sid]));
    }
}
