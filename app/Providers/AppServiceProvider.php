<?php

namespace App\Providers;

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
        \Illuminate\Pagination\Paginator::useBootstrapFour();

        // Activity log (audit trail): every data change and login / logout
        foreach (['created', 'updated', 'deleted', 'restored'] as $action) {
            \Illuminate\Support\Facades\Event::listen('eloquent.'.$action.': *', function (string $event, array $payload) use ($action) {
                if (($model = $payload[0] ?? null) instanceof \Illuminate\Database\Eloquent\Model) {
                    \App\Support\ActivityLogger::modelEvent($action, $model);
                }
            });
        }
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class,
            fn ($event) => \App\Support\ActivityLogger::auth('login', $event->user));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class,
            fn ($event) => \App\Support\ActivityLogger::auth('logout', $event->user));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class,
            fn ($event) => \App\Support\ActivityLogger::auth('login_failed', $event->user,
                'Percobaan login sebagai "'.\Illuminate\Support\Str::limit((string) collect($event->credentials)->except('password')->first(), 100).'"'));
    }
}

