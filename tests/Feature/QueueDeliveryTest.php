<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Contracts\EventReceiver;
use Gabrieldav1108\ServerAnalytics\Facades\Analytics;
use Gabrieldav1108\ServerAnalytics\Jobs\StoreEventJob;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config()->set('server-analytics.delivery', 'queue');
    config()->set('server-analytics.endpoint', null);
    config()->set('server-analytics.token', null);
    config()->set('server-analytics.queue', ['system' => 'billing', 'connection' => 'analytics', 'name' => 'events']);
});

it('dispatches page views to the configured queue without an endpoint or a token', function (): void {
    Queue::fake();
    Route::middleware('web')->get('invoices', fn (): string => 'ok');

    $this->get('invoices')->assertOk();

    Queue::assertPushed(StoreEventJob::class, 1);
    Queue::assertPushedOn('events', StoreEventJob::class, fn (StoreEventJob $job): bool => $job->connection === 'analytics'
        && $job->system === 'billing'
        && $job->event['type'] === 'page.view'
        && $job->event['name'] === 'invoices');
    expect($this->queuedEvents())->toBeEmpty();
});

it('hands the event to the receiver bound by the application that stores it', function (): void {
    config()->set('queue.connections.analytics', ['driver' => 'sync']);
    $receiver = new class implements EventReceiver
    {
        /** @var list<array{string, mixed}> */
        public array $received = [];

        public function handle(string $system, array $event): void
        {
            $this->received[] = [$system, $event['name']];
        }
    };
    app()->instance(EventReceiver::class, $receiver);

    Analytics::action('invoice.cancelled');

    expect($receiver->received)->toBe([['billing', 'invoice.cancelled']]);
});

it('records nothing when disabled', function (string $delivery): void {
    Queue::fake();
    config()->set('server-analytics.delivery', $delivery);
    config()->set('server-analytics.endpoint', 'https://analytics.test/api/v1/events');
    config()->set('server-analytics.token', 'emitter-token');
    config()->set('server-analytics.enabled', false);

    Analytics::action('invoice.cancelled');

    Queue::assertNothingPushed();
    expect($this->queuedEvents())->toBeEmpty();
})->with(['http', 'queue']);

it('stays off without a system, a connection or a known delivery', function (string $key): void {
    config()->set($key, $key === 'server-analytics.delivery' ? 'queues' : null);

    expect(ServerAnalytics::enabled())->toBeFalse();
})->with(['server-analytics.queue.system', 'server-analytics.queue.connection', 'server-analytics.delivery']);

it('does not schedule the flush', function (): void {
    app()->forgetInstance(Schedule::class);

    $flushes = collect(app(Schedule::class)->events())
        ->filter(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'server-analytics:flush'));

    expect($flushes)->toBeEmpty();
});

it('sends nothing when the flush runs by hand', function (): void {
    Http::fake();

    $this->artisan('server-analytics:flush')->assertSuccessful();

    Http::assertNothingSent();
});

it('answers the request and warns when the queue is down', function (): void {
    Log::spy();
    config()->set('queue.connections.analytics', ['driver' => 'redis', 'connection' => 'analytics', 'queue' => 'events']);
    config()->set('database.redis.analytics', ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.2]);
    Route::middleware('web')->get('invoices', fn (): string => 'ok');

    $this->get('invoices')->assertOk();

    Log::shouldHaveReceived('warning')->with('server-analytics: event dropped', Mockery::type('array'))->once();
});

it('drops an event that cannot be encoded instead of queueing an empty item', function (): void {
    Log::spy();
    config()->set('server-analytics.delivery', 'http');
    config()->set('server-analytics.endpoint', 'https://analytics.test/api/v1/events');
    config()->set('server-analytics.token', 'emitter-token');

    Analytics::action("invoice.\xB1");

    expect($this->redis->lrange('server-analytics:events', 0, -1))->toBeEmpty();
    Log::shouldHaveReceived('warning')->with('server-analytics: event dropped', Mockery::type('array'))->once();
});
