<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Closure;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ServerAnalytics
{
    private static ?Closure $actorResolver = null;

    /** @param  (Closure(): ?Actor)|null  $resolver */
    public static function resolveActorUsing(?Closure $resolver): void
    {
        self::$actorResolver = $resolver;
    }

    public static function currentActor(): Actor
    {
        try {
            return self::$actorResolver === null
                ? new Actor(tenant: null, userId: self::stringOrNull(Auth::id()))
                : (self::$actorResolver)() ?? Actor::anonymous();
        } catch (Throwable) {
            return Actor::anonymous();
        }
    }

    public static function enabled(): bool
    {
        return (bool) config('server-analytics.enabled') && self::deliveryIsConfigured();
    }

    public static function deliversToQueue(): bool
    {
        return config('server-analytics.delivery') === 'queue';
    }

    public static function recordsExceptions(): bool
    {
        return (bool) config('server-analytics.exceptions.enabled') && self::deliversToQueue() && self::enabled();
    }

    public static function sessionHash(): ?string
    {
        if (! request()->hasSession()) {
            return null;
        }

        return hash_hmac('sha256', request()->session()->getId(), (string) config('app.key'));
    }

    public static function stringOrNull(mixed $value): ?string
    {
        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }

    private static function deliveryIsConfigured(): bool
    {
        return match (config('server-analytics.delivery')) {
            'queue' => filled(config('server-analytics.queue.system')) && filled(config('server-analytics.queue.connection')),
            'http' => filled(config('server-analytics.endpoint')) && filled(config('server-analytics.token')),
            default => false,
        };
    }
}
