<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Http\Controllers;

use Gabrieldav1108\ServerAnalytics\Enums\EventType;
use Gabrieldav1108\ServerAnalytics\Recorder;
use Gabrieldav1108\ServerAnalytics\ScreenToken;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

class RecordScreenTimeController
{
    public const MAX_BODY_BYTES = 2_048;

    public const MIN_ACTIVE_MS = 1_000;

    public const MAX_ACTIVE_MS = 43_200_000;

    public const SENDS_PER_MINUTE = 60;

    public function __construct(
        private readonly ScreenToken $screenToken,
        private readonly Recorder $recorder,
    ) {}

    public function __invoke(Request $request): Response
    {
        if ($this->bodyBytes($request) > self::MAX_BODY_BYTES) {
            return new Response(status: 413);
        }

        if (! ServerAnalytics::enabled()) {
            return new Response(status: 204);
        }

        $token = $request->input('token');
        $visit = is_string($token) ? $this->screenToken->read($token) : null;

        if ($visit === null) {
            return new Response(status: 403);
        }

        if (RateLimiter::tooManyAttempts($visit->rateLimitKey(), self::SENDS_PER_MINUTE)) {
            return new Response(status: 429);
        }

        RateLimiter::hit($visit->rateLimitKey());

        $activeMs = filter_var($request->input('active_ms'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::MIN_ACTIVE_MS, 'max_range' => self::MAX_ACTIVE_MS],
        ]);

        if ($activeMs === false) {
            return new Response(status: 422);
        }

        $this->recorder->record(EventType::PageActive, $visit->screen, $visit->actor, [
            'session_hash' => $visit->sessionHash,
            'active_ms' => $activeMs,
        ]);

        return new Response(status: 204);
    }

    private function bodyBytes(Request $request): int
    {
        return max(strlen((string) $request->getContent()), (int) $request->header('Content-Length'));
    }
}
