<?php

namespace App\Providers;

use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Services\Billing\Contracts\BillingGateway;
use App\Services\Billing\FakeBillingGateway;
use App\Services\Billing\StripeBillingGateway;
use App\Session\DatabaseSessionHandler;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BillingGateway::class, function () {
            $driver = config('billing.driver');

            if ($driver === 'stripe' || ($driver === 'auto' && filled(config('cashier.secret')))) {
                return new StripeBillingGateway;
            }

            return new FakeBillingGateway;
        });
    }

    public function boot(): void
    {
        Model::preventLazyLoading(false);

        Session::extend('database', function ($app) {
            $connection = $app['db']->connection($app['config']->get('session.connection'));

            return new DatabaseSessionHandler(
                $connection,
                $app['config']->get('session.table'),
                $app['config']->get('session.lifetime'),
                $app,
            );
        });

        // Organization is the billable model (section 6).
        Cashier::useCustomerModel(Organization::class);
        Cashier::useSubscriptionModel(Subscription::class);
        Cashier::useSubscriptionItemModel(SubscriptionItem::class);
        Cashier::ignoreRoutes();

        // Auth flows are exposed through the versioned JSON API.
        Fortify::ignoreRoutes();

        Password::defaults(fn () => Password::min(10));

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return rtrim((string) config('app.frontend_url'), '/').'/reset-password?token='.$token.'&email='.urlencode($notifiable->getEmailForPasswordReset());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        if (class_exists(Scramble::class)) {
            Scramble::configure()
                ->routes(fn ($route) => Str::startsWith($route->uri, 'api/v1'))
                ->withDocumentTransformers(function (OpenApi $openApi) {
                    $openApi->secure(SecurityScheme::apiKey('cookie', 'laravel_session')->as('session'));
                });
        }

        $assignUlid = function ($notification) {
            if (! $notification->getKey() || strlen((string) $notification->getKey()) !== 26) {
                $notification->setAttribute($notification->getKeyName(), (string) Str::ulid());
            }
        };

        DatabaseNotification::creating($assignUlid);
        \App\Models\DatabaseNotification::creating($assignUlid);
    }
}
