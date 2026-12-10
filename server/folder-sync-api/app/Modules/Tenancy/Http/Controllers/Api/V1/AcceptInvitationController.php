<?php

namespace App\Modules\Tenancy\Http\Controllers\Api\V1;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Models\TenantMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AcceptInvitationController
{
    public function __invoke(Request $request, string $token, AuditLogger $audit): JsonResponse
    {
        $invitation = TenantInvitation::withoutGlobalScope('tenant')
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_if($invitation->accepted_at !== null, 410, 'This invitation has already been accepted.');
        abort_if($invitation->expires_at->isPast(), 410, 'This invitation has expired.');

        $user = $request->user();

        abort_unless(
            strcasecmp($invitation->email, $user->email) === 0,
            403,
            'This invitation was issued to a different email address.',
        );

        $membership = DB::transaction(function () use ($invitation, $user): TenantMember {
            $membership = TenantMember::withoutGlobalScope('tenant')->firstOrCreate(
                ['tenant_id' => $invitation->tenant_id, 'user_id' => $user->id],
                ['role' => $invitation->role, 'accepted_at' => now()],
            );

            $invitation->update(['accepted_at' => now()]);

            return $membership;
        });

        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $invitation->tenant_id);
        }

        $audit->record(AuditAction::InvitationAccepted, $invitation, [
            'email' => $invitation->email,
            'role' => $invitation->role->value,
        ], $user, $invitation->tenant_id);

        return response()->json([
            'tenant' => new TenantResource($invitation->tenant),
            'role' => $membership->role,
        ]);
    }
}
