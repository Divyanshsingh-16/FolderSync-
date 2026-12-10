<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ProblemDetails
{
    public static function make(
        Request $request,
        int $status,
        string $code,
        string $title,
        ?string $detail = null,
        array $extra = [],
    ): JsonResponse {
        $requestId = $request->attributes->get('request_id')
            ?? $request->header('X-Request-Id')
            ?? (string) Str::ulid();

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
