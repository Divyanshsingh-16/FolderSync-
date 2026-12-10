<?php

namespace App\Modules\Auditing\Enums;

enum AuditAction: string
{
    case AuthRegistered = 'auth.registered';
    case AuthLoggedIn = 'auth.logged_in';
    case AuthLoggedOut = 'auth.logged_out';
    case AuthTokenRevoked = 'auth.token_revoked';
    case AuthPasswordReset = 'auth.password_reset';
    case EmailVerified = 'auth.email_verified';
    case ProfileUpdated = 'profile.updated';

    case TenantCreated = 'tenant.created';
    case TenantUpdated = 'tenant.updated';

    case MemberInvited = 'member.invited';
    case InvitationRevoked = 'invitation.revoked';
    case InvitationAccepted = 'invitation.accepted';
    case MemberRoleChanged = 'member.role_changed';
    case MemberRemoved = 'member.removed';

    case DeviceRegistered = 'device.registered';
    case DeviceRenamed = 'device.renamed';
    case DeviceRevoked = 'device.revoked';
    case DeviceHeartbeat = 'device.heartbeat';
    case DeviceRegistrationRejected = 'device.registration_rejected';

    case SubscriptionCreated = 'subscription.created';
    case SubscriptionUpdated = 'subscription.updated';

    case AdminCustomerSuspended = 'admin.customer_suspended';
    case AdminCustomerReactivated = 'admin.customer_reactivated';
    case AdminPlanUpdated = 'admin.plan_updated';
    case AdminRetentionUpdated = 'admin.retention_updated';
}
