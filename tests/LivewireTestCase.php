<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests;

use Gabrieldav1108\ServerAnalytics\ServerAnalyticsServiceProvider;
use Livewire\LivewireServiceProvider;

abstract class LivewireTestCase extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, ServerAnalyticsServiceProvider::class];
    }
}
