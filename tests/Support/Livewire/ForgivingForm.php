<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire;

use Closure;
use Livewire\Component;
use RuntimeException;
use Throwable;

final class ForgivingForm extends Component
{
    public function crash(): void
    {
        throw new RuntimeException('database is down');
    }

    public function exception(Throwable $e, Closure $stopPropagation): void
    {
        $stopPropagation();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
