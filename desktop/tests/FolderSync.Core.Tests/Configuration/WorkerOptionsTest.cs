using FolderSync.Core.Options;
using Xunit;

namespace FolderSync.Core.Tests.Configuration;

public class WorkerOptionsTest
{
    [Fact]
    public void Validate_AcceptsDefaultOptions()
    {
        var options = new WorkerOptions();

        options.Validate();
    }

    [Theory]
    [InlineData(0)]
    [InlineData(-1)]
    public void Validate_RejectsNonPositiveIntervals(int invalid)
    {
        var options = new WorkerOptions { PollIntervalSeconds = invalid };

        Assert.Throws<ArgumentOutOfRangeException>(() => options.Validate());
    }

    [Fact]
    public void Validate_RejectsNonPositiveRetryBackoff()
    {
        var options = new WorkerOptions { RetryBackoffSeconds = [5, 0] };

        Assert.Throws<ArgumentOutOfRangeException>(() => options.Validate());
    }

    [Fact]
    public void Validate_RejectsEmptyRetryBackoff()
    {
        var options = new WorkerOptions { RetryBackoffSeconds = [] };

        Assert.Throws<ArgumentException>(() => options.Validate());
    }
}
