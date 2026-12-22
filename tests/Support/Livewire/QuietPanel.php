<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire;

use Gabrieldav1108\ServerAnalytics\Attributes\NotRecorded;
use Livewire\Component;

#[NotRecorded]
final class QuietPanel extends Component
{
    public function save(): void {}

    public function render(): string
    {
        return '<div></div>';
    }
}
