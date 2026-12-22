<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Facades\Analytics;
use Gabrieldav1108\ServerAnalytics\Listeners\RecordLivewireAction;
use Livewire\EventBus;

it('boots without registering the livewire listener when livewire is not registered', function (): void {
    expect(app()->bound(EventBus::class))->toBeFalse()
        ->and(app()->resolved(RecordLivewireAction::class))->toBeFalse();

    Analytics::action('report.exported');

    expect($this->queuedEvents())->toHaveCount(1);
});
