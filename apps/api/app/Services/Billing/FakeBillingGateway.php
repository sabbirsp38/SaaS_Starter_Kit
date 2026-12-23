<?php

namespace App\Services\Billing;

use App\Exceptions\ApiException;
use App\Jobs\ProcessWebhookEvent;
use App\Models\BillingInvoice;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\WebhookEvent;
use App\Services\Billing\Contracts\BillingGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Local billing provider used when Stripe keys are not configured.
 * It never changes subscription state directly: every change is delivered as a
 * signed webhook event and applied by the same webhook processor Stripe uses.
 */
class FakeBillingGateway implements BillingGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public static function priceId(string $plan, string $interval): string
    {
        return 'fake_'.$plan.'_'.$interval;
    }

    public function createCheckoutSession(Organization $organization, Plan $plan, string $interval, string $successUrl, string $cancelUrl): array
    {
        $id = 'cs_fake_'.Str::random(24);

        Cache::put('fake_checkout:'.$id, [
            'organization_id' => $organization->id,
            'plan_key' => $plan->key,
            'interval' => $interval,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ], now()->addHour());

        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return [
            'url' => $frontend.'/'.$organization->slug.'/settings/billing/checkout?session='.$id,
            'id' => $id,
        ];
    }

    public function createPortalSession(Organization $organization, string $returnUrl): array
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return ['url' => $frontend.'/'.$organization->slug.'/settings/billing?portal=1'];
    }

    public function changePlan(Organization $organization, Plan $plan, string $interval, bool $atPeriodEnd): void
    {
        $subscriptionId = $this->subscriptionId($organization);

        if ($atPeriodEnd && $plan->key !== 'free') {
            $this->emit('subscription_schedule.updated', [
                'id' => 'sub_sched_'.Str::random(12),
                'object' => 'subscription_schedule',
                'subscription' => $subscriptionId,
                'customer' => $this->customerId($organization),
                'metadata' => [
                    'organization_id' => $organization->id,
                    'plan_key' => $plan->key,
                    'interval' => $interval,
                    'pending_change' => 'downgrade',
                ],
                'phases' => [
                    ['end_date' => ($organization->current_period_ends_at ?? now()->addMonth())->getTimestamp()],
                ],
            ]);

            return;
        }

        if ($plan->key === 'free') {
            $this->cancel($organization);

            return;
        }

        $this->emitSubscription($organization, $subscriptionId, $plan->key, $interval, false);
    }

    public function cancel(Organization $organization): void
    {
        if ($organization->plan_key === 'free') {
            throw ApiException::make('no_subscription', 'There is no active subscription to cancel.', 422);
        }

        $this->emitSubscription(
            $organization,
            $this->subscriptionId($organization),
            $organization->plan_key,
            $organization->billing_interval ?? 'monthly',
            true,
        );
    }

    public function resume(Organization $organization): void
    {
        if ($organization->subscription_ends_at === null) {
            throw ApiException::make('no_subscription', 'There is no subscription scheduled for cancellation.', 422);
        }

        $this->emitSubscription(
            $organization,
            $this->subscriptionId($organization),
            $organization->plan_key,
            $organization->billing_interval ?? 'monthly',
            false,
        );
    }

    public function invoices(Organization $organization): array
    {
        return BillingInvoice::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn (BillingInvoice $invoice) => [
                'id' => $invoice->provider_invoice_id,
                'number' => $invoice->number,
                'amount_paid' => $invoice->amount_paid,
                'currency' => $invoice->currency,
                'status' => $invoice->status,
                'hosted_invoice_url' => $invoice->hosted_invoice_url,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
            ])->all();
    }

    public function verifyWebhook(string $payload, ?string $signature): array
    {
        $expected = self::signature($payload);

        if ($signature === null || ! hash_equals($expected, $signature)) {
            throw ApiException::make('invalid_signature', 'Webhook signature verification failed.', 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            throw ApiException::make('invalid_payload', 'Webhook payload is invalid.', 400);
        }

        return $event;
    }

    public static function signature(string $payload): string
    {
        $secret = (string) (config('cashier.webhook.secret') ?: config('app.key'));

        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Complete a fake checkout by delivering signed webhook events.
     */
    public function completeCheckout(string $sessionId, Organization $organization): void
    {
        $session = Cache::get('fake_checkout:'.$sessionId);

        if (! is_array($session) || $session['organization_id'] !== $organization->id) {
            throw ApiException::notFound('Checkout session was not found or has expired.');
        }

        Cache::forget('fake_checkout:'.$sessionId);

        $subscriptionId = 'sub_fake_'.Str::random(16);
        $customer = $this->customerId($organization);
        $metadata = [
            'organization_id' => $organization->id,
            'plan_key' => $session['plan_key'],
            'interval' => $session['interval'],
        ];

        $this->emit('checkout.session.completed', [
            'id' => $sessionId,
            'object' => 'checkout.session',
            'client_reference_id' => $organization->id,
            'customer' => $customer,
            'subscription' => $subscriptionId,
            'mode' => 'subscription',
            'metadata' => $metadata,
        ]);

        $this->emitSubscription($organization, $subscriptionId, $session['plan_key'], $session['interval'], false);

        $plan = Plan::query()->where('key', $session['plan_key'])->first();
        $amount = (int) ($plan?->prices[$session['interval']] ?? 0);

        $this->emit('invoice.paid', [
            'id' => 'in_fake_'.Str::random(16),
            'object' => 'invoice',
            'customer' => $customer,
            'number' => 'INV-'.strtoupper(Str::random(8)),
            'amount_paid' => $amount,
            'currency' => config('plans.currency', 'usd'),
            'status' => 'paid',
            'hosted_invoice_url' => null,
            'created' => time(),
            'metadata' => ['organization_id' => $organization->id],
        ]);
    }

    /**
     * Apply a scheduled downgrade as the provider would at the end of the period.
     */
    public function applyPendingChange(Organization $organization): void
    {
        if ($organization->pending_plan_key === null) {
            return;
        }

        $this->emitSubscription(
            $organization,
            $this->subscriptionId($organization),
            $organization->pending_plan_key,
            $organization->pending_billing_interval ?? 'monthly',
            false,
        );
    }

    /**
     * Deliver a signed event through the webhook ingestion path.
     *
     * @param  array<string, mixed>  $object
     */
    public function emit(string $type, array $object, ?string $eventId = null): WebhookEvent
    {
        $event = [
            'id' => $eventId ?? 'evt_fake_'.Str::random(20),
            'object' => 'event',
            'type' => $type,
            'created' => time(),
            'data' => ['object' => $object],
        ];

        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $verified = $this->verifyWebhook($payload, self::signature($payload));

        $record = app(WebhookIngestor::class)->store('fake', $verified);
        ProcessWebhookEvent::dispatchSync($record->id);

        return $record->refresh();
    }

    private function emitSubscription(Organization $organization, string $subscriptionId, string $plan, string $interval, bool $cancelAtPeriodEnd): void
    {
        $periodEnd = $organization->current_period_ends_at && $organization->current_period_ends_at->isFuture()
            ? $organization->current_period_ends_at
            : ($interval === 'yearly' ? now()->addYear() : now()->addMonth());

        $this->emit('customer.subscription.updated', [
            'id' => $subscriptionId,
            'object' => 'subscription',
            'customer' => $this->customerId($organization),
            'status' => 'active',
            'cancel_at_period_end' => $cancelAtPeriodEnd,
            'current_period_end' => $periodEnd->getTimestamp(),
            'metadata' => [
                'organization_id' => $organization->id,
                'plan_key' => $plan,
                'interval' => $interval,
            ],
            'items' => [
                'data' => [[
                    'id' => 'si_'.substr(hash('sha256', $subscriptionId), 0, 14),
                    'price' => [
                        'id' => self::priceId($plan, $interval),
                        'product' => 'prod_fake_'.$plan,
                    ],
                    'quantity' => 1,
                ]],
            ],
        ]);
    }

    private function customerId(Organization $organization): string
    {
        return $organization->stripe_id ?: 'cus_fake_'.$organization->id;
    }

    private function subscriptionId(Organization $organization): string
    {
        return $organization->subscriptions()->where('type', 'default')->value('stripe_id')
            ?? 'sub_fake_'.Str::random(16);
    }
}
