<?php

namespace App\Modules\Auditing\Services;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Models\AuditLog;
use App\Modules\Tenancy\Context\TenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class AuditLogger
{
    public function record(
        AuditAction $action,
        ?Model $subject = null,
        array $metadata = [],
        ?User $actor = null,
        ?int $tenantId = null,
    ): AuditLog {
        $actor ??= Auth::user();
        $request = app()->bound('request') ? request() : null;

        $tenantId ??= match (true) {
            $subject instanceof Tenant => $subject->getKey(),
            $subject?->getAttribute('tenant_id') !== null => (int) $subject->getAttribute('tenant_id'),
            default => app(TenantContext::class)->id(),
        };

        return AuditLog::create([
            'tenant_id' => $tenantId,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'action' => $action->value,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
