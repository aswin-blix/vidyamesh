<?php

namespace App\Platform\Identity;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Notifications\ChannelIdentityNotifier;
use App\Platform\Identity\Store\AccessToken;
use App\Platform\Identity\Store\IdentityUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IdentityNotifier::class, ChannelIdentityNotifier::class);
    }

    public function boot(): void
    {
        Auth::provider('identity', fn (Application $app, array $config) => new IdentityUserProvider($app->make(Hasher::class), $config['model']));

        Sanctum::usePersonalAccessTokenModel(AccessToken::class);

        // Every sign-in endpoint, per IP address. The per-number and per-login limits are tighter.
        RateLimiter::for('sign-in', fn (Request $request) => Limit::perMinute((int) config('identity.sign_in_per_minute'))->by((string) $request->ip()));
    }
}
