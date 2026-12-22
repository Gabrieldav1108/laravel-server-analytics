<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Closure;
use Gabrieldav1108\ServerAnalytics\Console\FlushCommand;
use Gabrieldav1108\ServerAnalytics\Http\Middleware\RecordPageView;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordAuthentication;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordLivewireAction;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\EventBus;
use Throwable;

class ServerAnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/server-analytics.php', 'server-analytics');
        $this->app->singleton(RecordLivewireAction::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/server-analytics.php' => config_path('server-analytics.php'),
        ], 'server-analytics-config');

        $this->loadRoutesFrom(__DIR__.'/../routes/server-analytics.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'server-analytics');
        Blade::componentNamespace('Gabrieldav1108\\ServerAnalytics\\View\\Components', 'server-analytics');

        Event::listen(Login::class, [RecordAuthentication::class, 'login']);
        Event::listen(Logout::class, [RecordAuthentication::class, 'logout']);
        Event::listen(Failed::class, [RecordAuthentication::class, 'failed']);

        $this->listenToLivewire();

        $this->callAfterResolving(Kernel::class, $this->registerMiddleware(...));

        if ($this->app->runningInConsole()) {
            $this->commands([FlushCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, $this->scheduleFlush(...));
    }

    private function listenToLivewire(): void
    {
        if (! class_exists(EventBus::class) || ! $this->app->bound(EventBus::class)) {
            return;
        }

        $eventBus = $this->app->make(EventBus::class);

        $eventBus->on('call', static fn (Component $component, string $method, mixed $params, mixed $context, mixed $returnEarly, ?array $metadata = null): ?Closure => app(RecordLivewireAction::class)->call($component, $method, $metadata ?? []));

        $eventBus->on('exception', static function (object $target, Throwable $exception): void {
            app(RecordLivewireAction::class)->exception($target, $exception);
        });
    }

    private function registerMiddleware(Kernel $kernel): void
    {
        if (! $kernel instanceof HttpKernel) {
            return;
        }

        $availableGroups = array_keys($kernel->getMiddlewareGroups());

        foreach (array_intersect((array) config('server-analytics.middleware_groups'), $availableGroups) as $group) {
            $kernel->prependMiddlewareToGroup($group, RecordPageView::class);
        }
    }

    private function scheduleFlush(Schedule $schedule): void
    {
        if (! ServerAnalytics::enabled() || ServerAnalytics::deliversToQueue()) {
            return;
        }

        $schedule->command(FlushCommand::class)->everyMinute()->withoutOverlapping()->runInBackground();
    }
}
