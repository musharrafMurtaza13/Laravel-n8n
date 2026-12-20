<?php

namespace App\Providers;

use App\Domain\Shared\Contracts\DomainEvent;
use App\Integrations\Webhooks\Listeners\ForwardDomainEventToWebhook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Every DomainEvent (user.registered, later assignment.published,
        // fee_voucher.generated, ...) is forwarded to the webhook target.
        Event::listen(DomainEvent::class, ForwardDomainEventToWebhook::class);

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $tooMany = fn () => response()->json(
            ['message' => 'Too many attempts. Please try again later.'],
            429,
        );

        // Per email (stops password guessing on one account) and per IP
        // (stops spraying many accounts from one client).
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:email:'.strtolower((string) $request->input('email')))->response($tooMany),
            Limit::perMinute(20)->by('login:ip:'.$request->ip())->response($tooMany),
        ]);

        RateLimiter::for('auth-register', fn (Request $request) => [
            Limit::perMinute(5)->by('register:ip:'.$request->ip())->response($tooMany),
            Limit::perHour(30)->by('register:ip-hour:'.$request->ip())->response($tooMany),
        ]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
