<?php

namespace App\Modules\Identity\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmailVerificationController
{
    public function verify(Request $request, int $id, string $hash, AuditLogger $audit): Response
    {
        $user = User::findOrFail($id);
        abort_unless($request->user()->is($user), 403);
        abort_unless(hash_equals($hash, sha1($user->getEmailForVerification())), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $audit->record(AuditAction::EmailVerified, $user, [], $user);
        }

        return response()->noContent();
    }

    public function send(Request $request): Response
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }
}
