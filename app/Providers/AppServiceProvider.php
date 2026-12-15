<?php

namespace App\Providers;

use App\Mail\Transports\BrevoTransport;
use App\Models\RestockRequest;
use App\Policies\RestockRequestPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production' || str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        Gate::policy(RestockRequest::class, RestockRequestPolicy::class);

        Mail::extend('brevo', function () {
            return new BrevoTransport(
                (string) config('services.brevo.key', ''),
                (string) config('services.brevo.endpoint', 'https://api.brevo.com/v3/smtp/email')
            );
        });
    }
}
