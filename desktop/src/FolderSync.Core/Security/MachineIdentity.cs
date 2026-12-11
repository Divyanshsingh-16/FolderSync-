using System.Security.Cryptography;
using System.Text;

namespace FolderSync.Core.Security;

/// <summary>
/// Stable, non-reversible machine fingerprint for device registration.
/// The raw machine/user/OS values are never persisted or logged.
/// </summary>
public static class MachineIdentity
{
    public static string FingerprintHash()
    {
        var material = string.Join('|',
            Environment.MachineName,
            Environment.UserName,
            Environment.OSVersion.VersionString,
            Environment.Is64BitOperatingSystem ? "x64" : "x86");

        return Convert.ToHexStringLower(SHA256.HashData(Encoding.UTF8.GetBytes(material)));
    }
}
