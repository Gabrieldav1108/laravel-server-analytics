<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Jobs;

use Gabrieldav1108\ServerAnalytics\Contracts\EventReceiver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StoreEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $timeout = 30;

    /** @param  array<string, mixed>  $event */
    public function __construct(public readonly string $system, public readonly array $event) {}

    public function handle(EventReceiver $receiver): void
    {
        $receiver->handle($this->system, $this->event);
    }
}
