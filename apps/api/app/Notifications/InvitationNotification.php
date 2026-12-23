<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $organizationName,
        public readonly string $inviterName,
        public readonly string $role,
        public readonly string $token,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/invite/'.$this->token;

        return (new MailMessage)
            ->subject('You are invited to join '.$this->organizationName)
            ->line($this->inviterName.' invited you to join '.$this->organizationName.' as '.$this->role.'.')
            ->line('This invitation expires in 7 days.')
            ->action('Accept invitation', $url);
    }
}
