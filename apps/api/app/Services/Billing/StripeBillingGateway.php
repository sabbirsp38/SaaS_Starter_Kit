<?php

namespace App\Services\Billing;

use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Billing\Contracts\BillingGateway;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Exception\SignatureVerificationException;
use Stripe\SubscriptionSchedule;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe implementation using Laravel Cashier.
 */
class StripeBillingGateway implements BillingGateway
{
    public function name(): string
    {
        return 'stripe';
    }

    public function createCheckoutSession(Organization $organization, Plan $plan, string $interval, string $successUrl, string $cancelUrl): array
    {
        $price = $this->priceId($plan, $interval);

        $checkout = $organization->newSubscription('default', $price)
            ->checkout([
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => $organization->id,
                'metadata' => [
                    'organization_id' => $organization->id,
                    'plan_key' => $plan->key,
                    'interval' => $interval,
                ],
                'subscription_data' => [
                    'metadata' => [
                        'organization_id' => $organization->id,
                        'plan_key' => $plan->key,
                        'interval' => $interval,
                    ],
                ],
            ]);

        return [
            'url' => (string) $checkout->url,
            'id' => (string) $checkout->id,
        ];
    }

    public function createPortalSession(Organization $organization, string $returnUrl): array
    {
        if (! $organization->hasStripeId()) {
            $organization->createAsStripeCustomer();
        }

        return ['url' => $organization->billingPortalUrl($returnUrl)];
    }

    public function changePlan(Organization $organization, Plan $plan, string $interval, bool $atPeriodEnd): void
    {
        $subscription = $organization->subscription('default');

        if ($subscription === null || ! $subscription->valid()) {
            throw ApiException::make('no_subscription', 'This organization has no active paid subscription. Use checkout to subscribe.', 422);
        }

        $price = $this->priceId($plan, $interval);
        $stripe = Cashier::stripe();
        $stripeSubscription = $stripe->subscriptions->retrieve($subscription->stripe_id, []);

        $metadata = [
            'organization_id' => $organization->id,
            'plan_key' => $plan->key,
            'interval' => $interval,
        ];

        if (! $atPeriodEnd) {
            $stripe->subscriptions->update($subscription->stripe_id, [
                'items' => [[
                    'id' => $stripeSubscription->items->data[0]->id,
                    'price' => $price,
                ]],
                'proration_behavior' => 'create_prorations',
                'cancel_at_period_end' => false,
                'metadata' => $metadata,
            ]);

            return;
        }

        // Downgrades are scheduled for the end of the current billing period (BIL-2).
        $scheduleId = is_string($stripeSubscription->schedule ?? null)
            ? $stripeSubscription->schedule
            : ($stripeSubscription->schedule->id ?? null);

        $schedule = $scheduleId
            ? $stripe->subscriptionSchedules->retrieve($scheduleId, [])
            : $stripe->subscriptionSchedules->create(['from_subscription' => $subscription->stripe_id]);

        $currentPhase = $schedule->phases[0];

        $stripe->subscriptionSchedules->update($schedule->id, [
            'end_behavior' => SubscriptionSchedule::END_BEHAVIOR_RELEASE,
            'phases' => [
                [
                    'items' => [['price' => $currentPhase->items[0]->price, 'quantity' => 1]],
                    'start_date' => $currentPhase->start_date,
                    'end_date' => $currentPhase->end_date,
                ],
                [
                    'items' => [['price' => $price, 'quantity' => 1]],
                    'iterations' => 1,
                    'metadata' => $metadata,
                    'proration_behavior' => 'none',
                ],
            ],
            'metadata' => array_merge($metadata, ['pending_change' => 'downgrade']),
        ]);
    }

    public function cancel(Organization $organization): void
    {
        $subscription = $organization->subscription('default');

        if ($subscription === null || $subscription->canceled()) {
            throw ApiException::make('no_subscription', 'There is no active subscription to cancel.', 422);
        }

        $subscription->cancel();
    }

    public function resume(Organization $organization): void
    {
        $subscription = $organization->subscription('default');

        if ($subscription === null || ! $subscription->onGracePeriod()) {
            throw ApiException::make('no_subscription', 'There is no subscription scheduled for cancellation.', 422);
        }

        $subscription->resume();
    }

    public function invoices(Organization $organization): array
    {
        if (! $organization->hasStripeId()) {
            return [];
        }

        $invoices = [];

        foreach ($organization->invoices() as $invoice) {
            $invoices[] = [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'amount_paid' => $invoice->rawAmountPaid(),
                'currency' => $invoice->currency,
                'status' => $invoice->status,
                'hosted_invoice_url' => $invoice->hosted_invoice_url,
                'issued_at' => $invoice->date()->toIso8601String(),
            ];
        }

        return $invoices;
    }

    public function verifyWebhook(string $payload, ?string $signature): array
    {
        $secret = (string) config('cashier.webhook.secret');

        if ($secret === '' || $signature === null || $signature === '') {
            throw ApiException::make('invalid_signature', 'Webhook signature verification failed.', 400);
        }

        try {
            $event = Webhook::constructEvent(
                $payload,
                $signature,
                $secret,
                (int) config('cashier.webhook.tolerance', 300),
            );
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            Log::warning('Stripe webhook signature rejected', ['reason' => $e->getMessage()]);

            throw ApiException::make('invalid_signature', 'Webhook signature verification failed.', 400);
        }

        return $event->toArray();
    }

    private function priceId(Plan $plan, string $interval): string
    {
        $price = $plan->stripePriceId($interval);

        if ($price === null) {
            throw ApiException::make('price_not_configured', 'This plan is not configured for Stripe checkout.', 422);
        }

        return $price;
    }
}
