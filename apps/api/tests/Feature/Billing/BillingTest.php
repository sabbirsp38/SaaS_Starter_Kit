<?php

use App\Jobs\ProcessWebhookEvent;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Project;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Billing\Contracts\BillingGateway;
use App\Services\Billing\FakeBillingGateway;
use App\Services\Billing\SubscriptionStateUpdater;
use App\Services\Billing\WebhookIngestor;

function stripeSignature(string $payload, string $secret = 'whsec_testing'): string
{
    $timestamp = time();

    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
}

function subscriptionEvent(Organization $organization, string $eventId, string $plan, string $interval = 'monthly', array $overrides = []): array
{
    return [
        'id' => $eventId,
        'object' => 'event',
        'type' => $overrides['type'] ?? 'customer.subscription.updated',
        'data' => [
            'object' => array_merge([
                'id' => 'sub_'.$organization->id,
                'object' => 'subscription',
                'customer' => 'cus_'.$organization->id,
                'status' => 'active',
                'cancel_at_period_end' => false,
                'current_period_end' => now()->addMonth()->getTimestamp(),
                'metadata' => [
                    'organization_id' => $organization->id,
                    'plan_key' => $plan,
                    'interval' => $interval,
                ],
                'items' => [
                    'data' => [[
                        'id' => 'si_'.$organization->id,
                        'price' => ['id' => FakeBillingGateway::priceId($plan, $interval), 'product' => 'prod_'.$plan],
                        'quantity' => 1,
                    ]],
                ],
            ], $overrides['object'] ?? []),
        ],
    ];
}

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->organization = organizationOwnedBy($this->owner);
});

it('serves Free, Pro and Business plans with monthly and yearly prices from the database (BIL-1)', function () {
    $response = $this->getJson('/api/v1/plans')->assertOk();

    $plans = collect($response->json('data'))->keyBy('key');
    expect($plans->keys()->all())->toBe(['free', 'pro', 'business']);

    foreach (['free', 'pro', 'business'] as $key) {
        expect($plans[$key]['prices'])->toHaveKeys(['monthly', 'yearly']);
        expect($plans[$key]['limits'])->toHaveKeys(['seats', 'projects', 'api_keys']);
    }

    Plan::query()->where('key', 'pro')->update(['prices' => ['monthly' => 3100, 'yearly' => 31000]]);
    $this->getJson('/api/v1/plans')->assertJsonPath('data.1.prices.monthly', 3100);
});

it('does not change subscription state from checkout itself, only from webhooks (BIL-2)', function () {
    $response = $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/checkout', [
        'plan' => 'pro',
        'interval' => 'monthly',
    ])->assertOk();

    expect($this->organization->fresh()->plan_key)->toBe('free');

    $session = $response->json('data.id');
    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/checkout/complete', [
        'session' => $session,
    ])->assertOk();

    expect($this->organization->fresh()->plan_key)->toBe('pro');
    expect(WebhookEvent::query()->where('status', 'processed')->count())->toBeGreaterThan(0);
});

it('rejects webhooks with an invalid signature (BIL-5)', function () {
    config(['billing.driver' => 'stripe']);
    app()->forgetInstance(BillingGateway::class);

    $payload = json_encode(subscriptionEvent($this->organization, 'evt_bad_sig', 'business'));

    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => stripeSignature($payload, 'wrong-secret'),
    ], $payload)->assertStatus(400)->assertJsonPath('error.code', 'invalid_signature');

    $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(400);

    expect(WebhookEvent::query()->count())->toBe(0);
    expect($this->organization->fresh()->plan_key)->toBe('free');
});

it('processes verified Stripe webhooks once and ignores replays (BIL-5)', function () {
    config(['billing.driver' => 'stripe', 'queue.default' => 'sync']);
    app()->forgetInstance(BillingGateway::class);

    $payload = json_encode(subscriptionEvent($this->organization, 'evt_replay_1', 'pro'));

    $send = fn () => $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => stripeSignature($payload),
    ], $payload);

    $send()->assertOk()->assertJsonPath('data.duplicate', false);
    expect($this->organization->fresh()->plan_key)->toBe('pro');

    // Simulate a later change, then replay the old event: it must not be applied again.
    $this->organization->forceFill(['plan_key' => 'business'])->save();

    $send()->assertOk()->assertJsonPath('data.duplicate', true);
    $send()->assertOk()->assertJsonPath('data.duplicate', true);

    expect(WebhookEvent::query()->where('event_id', 'evt_replay_1')->count())->toBe(1);
    expect(WebhookEvent::query()->where('event_id', 'evt_replay_1')->value('attempts'))->toBe(1);
    expect($this->organization->fresh()->plan_key)->toBe('business');
});

it('schedules downgrades for the end of the period (BIL-2)', function () {
    $this->organization->forceFill([
        'plan_key' => 'business',
        'billing_interval' => 'monthly',
        'current_period_ends_at' => now()->addDays(12),
    ])->save();

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/change', [
        'plan' => 'pro',
        'interval' => 'monthly',
    ])->assertStatus(202)->assertJsonPath('data.downgrade', true);

    $organization = $this->organization->fresh();
    expect($organization->plan_key)->toBe('business');
    expect($organization->pending_plan_key)->toBe('pro');

    app(FakeBillingGateway::class)->applyPendingChange($organization);

    $organization->refresh();
    expect($organization->plan_key)->toBe('pro');
    expect($organization->pending_plan_key)->toBeNull();
});

it('applies upgrades after the provider confirms them (BIL-2)', function () {
    $this->organization->forceFill(['plan_key' => 'pro', 'billing_interval' => 'monthly'])->save();

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/change', [
        'plan' => 'business',
        'interval' => 'yearly',
    ])->assertStatus(202)->assertJsonPath('data.downgrade', false);

    $organization = $this->organization->fresh();
    expect($organization->plan_key)->toBe('business');
    expect($organization->billing_interval)->toBe('yearly');
});

it('cancels at period end and can resume (BIL-2)', function () {
    app(FakeBillingGateway::class)->emitSubscription ?? null;
    $event = subscriptionEvent($this->organization, 'evt_start', 'pro');
    $record = app(WebhookIngestor::class)->store('fake', $event);
    ProcessWebhookEvent::dispatchSync($record->id);

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/cancel')->assertStatus(202);

    $organization = $this->organization->fresh();
    expect($organization->plan_key)->toBe('pro');
    expect($organization->subscription_ends_at)->not->toBeNull();

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/billing/resume')->assertStatus(202);
    expect($this->organization->fresh()->subscription_ends_at)->toBeNull();

    $deleted = subscriptionEvent($this->organization, 'evt_deleted', 'pro', 'monthly', ['type' => 'customer.subscription.deleted']);
    $record = app(WebhookIngestor::class)->store('fake', $deleted);
    ProcessWebhookEvent::dispatchSync($record->id);

    expect($this->organization->fresh()->plan_key)->toBe('free');
});

it('records failed webhook processing and retries (BIL-5)', function () {
    $record = WebhookEvent::query()->create([
        'provider' => 'fake',
        'event_id' => 'evt_failure',
        'type' => 'customer.subscription.updated',
        'payload' => subscriptionEvent($this->organization, 'evt_failure', 'pro'),
        'status' => 'pending',
    ]);

    $updater = Mockery::mock(SubscriptionStateUpdater::class);
    $updater->shouldReceive('apply')->andThrow(new RuntimeException('database unavailable'));
    app()->instance(SubscriptionStateUpdater::class, $updater);

    try {
        (new ProcessWebhookEvent($record->id))->handle($updater);
    } catch (RuntimeException) {
        // rethrown so the queue retries the job
    }

    $record->refresh();
    expect($record->status)->toBe('failed');
    expect($record->error)->toBe('database unavailable');
    expect($record->processed_at)->toBeNull();
    expect((new ProcessWebhookEvent($record->id))->tries)->toBeGreaterThan(1);
});

it('restricts invoices and the customer portal to the owner (BIL-3)', function () {
    $admin = User::factory()->create();
    addMember($this->organization, $admin, Membership::ROLE_ADMIN);
    $member = User::factory()->create();
    addMember($this->organization, $member);

    $base = '/api/v1/organizations/'.$this->organization->slug.'/billing';

    foreach ([$admin, $member] as $user) {
        $this->actingAs($user)->getJson($base.'/invoices')->assertStatus(403);
        $this->actingAs($user)->postJson($base.'/portal')->assertStatus(403);
        $this->actingAs($user)->getJson($base)->assertStatus(403);
        $this->actingAs($user)->postJson($base.'/checkout', ['plan' => 'pro', 'interval' => 'monthly'])->assertStatus(403);
    }

    $this->actingAs($this->owner)->getJson($base.'/invoices')->assertOk();
    $this->actingAs($this->owner)->postJson($base.'/portal')->assertOk()->assertJsonStructure(['data' => ['url']]);
});

it('enforces feature limits on the server with 402 plan_limit (BIL-4)', function () {
    foreach (range(1, 3) as $i) {
        $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/projects', ['name' => 'Project '.$i])
            ->assertCreated();
    }

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/projects', ['name' => 'Project 4'])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'plan_limit');

    expect(Project::query()->where('organization_id', $this->organization->id)->count())->toBe(3);

    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/api-keys', ['name' => 'One', 'scopes' => ['projects:read']])->assertCreated();
    $this->actingAs($this->owner)->postJson('/api/v1/organizations/'.$this->organization->slug.'/api-keys', ['name' => 'Two', 'scopes' => ['projects:read']])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'plan_limit');
});
