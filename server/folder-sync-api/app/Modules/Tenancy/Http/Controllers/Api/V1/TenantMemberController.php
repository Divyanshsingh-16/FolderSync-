<?php

namespace App\Modules\Tenancy\Http\Controllers\Api\V1;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Requests\UpdateMemberRoleRequest;
use App\Modules\Tenancy\Http\Resources\TenantMemberResource;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class TenantMemberController
{
    public function index(Tenant $tenant): AnonymousResourceCollection
    {
        Gate::authorize('view', $tenant);

        return TenantMemberResource::collection(
            $tenant->members()->with('user')->orderBy('id')->get()
        );
    }

    public function update(
        UpdateMemberRoleRequest $request,
        Tenant $tenant,
        TenantMember $member,
        AuditLogger $audit,
    ): TenantMemberResource {
        Gate::authorize('manageMembers', $tenant);
        $this->ensureMemberBelongsToTenant($tenant, $member);

        abort_if($member->user_id === $request->user()->id, 422, 'You cannot change your own role.');
        abort_if($member->role === TenantRole::Owner, 422, 'The owner role cannot be changed.');

        $actorRole = $request->user()->membershipFor($tenant)?->role;
        abort_if(
            $actorRole === TenantRole::Admin && $member->role === TenantRole::Admin,
            403,
            'Admins cannot change the role of another admin.',
        );

        $before = $member->role;
        $member->update(['role' => TenantRole::from($request->validated('role'))]);

        $audit->record(AuditAction::MemberRoleChanged, $member, [
            'before' => $before->value,
            'after' => $member->role->value,
        ]);

        return new TenantMemberResource($member->load('user'));
    }

    public function destroy(
        Request $request,
        Tenant $tenant,
        TenantMember $member,
        AuditLogger $audit,
    ): Response {
        Gate::authorize('manageMembers', $tenant);
        $this->ensureMemberBelongsToTenant($tenant, $member);

        abort_if($member->user_id === $request->user()->id, 422, 'You cannot remove yourself through this endpoint.');
        abort_if($member->role === TenantRole::Owner, 422, 'The owner cannot be removed.');

        $actorRole = $request->user()->membershipFor($tenant)?->role;
        abort_if(
            $actorRole === TenantRole::Admin && $member->role === TenantRole::Admin,
            403,
            'Admins cannot remove another admin.',
        );

        $audit->record(AuditAction::MemberRemoved, $member, [
            'user_id' => $member->user_id,
            'role' => $member->role->value,
        ]);

        $member->delete();

        return response()->noContent();
    }

    private function ensureMemberBelongsToTenant(Tenant $tenant, TenantMember $member): void
    {
        abort_unless($member->tenant_id === $tenant->id, 404);
    }
}
