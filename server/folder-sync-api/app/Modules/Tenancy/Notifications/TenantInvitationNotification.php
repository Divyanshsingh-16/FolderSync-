<?php

namespace App\Modules\Tenancy\Notifications;

use App\Modules\Tenancy\Models\TenantInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly TenantInvitation $invitation,
        private readonly string $plainToken,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/invitations/'.$this->plainToken;

        return (new MailMessage)
            ->subject('Invitation to '.$this->invitation->tenant->name)
            ->line('You have been invited to join '.$this->invitation->tenant->name.' as '.$this->invitation->role->label().'.')
            ->action('Accept invitation', $url)
            ->line('This invitation expires on '.$this->invitation->expires_at->toFormattedDateString().'.');
    }
}
