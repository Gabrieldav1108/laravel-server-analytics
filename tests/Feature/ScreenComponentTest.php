<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\ScreenToken;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware('web')->get('/invoices/{invoice}/edit', fn (): string => Blade::render('<x-server-analytics::screen />'));

    $this->tokenIn = function (string $html): string {
        preg_match('/data-token="([^"]+)"/', $html, $match);

        return html_entity_decode($match[1] ?? '');
    };
});

it('renders a hidden element with the endpoint and an encrypted token of the screen', function (): void {
    ServerAnalytics::resolveActorUsing(fn (): Actor => new Actor(tenant: 'ACME', userId: '42', plan: 'premium'));

    $html = (string) $this->get('/invoices/123/edit?document=12345678900')->assertOk()->getContent();

    $visit = app(ScreenToken::class)->read(($this->tokenIn)($html));

    expect($html)
        ->toContain('hidden')
        ->toContain('data-server-analytics-screen')
        ->toContain('data-endpoint="http://localhost/_sa/screen-time"')
        ->not->toContain('12345678900')
        ->not->toContain('123/edit')
        ->not->toContain('ACME')
        ->and($visit?->screen)->toBe('invoices/{invoice}/edit')
        ->and($visit?->actor)->toEqual(new Actor(tenant: 'ACME', userId: '42', plan: 'premium'))
        ->and($visit?->sessionHash)->toMatch('/^[a-f0-9]{64}$/');
});

it('renders nothing for a visitor without user', function (): void {
    expect(trim((string) $this->get('/invoices/1/edit')->assertOk()->getContent()))->toBe('');
});

it('renders nothing while the package is disabled', function (): void {
    config()->set('server-analytics.enabled', false);
    ServerAnalytics::resolveActorUsing(fn (): Actor => new Actor(tenant: 'ACME', userId: '42'));

    expect(trim((string) $this->get('/invoices/1/edit')->assertOk()->getContent()))->toBe('');
});
