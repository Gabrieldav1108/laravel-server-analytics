<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class ScreenToken
{
    public const LIFETIME_SECONDS = 86_400;

    public function issue(string $screen, Actor $actor, ?string $sessionHash): string
    {
        return Crypt::encryptString((string) json_encode([
            'screen' => $screen,
            'tenant' => $actor->tenant,
            'user_id' => $actor->userId,
            'plan' => $actor->plan,
            'session_hash' => $sessionHash,
            'issued_at' => now()->getTimestamp(),
        ]));
    }

    public function read(string $token): ?ScreenVisit
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($payload)
            || ! is_string($payload['screen'] ?? null)
            || ! is_string($payload['user_id'] ?? null)
            || ! is_int($payload['issued_at'] ?? null)
            || now()->getTimestamp() - $payload['issued_at'] > self::LIFETIME_SECONDS) {
            return null;
        }

        return new ScreenVisit(
            screen: $payload['screen'],
            actor: new Actor(
                tenant: ServerAnalytics::stringOrNull($payload['tenant'] ?? null),
                userId: $payload['user_id'],
                plan: ServerAnalytics::stringOrNull($payload['plan'] ?? null),
            ),
            sessionHash: ServerAnalytics::stringOrNull($payload['session_hash'] ?? null),
        );
    }
}
