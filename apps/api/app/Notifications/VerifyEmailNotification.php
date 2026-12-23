<?php

namespace App\Notifications;

use App\Models\AuthToken;
use App\Models\User;
use App\Services\Auth\LinkSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct() {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $notifiable */
        $plain = Str::random(64);

        AuthToken::query()
            ->where('user_id', $notifiable->id)
            ->where('purpose', 'email_verification')
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        AuthToken::query()->create([
            'user_id' => $notifiable->id,
            'purpose' => 'email_verification',
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes((int) config('auth.verification.expire', 60)),
        ]);

        $expires = now()->addMinutes((int) config('auth.verification.expire', 60))->getTimestamp();
        $hash = sha1($notifiable->getEmailForVerification());
        $signature = app(LinkSigner::class)->sign(
            'email_verification',
            $notifiable->getKey().'|'.$hash.'|'.$plain,
            $expires,
        );

        $link = rtrim((string) config('app.frontend_url'), '/').'/verify-email/'.$notifiable->getKey().'/'.$hash.'?'.http_build_query([
            'token' => $plain,
            'expires' => $expires,
            'signature' => $signature,
        ]);

        return (new MailMessage)
            ->subject('Verify your email address')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Please verify your email address by clicking the button below. This link expires and can be used only once.')
            ->action('Verify email address', $link)
            ->line('If you did not create an account, no further action is required.');
    }
}
