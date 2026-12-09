<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\ScreenToken;

beforeEach(function (): void {
    $this->sessionHash = str_repeat('a', 64);
    $this->token = app(ScreenToken::class)->issue(
        'invoices/{invoice}/edit',
        new Actor(tenant: 'ACME', userId: '42', plan: 'premium'),
        $this->sessionHash,
    );
});

it('queues the active time of the screen with the actor and the session of the token', function (): void {
    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => '5000'])
        ->assertNoContent()
        ->assertHeaderMissing('Set-Cookie');

    $event = $this->queuedEvents()[0];

    expect($this->queuedEvents())->toHaveCount(1)
        ->and($event)
        ->type->toBe('page.active')
        ->name->toBe('invoices/{invoice}/edit')
        ->tenant->toBe('ACME')
        ->user_id->toBe('42')
        ->plan->toBe('premium')
        ->session_hash->toBe($this->sessionHash)
        ->active_ms->toBe(5000)
        ->and($event)->not->toHaveKey('duration_ms');
});

it('accepts the limits of the active time', function (int $activeMs): void {
    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => $activeMs])->assertNoContent();

    expect($this->queuedEvents()[0]['active_ms'])->toBe($activeMs);
})->with([1_000, 43_200_000]);

it('refuses an invalid, missing or expired token', function (?string $token): void {
    $this->post('/_sa/screen-time', ['token' => $token, 'active_ms' => 5000])->assertForbidden();

    expect($this->queuedEvents())->toBeEmpty();
})->with([
    'tampered' => ['not-a-token'],
    'missing' => [null],
]);

it('refuses a token issued more than 24 hours ago', function (): void {
    $this->travel(24)->hours();
    $this->travel(1)->minutes();

    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => 5000])->assertForbidden();

    expect($this->queuedEvents())->toBeEmpty();
});

it('refuses an active time out of range', function (mixed $activeMs): void {
    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => $activeMs])->assertUnprocessable();

    expect($this->queuedEvents())->toBeEmpty();
})->with([
    'below one second' => [999],
    'above twelve hours' => [43_200_001],
    'not a number' => ['abc'],
    'decimal' => ['1500.5'],
    'missing' => [null],
]);

it('refuses a body larger than 2 KB', function (): void {
    $body = http_build_query(['token' => $this->token, 'active_ms' => 5000, 'padding' => str_repeat('a', 2048)]);

    $this->call('POST', '/_sa/screen-time', [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $body)
        ->assertStatus(413);

    expect($this->queuedEvents())->toBeEmpty();
});

it('limits each session to 60 sends per minute', function (): void {
    foreach (range(1, 60) as $attempt) {
        $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => 5000])->assertNoContent();
    }

    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => 5000])->assertTooManyRequests();

    $otherSession = app(ScreenToken::class)->issue('invoices', new Actor(tenant: 'ACME', userId: '43'), str_repeat('b', 64));
    $this->post('/_sa/screen-time', ['token' => $otherSession, 'active_ms' => 5000])->assertNoContent();

    expect($this->queuedEvents())->toHaveCount(61);
});

it('answers without recording while the package is disabled', function (): void {
    config()->set('server-analytics.enabled', false);

    $this->post('/_sa/screen-time', ['token' => $this->token, 'active_ms' => 5000])->assertNoContent();

    expect($this->queuedEvents())->toBeEmpty();
});
