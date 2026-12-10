using FolderSync.Core.Security;
using Xunit;

namespace FolderSync.Core.Tests.Security;

public class CredentialStoreTest
{
    [Fact]
    public void Protect_And_Unprotect_RoundTripToken()
    {
        const string token = "1|abcdefghijklmnop";

        var encrypted = CredentialStore.Protect(token);

        Assert.NotEqual(token, encrypted);
        Assert.Equal(token, CredentialStore.Unprotect(encrypted));
    }
}
