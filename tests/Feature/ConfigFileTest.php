<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Gabrieldav1108\ServerAnalytics\ServerAnalyticsServiceProvider;

/** @param  array<string, mixed>  $config */
function registerWithConfigFile(array $config): void
{
    config()->set('server-analytics', $config);
    config()->set('queue.connections.analytics', null);
    config()->set('database.redis.analytics', null);

    (new ServerAnalyticsServiceProvider(app()))->register();
}

it('needs only a short config file to deliver through the queue', function (): void {
    registerWithConfigFile([
        'enabled' => true,
        'delivery' => 'queue',
        'queue' => ['system' => 'billing'],
        'exceptions' => ['enabled' => true],
    ]);

    expect(ServerAnalytics::enabled())->toBeTrue()
        ->and(ServerAnalytics::recordsExceptions())->toBeTrue()
        ->and(config('server-analytics.exceptions.per_minute'))->toBe(30)
        ->and(config('server-analytics.queue.name'))->toBe('events')
        ->and(config('queue.connections.analytics'))->toMatchArray(['driver' => 'redis', 'connection' => 'analytics', 'queue' => 'events'])
        ->and(config('database.redis.analytics'))->toMatchArray(['host' => '127.0.0.1', 'port' => 6379, 'database' => 0, 'prefix' => 'analytics:', 'timeout' => 0.3]);
});

it('replaces the lists of the config file instead of merging them', function (): void {
    registerWithConfigFile(['middleware_groups' => [], 'livewire_actions' => ['ignore' => ['invoice-form/*']]]);

    expect(config('server-analytics.middleware_groups'))->toBe([])
        ->and(config('server-analytics.livewire_actions'))->toBe(['enabled' => true, 'ignore' => ['invoice-form/*']]);
});

it('sends to another Redis when the config file names one', function (): void {
    registerWithConfigFile(['delivery' => 'queue', 'queue' => ['system' => 'billing', 'redis' => ['host' => 'redis.internal']]]);

    expect(config('database.redis.analytics'))->toMatchArray(['host' => 'redis.internal', 'port' => 6379, 'prefix' => 'analytics:']);
});

it('keeps the connections the application already has', function (): void {
    config()->set('server-analytics', ['delivery' => 'queue', 'queue' => ['system' => 'billing']]);
    config()->set('queue.connections.analytics', ['driver' => 'sync']);
    config()->set('database.redis.analytics', ['host' => 'own']);

    (new ServerAnalyticsServiceProvider(app()))->register();

    expect(config('queue.connections.analytics'))->toBe(['driver' => 'sync'])
        ->and(config('database.redis.analytics'))->toBe(['host' => 'own']);
});

it('creates no connection when it is not going to be used', function (array $config): void {
    registerWithConfigFile($config);

    expect(config('queue.connections.analytics'))->toBeNull()
        ->and(config('database.redis.analytics'))->toBeNull();
})->with([
    'disabled' => [['enabled' => false, 'delivery' => 'queue', 'queue' => ['system' => 'billing']]],
    'without a system' => [['delivery' => 'queue']],
    'http' => [['delivery' => 'http', 'endpoint' => 'https://analytics.test', 'token' => 'token']],
]);

it('reads the tenant from the session', function (mixed $company, ?string $tenant): void {
    config()->set('server-analytics.tenant_session_key', 'company.code');
    session()->put('company', $company);

    expect(ServerAnalytics::currentActor()->tenant)->toBe($tenant);
})->with([
    'array' => [['code' => 'ACME'], 'ACME'],
    'object' => [(object) ['code' => 'ACME'], 'ACME'],
    'missing' => [null, null],
    'invalid' => [['code' => 'ACME; DROP'], null],
]);

it('has no tenant without the session key', function (): void {
    session()->put('company', ['code' => 'ACME']);

    expect(ServerAnalytics::currentActor()->tenant)->toBeNull();
});
