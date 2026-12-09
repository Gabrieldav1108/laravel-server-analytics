<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

final readonly class ScreenVisit
{
    public function __construct(
        public string $screen,
        public Actor $actor,
        public ?string $sessionHash,
    ) {}

    public function rateLimitKey(): string
    {
        return 'server-analytics:screen-time:'.($this->sessionHash ?? $this->actor->tenant.'|'.$this->actor->userId);
    }
}
