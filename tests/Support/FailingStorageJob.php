<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests\Support;

use Gabrieldav1108\ServerAnalytics\Contracts\StoresExceptions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

final class FailingStorageJob implements ShouldQueue, StoresExceptions
{
    use Queueable;

    public function handle(): void
    {
        throw new RuntimeException('database is down');
    }
}
