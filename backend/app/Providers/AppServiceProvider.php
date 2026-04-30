<?php

namespace App\Providers;

use App\Application\Services\EmailSenderInterface;
use App\Application\Services\DomainAuthenticationService;
use App\Application\Services\LaunchReadinessService;
use App\Application\Services\QuotaServiceInterface;
use App\Application\Services\RateLimiterServiceInterface;
use App\Application\Services\UsageMeterInterface;
use App\Infrastructure\RateControl\AccountSendingLimitResolver;
use App\Infrastructure\RateControl\DatabaseQuotaService;
use App\Infrastructure\RateControl\DatabaseRateLimiterService;
use App\Infrastructure\RateControl\DatabaseUsageMeter;
use App\Infrastructure\Mail\SesEmailSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(EmailSenderInterface::class, SesEmailSender::class);
        $this->app->singleton(DomainAuthenticationService::class);
        $this->app->singleton(LaunchReadinessService::class);
        $this->app->singleton(AccountSendingLimitResolver::class);
        $this->app->bind(UsageMeterInterface::class, DatabaseUsageMeter::class);
        $this->app->bind(QuotaServiceInterface::class, DatabaseQuotaService::class);
        $this->app->bind(RateLimiterServiceInterface::class, DatabaseRateLimiterService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            $perMinute = max(1, (int) config('security.api_rate_limit_per_minute', 120));

            return Limit::perMinute($perMinute)
                ->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }
}
