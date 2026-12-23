<?php

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use App\Notifications\AppNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies verified billing webhook events to local subscription state.
 * This is the only place subscription state changes (BIL-2).
 */
class SubscriptionStateUpdater
{
    public function apply(WebhookEvent $event): void
    {
        $payload = $event->payload;
        $type = (string) ($payload['type'] ?? '');
        $object = $payload['data']['object'] ?? [];

        if (! is_array($object)) {
            return;
        }

        match (true) {
            $type === 'checkout.session.completed' => $this->checkoutCompleted($object),
            in_array($type, ['customer.subscription.created', 'customer.subscription.updated'], true) => $this->subscriptionUpdated($object),
            $type === 'customer.subscription.deleted' => $this->subscriptionDeleted($object),
            in_array($type, ['subscription_schedule.updated', 'subscription_schedule.created'], true) => $this->scheduleUpdated($object),
            in_array($type, ['subscription_schedule.released', 'subscription_schedule.canceled'], true) => $this->scheduleReleased($object),
            in_array($type, ['invoice.paid', 'invoice.payment_succeeded', 'invoice.payment_failed'], true) => $this->invoiceEvent($type, $object),
            default => Log::info('Billing webhook ignored', ['event_id' => $event->event_id, 'type' => $type]),
        };
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function checkoutCompleted(array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null) {
            return;
        }

        if (! empty($object['customer']) && $organization->stripe_id !== $object['customer']) {
            $organization->forceFill(['stripe_id' => $object['customer']])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function subscriptionUpdated(array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null) {
            Log::warning('Subscription webhook without matching organization', ['subscription' => $object['id'] ?? null]);

            return;
        }

        $status = (string) ($object['status'] ?? 'active');
        $priceId = $object['items']['data'][0]['price']['id'] ?? null;
        [$planKey, $interval] = $this->resolvePlan(is_string($priceId) ? $priceId : null, $object['metadata'] ?? []);

        $periodEnd = $object['current_period_end']
            ?? ($object['items']['data'][0]['current_period_end'] ?? null);
        $periodEndAt = is_numeric($periodEnd) ? CarbonImmutable::createFromTimestamp((int) $periodEnd) : null;

        $cancelAtPeriodEnd = (bool) ($object['cancel_at_period_end'] ?? false);
        $cancelAt = $object['cancel_at'] ?? null;

        DB::transaction(function () use ($organization, $object, $status, $priceId, $planKey, $interval, $periodEndAt, $cancelAtPeriodEnd, $cancelAt) {
            $subscription = Subscription::query()->updateOrCreate(
                ['stripe_id' => (string) $object['id']],
                [
                    'organization_id' => $organization->id,
                    'type' => 'default',
                    'stripe_status' => $status,
                    'stripe_price' => is_string($priceId) ? $priceId : null,
                    'quantity' => $object['items']['data'][0]['quantity'] ?? 1,
                    'ends_at' => $cancelAtPeriodEnd
                        ? ($periodEndAt ?? (is_numeric($cancelAt) ? CarbonImmutable::createFromTimestamp((int) $cancelAt) : now()))
                        : (is_numeric($cancelAt) ? CarbonImmutable::createFromTimestamp((int) $cancelAt) : null),
                ],
            );

            $item = $object['items']['data'][0] ?? null;
            if (is_array($item) && isset($item['id'])) {
                $subscription->items()->updateOrCreate(
                    ['stripe_id' => (string) $item['id']],
                    [
                        'stripe_product' => (string) ($item['price']['product'] ?? 'unknown'),
                        'stripe_price' => (string) ($item['price']['id'] ?? ''),
                        'quantity' => $item['quantity'] ?? 1,
                    ],
                );
            }

            $previousPlan = $organization->plan_key;
            $active = in_array($status, ['active', 'trialing', 'past_due'], true);

            $attributes = [
                'subscription_status' => $status,
                'current_period_ends_at' => $periodEndAt,
                'subscription_ends_at' => $subscription->ends_at,
            ];

            if (! empty($object['customer'])) {
                $attributes['stripe_id'] = $object['customer'];
            }

            if ($active && $planKey !== null) {
                $attributes['plan_key'] = $planKey;
                $attributes['billing_interval'] = $interval;

                if ($organization->pending_plan_key === $planKey) {
                    $attributes['pending_plan_key'] = null;
                    $attributes['pending_billing_interval'] = null;
                    $attributes['pending_change_at'] = null;
                }
            }

            if (in_array($status, ['canceled', 'incomplete_expired', 'unpaid'], true)) {
                $attributes['plan_key'] = config('plans.default', 'free');
                $attributes['billing_interval'] = null;
                $attributes['pending_plan_key'] = null;
                $attributes['pending_billing_interval'] = null;
                $attributes['pending_change_at'] = null;
            }

            $organization->forceFill($attributes)->save();

            if (isset($attributes['plan_key']) && $attributes['plan_key'] !== $previousPlan) {
                $this->notifyOwner($organization, 'Your subscription changed', sprintf(
                    '%s is now on the %s plan.',
                    $organization->name,
                    ucfirst((string) $attributes['plan_key']),
                ));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function subscriptionDeleted(array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null) {
            return;
        }

        DB::transaction(function () use ($organization, $object) {
            Subscription::query()->where('stripe_id', (string) ($object['id'] ?? ''))->update([
                'stripe_status' => 'canceled',
                'ends_at' => now(),
            ]);

            $organization->forceFill([
                'plan_key' => config('plans.default', 'free'),
                'billing_interval' => null,
                'subscription_status' => 'canceled',
                'subscription_ends_at' => now(),
                'pending_plan_key' => null,
                'pending_billing_interval' => null,
                'pending_change_at' => null,
            ])->save();
        });

        $this->notifyOwner($organization, 'Subscription ended', $organization->name.' has moved to the Free plan.');
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function scheduleUpdated(array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null) {
            return;
        }

        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $phases = is_array($object['phases'] ?? null) ? $object['phases'] : [];

        $planKey = $metadata['plan_key'] ?? null;
        $interval = $metadata['interval'] ?? null;

        if (($planKey === null) && count($phases) > 1) {
            $price = $phases[1]['items'][0]['price'] ?? null;
            if (is_string($price)) {
                [$planKey, $interval] = $this->resolvePlan($price, []);
            }
            $phaseMeta = $phases[1]['metadata'] ?? [];
            $planKey ??= $phaseMeta['plan_key'] ?? null;
            $interval ??= $phaseMeta['interval'] ?? null;
        }

        if (! is_string($planKey) || $planKey === $organization->plan_key) {
            return;
        }

        $endDate = $phases[0]['end_date'] ?? null;

        $organization->forceFill([
            'pending_plan_key' => $planKey,
            'pending_billing_interval' => is_string($interval) ? $interval : null,
            'pending_change_at' => is_numeric($endDate)
                ? CarbonImmutable::createFromTimestamp((int) $endDate)
                : $organization->current_period_ends_at,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function scheduleReleased(array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null) {
            return;
        }

        if (($object['status'] ?? '') === 'canceled') {
            $organization->forceFill([
                'pending_plan_key' => null,
                'pending_billing_interval' => null,
                'pending_change_at' => null,
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function invoiceEvent(string $type, array $object): void
    {
        $organization = $this->findOrganization($object);
        if ($organization === null || empty($object['id'])) {
            return;
        }

        BillingInvoice::query()->updateOrCreate(
            ['provider_invoice_id' => (string) $object['id']],
            [
                'organization_id' => $organization->id,
                'number' => $object['number'] ?? null,
                'amount_paid' => (int) ($object['amount_paid'] ?? 0),
                'currency' => (string) ($object['currency'] ?? 'usd'),
                'status' => $type === 'invoice.payment_failed' ? 'payment_failed' : (string) ($object['status'] ?? 'paid'),
                'hosted_invoice_url' => $object['hosted_invoice_url'] ?? null,
                'issued_at' => is_numeric($object['created'] ?? null)
                    ? CarbonImmutable::createFromTimestamp((int) $object['created'])
                    : now(),
            ],
        );

        if ($type === 'invoice.payment_failed') {
            $this->notifyOwner($organization, 'Payment failed', 'A payment for '.$organization->name.' failed. Please update your payment method.');
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function findOrganization(array $object): ?Organization
    {
        $organizationId = $object['metadata']['organization_id']
            ?? $object['client_reference_id']
            ?? $object['subscription_details']['metadata']['organization_id']
            ?? $object['parent']['subscription_details']['metadata']['organization_id']
            ?? null;

        if (is_string($organizationId) && $organizationId !== '') {
            $organization = Organization::query()->find($organizationId);
            if ($organization !== null) {
                return $organization;
            }
        }

        if (! empty($object['customer']) && is_string($object['customer'])) {
            $organization = Organization::query()->where('stripe_id', $object['customer'])->first();
            if ($organization !== null) {
                return $organization;
            }
        }

        $subscriptionId = $object['subscription'] ?? null;
        if (is_string($subscriptionId)) {
            $subscription = Subscription::query()->where('stripe_id', $subscriptionId)->first();
            if ($subscription !== null) {
                return Organization::query()->find($subscription->organization_id);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{0: string|null, 1: string|null}
     */
    private function resolvePlan(?string $priceId, array $metadata): array
    {
        if ($priceId !== null) {
            foreach (Plan::query()->get() as $plan) {
                foreach (['monthly', 'yearly'] as $interval) {
                    if (($plan->stripe_price_ids[$interval] ?? null) === $priceId
                        || FakeBillingGateway::priceId($plan->key, $interval) === $priceId) {
                        return [$plan->key, $interval];
                    }
                }
            }
        }

        $planKey = $metadata['plan_key'] ?? null;
        $interval = $metadata['interval'] ?? null;

        if (is_string($planKey) && Plan::query()->where('key', $planKey)->exists()) {
            return [$planKey, is_string($interval) ? $interval : 'monthly'];
        }

        return [null, null];
    }

    private function notifyOwner(Organization $organization, string $title, string $message): void
    {
        $owner = $organization->owner;
        if ($owner === null) {
            return;
        }

        $owner->notify(new AppNotification(
            category: 'billing',
            title: $title,
            message: $message,
            url: rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/settings/billing',
            organizationId: $organization->id,
        ));
    }
}
