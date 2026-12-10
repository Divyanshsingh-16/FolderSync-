<?php

namespace App\Modules\Auditing\Enums;

enum AuditAction: string
{
    case AuthRegistered = 'auth.registered';
    case AuthLoggedIn = 'auth.logged_in';
    case AuthLoggedOut = 'auth.logged_out';
    case AuthPasswordReset = 'auth.password_reset';
    case EmailVerified = 'auth.email_verified';

    case TenantCreated = 'tenant.created';
    case TenantUpdated = 'tenant.updated';

    case MemberInvited = 'member.invited';
    case InvitationRevoked = 'invitation.revoked';
    case InvitationAccepted = 'invitation.accepted';
    case MemberRoleChanged = 'member.role_changed';
    case MemberRemoved = 'member.removed';
}
