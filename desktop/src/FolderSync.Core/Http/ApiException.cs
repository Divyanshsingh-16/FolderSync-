namespace FolderSync.Core.Http;

public sealed class ApiException : Exception
{
    public ApiException(string code, string message, int statusCode)
        : base(message)
    {
        Code = code;
        StatusCode = statusCode;
    }

    public string Code { get; }

    public int StatusCode { get; }

    public bool IsTransient => StatusCode is 408 or 425 or 429 or >= 500;

    public bool IsUnauthorized => StatusCode is 401 or 403;
}
