<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class FailingJob implements ShouldQueue
{
    use Queueable;

    /** @param  class-string<Throwable>  $exceptionClass */
    public function __construct(private readonly string $exceptionClass = RuntimeException::class) {}

    public function handle(): void
    {
        throw new $this->exceptionClass('job failed');
    }
}
