<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Jobs\ProcessWebhookEvent;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Contracts\BillingGateway;
use App\Services\Billing\FakeBillingGateway;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\WebhookIngestor;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class BillingController extends Controller
{
    /**
     * Public plan catalog from the database (BIL-1).
     */
    public function plans(): JsonResponse
    {
        $plans = Plan::query()->where('is_active', true)->orderBy('sort_order')->get();

        return ApiResponse::data(PlanResource::collection($plans), [
            'currency' => config('plans.currency', 'usd'),
        ]);
    }

    /**
     * Billing overview. Owner only (BIL-3).
     */
    public function show(Request $request, BillingGateway $gateway, PlanLimits $limits): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('viewBilling', $organization);

        $plan = $limits->planFor($organization);

        return ApiResponse::data([
            'provider' => $gateway->name(),
            'plan' => (new PlanResource($plan))->resolve($request),
            'interval' => $organization->billing_interval,
            'status' => $organization->subscription_status,
            'cancel_at' => $organization->subscription_ends_at?->toIso8601String(),
            'current_period_ends_at' => $organization->current_period_ends_at?->toIso8601String(),
            'pending_change' => $organization->pending_plan_key ? [
                'plan_key' => $organization->pending_plan_key,
                'interval' => $organization->pending_billing_interval,
                'effective_at' => $organization->pending_change_at?->toIso8601String(),
            ] : null,
            'usage' => [
                'seats' => $limits->seatsUsed($organization),
                'projects' => $organization->projects()->count(),
                'api_keys' => $organization->apiKeys()->whereNull('revoked_at')->count(),
            ],
            'payment_method' => $organization->pm_type ? [
                'type' => $organization->pm_type,
                'last_four' => $organization->pm_last_four,
            ] : null,
        ]);
    }

    /**
     * Start checkout for a paid plan (BIL-2).
     */
    public function checkout(Request $request, BillingGateway $gateway, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $validated = $this->validatePlan($request);

        if ($validated['plan'] === 'free') {
            throw ApiException::make('invalid_plan', 'The Free plan does not require checkout.', 422);
        }

        $plan = Plan::query()->where('key', $validated['plan'])->where('is_active', true)->firstOrFail();

        if ($organization->plan_key !== 'free' && $organization->subscriptions()->where('type', 'default')->whereIn('stripe_status', ['active', 'trialing', 'past_due'])->exists()) {
            throw ApiException::make('already_subscribed', 'This organization already has a subscription. Change the plan instead.', 422);
        }

        $frontend = rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/settings/billing';

        $session = $gateway->createCheckoutSession(
            $organization,
            $plan,
            $validated['interval'],
            $frontend.'?checkout=success',
            $frontend.'?checkout=cancelled',
        );

        $audit->record('billing.checkout_started', $organization, $organization->id, ['plan' => $plan->key, 'interval' => $validated['interval']]);

        return ApiResponse::data($session);
    }

    /**
     * Complete a checkout on the local fake provider by sending signed webhook events.
     */
    public function completeFakeCheckout(Request $request, BillingGateway $gateway): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        if (! $gateway instanceof FakeBillingGateway) {
            throw ApiException::notFound();
        }

        $request->validate(['session' => ['required', 'string']]);
        $gateway->completeCheckout($request->string('session')->toString(), $organization);

        return ApiResponse::data(['completed' => true, 'plan_key' => $organization->refresh()->plan_key]);
    }

    /**
     * Upgrade or downgrade. Upgrades apply immediately after the webhook; downgrades apply at period end (BIL-2).
     */
    public function change(Request $request, BillingGateway $gateway, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $validated = $this->validatePlan($request);
        $target = Plan::query()->where('key', $validated['plan'])->where('is_active', true)->firstOrFail();
        $current = Plan::query()->where('key', $organization->plan_key)->first();

        if ($organization->plan_key === 'free') {
            throw ApiException::make('no_subscription', 'Use checkout to start a paid subscription.', 422);
        }

        if ($target->key === $organization->plan_key && ($validated['interval'] === $organization->billing_interval || $target->key === 'free')) {
            throw ApiException::make('same_plan', 'The organization is already on this plan.', 422);
        }

        $downgrade = $target->sort_order < ($current !== null ? $current->sort_order : 0)
            || ($target->key === $organization->plan_key && $validated['interval'] === 'monthly' && $organization->billing_interval === 'yearly');

        $gateway->changePlan($organization, $target, $validated['interval'], $downgrade);

        $audit->record('billing.plan_change_requested', $organization, $organization->id, [
            'from' => $organization->plan_key,
            'to' => $target->key,
            'interval' => $validated['interval'],
            'downgrade' => $downgrade,
        ]);

        return ApiResponse::data([
            'requested' => true,
            'downgrade' => $downgrade,
            'message' => $downgrade
                ? 'The downgrade is scheduled for the end of the current billing period.'
                : 'The plan change was requested and will apply once the payment provider confirms it.',
        ], [], 202);
    }

    public function cancel(Request $request, BillingGateway $gateway, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $gateway->cancel($organization);
        $audit->record('billing.cancellation_requested', $organization, $organization->id);

        return ApiResponse::data([
            'requested' => true,
            'message' => 'Cancellation was requested. The subscription stays active until the end of the billing period once confirmed.',
        ], [], 202);
    }

    public function resume(Request $request, BillingGateway $gateway, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $gateway->resume($organization);
        $audit->record('billing.resume_requested', $organization, $organization->id);

        return ApiResponse::data(['requested' => true], [], 202);
    }

    /**
     * Customer portal. Owner only (BIL-3).
     */
    public function portal(Request $request, BillingGateway $gateway): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $returnUrl = rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/settings/billing';

        return ApiResponse::data($gateway->createPortalSession($organization, $returnUrl));
    }

    /**
     * Invoices. Owner only (BIL-3).
     */
    public function invoices(Request $request, BillingGateway $gateway): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('viewBilling', $organization);

        try {
            $invoices = $gateway->invoices($organization);
        } catch (Throwable $e) {
            Log::warning('Unable to load invoices', ['organization_id' => $organization->id, 'error' => $e->getMessage()]);

            throw ApiException::make('invoices_unavailable', 'Invoices could not be loaded right now.', 502);
        }

        return ApiResponse::data($invoices);
    }

    /**
     * Stripe webhook endpoint. Signature verified, idempotent by event ID (BIL-5).
     */
    public function webhook(Request $request, BillingGateway $gateway, WebhookIngestor $ingestor): JsonResponse
    {
        $event = $gateway->verifyWebhook($request->getContent(), $request->header('Stripe-Signature') ?? $request->header('X-Webhook-Signature'));

        if (! isset($event['id'])) {
            return ApiResponse::error('invalid_payload', 'Webhook payload is invalid.', 400);
        }

        $record = $ingestor->store($gateway->name(), $event);

        if ($record->processed_at === null) {
            ProcessWebhookEvent::dispatch($record->id);
        }

        return ApiResponse::data([
            'received' => true,
            'duplicate' => ! $record->wasRecentlyCreated,
        ]);
    }

    /**
     * @return array{plan: string, interval: string}
     */
    private function validatePlan(Request $request): array
    {
        return $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('is_active', true)],
            'interval' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
