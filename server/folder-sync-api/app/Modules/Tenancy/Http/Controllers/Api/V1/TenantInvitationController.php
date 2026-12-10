<?php

namespace App\Modules\Tenancy\Http\Controllers\Api\V1;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Requests\InviteMemberRequest;
use App\Modules\Tenancy\Http\Resources\TenantInvitationResource;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Notifications\TenantInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TenantInvitationController
{
    public function index(Tenant $tenant): JsonResponse
    {
        Gate::authorize('manageMembers', $tenant);

        $invitations = $tenant->invitations()
            ->whereNull('accepted_at')
            ->orderByDesc('created_at')
            ->get();

        return TenantInvitationResource::collection($invitations)->response();
    }

    public function store(
        InviteMemberRequest $request,
        Tenant $tenant,
        AuditLogger $audit,
    ): JsonResponse {
        Gate::authorize('manageMembers', $tenant);

        $email = Str::lower($request->validated('email'));

        $alreadyMember = $tenant->members()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'email' => 'This person is already a member of the tenant.',
            ]);
        }

        $tenant->invitations()->where('email', $email)->whereNull('accepted_at')->delete();

        $plainToken = Str::random(64);

        $invitation = $tenant->invitations()->create([
            'invited_by' => $request->user()->id,
            'email' => $email,
            'role' => TenantRole::from($request->validated('role')),
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(7),
        ]);

        Notification::route('mail', $email)
            ->notify(new TenantInvitationNotification($invitation, $plainToken));

        $audit->record(AuditAction::MemberInvited, $invitation, [
            'email' => $email,
            'role' => $invitation->role->value,
        ]);

        return (new TenantInvitationResource($invitation))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Tenant $tenant, TenantInvitation $invitation, AuditLogger $audit): Response
    {
        Gate::authorize('manageMembers', $tenant);

        abort_unless($invitation->tenant_id === $tenant->id, 404);

        $audit->record(AuditAction::InvitationRevoked, $invitation, [
            'email' => $invitation->email,
        ]);

        $invitation->delete();

        return response()->noContent();
    }
}
