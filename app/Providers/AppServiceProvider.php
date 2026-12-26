<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use App\Models\OrderItem;
use App\Observers\OrderItemObserver;
use App\Observers\ActivityObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope is a dev dependency, so production images do not have it
        if (class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Model::preventLazyLoading(true);

        // Laravel registers the classes in app/Listeners by itself.
        // Registering one here as well would make it run twice.

        // Global activity observer for all models
        Event::listen('eloquent.*', function ($eventName, $payload) {
            if (!isset($payload[0]) || !($payload[0] instanceof Model)) {
                return;
            }

            $model = $payload[0];
            $observer = app(ActivityObserver::class);

            if (str_contains($eventName, 'eloquent.created:')) {
                $observer->created($model);
            } elseif (str_contains($eventName, 'eloquent.updated:')) {
                $observer->updated($model);
            } elseif (str_contains($eventName, 'eloquent.deleted:')) {
                $observer->deleted($model);
            }
        });
        OrderItem::observe(OrderItemObserver::class);
    }
}
