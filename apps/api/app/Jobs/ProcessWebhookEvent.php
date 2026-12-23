<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Billing\SubscriptionStateUpdater;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public readonly string $webhookEventId) {}

    public function handle(SubscriptionStateUpdater $updater): void
    {
        $event = WebhookEvent::query()->find($this->webhookEventId);

        if ($event === null || $event->processed_at !== null) {
            return;
        }

        $event->increment('attempts');

        try {
            DB::transaction(function () use ($updater, $event) {
                /** @var WebhookEvent $locked */
                $locked = WebhookEvent::query()->lockForUpdate()->findOrFail($event->id);

                if ($locked->processed_at !== null) {
                    return;
                }

                $updater->apply($locked);

                $locked->forceFill([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'error' => null,
                ])->save();
            });
        } catch (Throwable $e) {
            $event->forceFill([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 2000),
            ])->save();

            Log::error('Billing webhook processing failed', [
                'event_id' => $event->event_id,
                'type' => $event->type,
                'attempt' => $event->attempts,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        WebhookEvent::query()->whereKey($this->webhookEventId)->whereNull('processed_at')->update([
            'status' => 'failed',
            'error' => mb_substr($exception?->getMessage() ?? 'Unknown error', 0, 2000),
        ]);

        Log::error('Billing webhook permanently failed', [
            'webhook_event_id' => $this->webhookEventId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
