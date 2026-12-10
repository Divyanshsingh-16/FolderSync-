<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        return response()->json(array_filter([
            'type' => 'https://api.foldersync.cloud/problems/'.$code,
            'title' => $title,
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            'request_id' => $request->attributes->get('request_id'),
        ]) + $extra, $status);
    }
}
