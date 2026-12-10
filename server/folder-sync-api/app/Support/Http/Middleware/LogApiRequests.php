<?php

namespace App\Support\Http\Middleware;

use App\Modules\Tenancy\Context\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class LogApiRequests
{
    private const CONTEXT_KEYS = [
        'request_id',
        'method',
        'path',
        'status_code',
        'duration_ms',
        'tenant_id',
        'device_id',
        'user_id',
    ];

    public function __construct(private readonly TenantContext $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $response = null;

        try {
            $response = $next($request);

            return $response;
        } finally {
            Context::add([
                'status_code' => $response?->getStatusCode() ?? 500,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'user_id' => $request->user()?->getKey(),
            ]);

            Log::info('api.request', Context::only(self::CONTEXT_KEYS));

            Context::forget(self::CONTEXT_KEYS);
            $this->tenants->forget();
        }
    }
}
