using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class PathValidatorTest
{
    [Fact]
    public void NormalizeAndValidate_AcceptsAnExistingAbsoluteDirectory()
    {
        var path = Path.Combine(Path.GetTempPath(), "foldersync-path-test");

        Directory.CreateDirectory(path);
        try
        {
            var result = PathValidator.NormalizeAndValidate(path);

            Assert.Equal(Path.GetFullPath(path), result);
        }
        finally
        {
            Directory.Delete(path);
        }
    }

    [Theory]
    [InlineData("")]
    [InlineData("   ")]
    [InlineData("../etc")]
    [InlineData("C:\\Tally\\..\\Secret")]
    public void NormalizeAndValidate_RejectsUnsafePaths(string path)
    {
        Assert.Throws<ArgumentException>(() => PathValidator.NormalizeAndValidate(path));
    }

    [Theory]
    [InlineData("company/ledger.dat", true)]
    [InlineData("/absolute.dat", false)]
    [InlineData("company/../secret.dat", false)]
    [InlineData("company\\ledger.dat", true)]
    public void IsSafeRelativePath_EnforcesManifestRules(string path, bool expected)
    {
        Assert.Equal(expected, PathValidator.IsSafeRelativePath(path));
    }
}
