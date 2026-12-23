<?php

namespace App\Services\Billing\Contracts;

use App\Models\Organization;
use App\Models\Plan;

/**
 * Billing provider boundary. Stripe/Cashier code lives behind this interface
 * so the application can run with another provider or a local fake.
 */
interface BillingGateway
{
    public function name(): string;

    /**
     * Create a checkout session for a paid plan. The subscription changes only
     * after the provider sends a verified webhook.
     *
     * @return array{url: string, id: string}
     */
    public function createCheckoutSession(Organization $organization, Plan $plan, string $interval, string $successUrl, string $cancelUrl): array;

    /**
     * @return array{url: string}
     */
    public function createPortalSession(Organization $organization, string $returnUrl): array;

    /**
     * Request an upgrade or downgrade. The provider applies the change and
     * reports the result through a webhook. Downgrades take effect at period end.
     */
    public function changePlan(Organization $organization, Plan $plan, string $interval, bool $atPeriodEnd): void;

    public function cancel(Organization $organization): void;

    public function resume(Organization $organization): void;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function invoices(Organization $organization): array;

    /**
     * Verify the webhook signature and return the decoded event.
     *
     * @return array<string, mixed>
     */
    public function verifyWebhook(string $payload, ?string $signature): array;
}
