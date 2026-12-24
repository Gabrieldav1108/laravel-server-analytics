<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Jobs\StoreExceptionJob;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\ForgivingForm;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\InvoiceForm;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Queue::fake();
    config()->set('server-analytics.delivery', 'queue');
    config()->set('server-analytics.queue', ['system' => 'billing', 'connection' => 'analytics', 'name' => 'events']);
    config()->set('server-analytics.exceptions.enabled', true);
    Livewire::component('invoice-form', InvoiceForm::class);
    Livewire::component('forgiving-form', ForgivingForm::class);
});

it('names the Livewire component where the exception happened', function (): void {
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

it('sends the exceptions that never leave the component', function (string $component, string $method, string $class): void {
    Livewire::test($component)->call($method);

    Queue::assertPushed(StoreExceptionJob::class, fn (StoreExceptionJob $job): bool => $job->exception['class'] === $class
        && $job->exception['origin'] === $component);
    Queue::assertPushed(StoreExceptionJob::class, 1);
})->with([
    'validation' => ['invoice-form', 'validateDocument', ValidationException::class],
    'handled in exception()' => ['forgiving-form', 'crash', RuntimeException::class],
]);
