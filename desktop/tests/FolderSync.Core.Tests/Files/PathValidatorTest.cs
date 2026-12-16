using FolderSync.Core.Files;
using Xunit;

namespace FolderSync.Core.Tests.Files;

public class PathValidatorTest
{
    [Fact]
    public void NormalizeAndValidate_RejectsTraversalSegments()
    {
        var ex = Assert.Throws<ArgumentException>(() =>
            PathValidator.NormalizeAndValidate("C:\\Restore\\..\\escape"));
        Assert.Contains("traversal", ex.Message);
    }

    [Fact]
    public void NormalizeAndValidate_ResolvesRelativePathToAbsolute()
    {
        var full = PathValidator.NormalizeAndValidate("Restore\\folder");
        Assert.True(Path.IsPathRooted(full));
        Assert.DoesNotContain("..", full.Split('/', '\\'));
    }

    [Fact]
    public void NormalizeAndValidate_RejectsEmptyPath()
    {
        var ex = Assert.Throws<ArgumentException>(() =>
            PathValidator.NormalizeAndValidate("   "));
        Assert.Contains("required", ex.Message);
    }

    [Fact]
    public void NormalizeAndValidate_AcceptsValidAbsolutePath()
    {
        var valid = Path.GetFullPath(Path.Combine(Path.GetTempPath(), "foldersync-validate"));
        Directory.CreateDirectory(valid);
        try
        {
            var full = PathValidator.NormalizeAndValidate(valid);
            Assert.Equal(valid, full);
        }
        finally
        {
            Directory.Delete(valid);
        }
    }

    [Fact]
    public void IsSafeRelativePath_RejectsAbsoluteAndTraversal()
    {
        Assert.False(PathValidator.IsSafeRelativePath("/etc/passwd"));
        Assert.False(PathValidator.IsSafeRelativePath("company/../escape.dat"));
        Assert.False(PathValidator.IsSafeRelativePath("company/./ledger.dat"));
        Assert.False(PathValidator.IsSafeRelativePath(string.Empty));
    }

    [Fact]
    public void IsSafeRelativePath_AcceptsSafeRelativePath()
    {
        Assert.True(PathValidator.IsSafeRelativePath("company/ledger.dat"));
    }
}
