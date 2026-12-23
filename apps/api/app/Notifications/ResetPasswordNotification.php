<?php

namespace App\Notifications;

use App\Services\Auth\LinkSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $expires = now()->addMinutes($minutes)->getTimestamp();
        $email = $notifiable->getEmailForPasswordReset();
        $signature = app(LinkSigner::class)->sign('password_reset', strtolower($email).'|'.$this->token, $expires);

        $url = rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $email,
            'expires' => $expires,
            'signature' => $signature,
        ]);

        return (new MailMessage)
            ->subject('Reset your password')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('You requested a password reset. This link expires in '.$minutes.' minutes and can be used only once.')
            ->action('Reset password', $url)
            ->line('If you did not request a password reset, no further action is required.');
    }
}
