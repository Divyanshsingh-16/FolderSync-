using FolderSync.Core.Security;
using Xunit;

namespace FolderSync.Core.Tests.Security;

public class MachineIdentityTest
{
    [Fact]
    public void FingerprintHash_IsStableLowercaseHexAndNeverRawMachineName()
    {
        var first = MachineIdentity.FingerprintHash();
        var second = MachineIdentity.FingerprintHash();

        Assert.Equal(64, first.Length);
        Assert.Equal(first, second);
        Assert.Matches("^[0-9a-f]{64}$", first);
        Assert.DoesNotContain(Environment.MachineName, first);
    }
}
