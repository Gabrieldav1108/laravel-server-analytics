<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Closure;
use Gabrieldav1108\ServerAnalytics\Console\FlushCommand;
use Gabrieldav1108\ServerAnalytics\Http\Middleware\RecordPageView;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordAuthentication;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordException;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordLivewireAction;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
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
        $this->app->singleton(ExceptionOrigin::class);
        $this->app->singleton(RecordException::class);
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
        $this->listenToExceptions();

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
            app(ExceptionOrigin::class)->livewireFailed($target, $exception);
            app(RecordException::class)->record($exception);
        });
    }

    private function listenToExceptions(): void
    {
        Event::listen(JobProcessing::class, [ExceptionOrigin::class, 'jobStarting']);
        Event::listen(JobProcessed::class, [ExceptionOrigin::class, 'jobFinished']);
        Event::listen(Looping::class, [ExceptionOrigin::class, 'forgetJobs']);
        Event::listen(CommandStarting::class, [ExceptionOrigin::class, 'commandStarting']);
        Event::listen(CommandFinished::class, [ExceptionOrigin::class, 'commandFinished']);

        Event::listen(RequestHandled::class, [RecordException::class, 'requestHandled']);
        Event::listen(MessageLogged::class, [RecordException::class, 'messageLogged']);
        Event::listen(JobExceptionOccurred::class, [RecordException::class, 'jobFailed']);
        Event::listen(ScheduledTaskFailed::class, [RecordException::class, 'scheduledTaskFailed']);

        $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler): void {
            if (! method_exists($handler, 'reportable')) {
                return;
            }

            $handler->reportable(static function (Throwable $exception): void {
                app(RecordException::class)->record($exception);
            });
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
