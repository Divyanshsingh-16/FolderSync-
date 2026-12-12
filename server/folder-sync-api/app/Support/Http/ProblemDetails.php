<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ProblemDetails
{
    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9._:-]{1,64}$/';

    public static function make(
        Request $request,
        int $status,
        string $code,
        string $title,
        ?string $detail = null,
        array $extra = [],
    ): JsonResponse {
        $requestId = $request->attributes->get('request_id');

        if (! is_string($requestId) || preg_match(self::REQUEST_ID_PATTERN, $requestId) !== 1) {
            $incoming = $request->header('X-Request-Id');
            $requestId = is_string($incoming) && preg_match(self::REQUEST_ID_PATTERN, $incoming) === 1
                ? $incoming
                : (string) Str::ulid();
        }

        return response()->json(array_filter([
            'type' => 'https://api.foldersync.cloud/problems/'.$code,
            'title' => $title,
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            'request_id' => $requestId,
        ]) + $extra, $status)->withHeaders(['X-Request-Id' => $requestId]);
    }
}
