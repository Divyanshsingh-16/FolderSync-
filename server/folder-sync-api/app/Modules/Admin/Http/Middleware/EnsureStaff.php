<?php

namespace App\Modules\Admin\Http\Middleware;

use App\Modules\Admin\Enums\StaffRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStaff
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->user()?->staffMembership;

        if ($membership === null || StaffRole::tryFrom((string) $membership->role) === null) {
            abort(403, 'Staff access is required.');
        }

        return $next($request);
    }
}
