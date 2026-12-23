<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Jobs\StoreExceptionJob;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\InvoiceForm;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('names the Livewire component where the exception happened', function (): void {
    Queue::fake();
    config()->set('server-analytics.delivery', 'queue');
    config()->set('server-analytics.queue', ['system' => 'billing', 'connection' => 'analytics', 'name' => 'events']);
    config()->set('server-analytics.exceptions.enabled', true);
    Livewire::component('invoice-form', InvoiceForm::class);
    $handler = app(ExceptionHandler::class);

    try {
        Livewire::test('invoice-form')->call('crash');
    } catch (RuntimeException $exception) {
        $handler->report($exception);
    }

    Queue::assertPushed(StoreExceptionJob::class, fn (StoreExceptionJob $job): bool => $job->exception['origin_type'] === 'livewire'
        && $job->exception['origin'] === 'invoice-form'
        && $job->exception['message'] === 'database is down');
    Queue::assertPushed(StoreExceptionJob::class, 1);
});
