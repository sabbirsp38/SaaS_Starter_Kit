<?php

namespace App\Services\Billing;

use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;

class WebhookIngestor
{
    /**
     * Store an event once. Replays of the same event ID return the existing record (BIL-5).
     *
     * @param  array<string, mixed>  $event
     */
    public function store(string $provider, array $event): WebhookEvent
    {
        $eventId = (string) $event['id'];

        $existing = WebhookEvent::query()->where('event_id', $eventId)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return WebhookEvent::query()->create([
                'provider' => $provider,
                'event_id' => $eventId,
                'type' => isset($event['type']) ? (string) $event['type'] : null,
                'payload' => $event,
                'status' => 'pending',
            ]);
        } catch (UniqueConstraintViolationException) {
            return WebhookEvent::query()->where('event_id', $eventId)->firstOrFail();
        }
    }
}
