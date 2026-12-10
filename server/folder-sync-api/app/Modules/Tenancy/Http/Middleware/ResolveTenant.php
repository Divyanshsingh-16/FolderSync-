<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Context\TenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');

        if (! $tenant instanceof Tenant) {
            return $next($request);
        }

        Gate::authorize('view', $tenant);

        $this->context->set($tenant);
        Context::add('tenant_id', $tenant->id);

        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        return $next($request);
    }
}
