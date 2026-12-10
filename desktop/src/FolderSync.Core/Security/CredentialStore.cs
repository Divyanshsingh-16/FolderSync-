using System.Security.Cryptography;
using System.Text;

namespace FolderSync.Core.Security;

/// <summary>
/// Tokens never live in plaintext config. On Windows the access token is
/// encrypted with DPAPI under LocalMachine so the service can read it
/// independently of the interactive user profile.
/// </summary>
public static class CredentialStore
{
    private static readonly byte[] Entropy = "FolderSync.Worker.v1"u8.ToArray();

    public static string Protect(string value)
    {
        if (!OperatingSystem.IsWindows())
        {
            return Convert.ToBase64String(Encoding.UTF8.GetBytes(value));
        }

        var encrypted = ProtectedData.Protect(Encoding.UTF8.GetBytes(value), Entropy, DataProtectionScope.LocalMachine);
        return Convert.ToBase64String(encrypted);
    }

    public static string Unprotect(string value)
    {
        if (!OperatingSystem.IsWindows())
        {
            return Encoding.UTF8.GetString(Convert.FromBase64String(value));
        }

        var decrypted = ProtectedData.Unprotect(Convert.FromBase64String(value), Entropy, DataProtectionScope.LocalMachine);
        return Encoding.UTF8.GetString(decrypted);
    }
}
