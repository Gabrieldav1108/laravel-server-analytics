<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Facades\Analytics;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Invoice;
use Illuminate\Support\Facades\Log;

it('records a business action with the affected record but not its content', function (): void {
    $invoice = new Invoice;
    $invoice->id = 10;
    $invoice->customer_name = 'Jane Doe';

    Analytics::action('invoice.cancelled', $invoice);

    $event = $this->queuedEvents()[0];

    expect($event)
        ->type->toBe('action')
        ->name->toBe('invoice.cancelled')
        ->subject_type->toBe(Invoice::class)
        ->subject_id->toBe('10')
        ->and(json_encode($event))->not->toContain('Jane');
});

it('records a business action without subject', function (): void {
    Analytics::action('report.exported');

    expect($this->queuedEvents()[0])
        ->name->toBe('report.exported')
        ->subject_type->toBeNull()
        ->subject_id->toBeNull()
        ->properties->toBeNull();
});

it('records the properties of an action when they are valid', function (): void {
    Analytics::action('report.exported', null, [
        'format' => 'xlsx',
        'report' => 'financial.cash_flow-v2',
        'rows' => 1_000_000,
        'balance' => -1_000_000,
        'filtered' => false,
    ]);

    expect($this->queuedEvents()[0]['properties'])->toBe([
        'format' => 'xlsx',
        'report' => 'financial.cash_flow-v2',
        'rows' => 1_000_000,
        'balance' => -1_000_000,
        'filtered' => false,
    ]);
});

it('records the action without properties and warns when they are invalid', function (array $properties): void {
    Log::spy();

    Analytics::action('report.exported', null, $properties);

    expect($this->queuedEvents())->toHaveCount(1)
        ->and($this->queuedEvents()[0]['properties'])->toBeNull();
    Log::shouldHaveReceived('warning')
        ->with('server-analytics: action properties dropped', ['name' => 'report.exported'])
        ->once();
})->with([
    'cpf as value' => [['document' => '123.456.789-00']],
    'email as value' => [['contact' => 'jane@example.com']],
    'url as value' => [['link' => 'https://example.com/invoices/1']],
    'uppercase value' => [['status' => 'Paid']],
    'nested array' => [['filters' => ['status' => 'paid']]],
    'float value' => [['ratio' => 0.5]],
    'integer above the limit' => [['rows' => 1_000_001]],
    'integer below the limit' => [['rows' => -1_000_001]],
    'null value' => [['status' => null]],
    'eleven keys' => [array_fill_keys(range('a', 'k'), true)],
    'list instead of map' => [['paid', 'late']],
    'uppercase key' => [['Status' => 'paid']],
    'forbidden key' => [['email' => 'redacted']],
    'forbidden key as a segment' => [['customer_name' => 'jane']],
    'over 512 bytes' => [array_combine(
        array_map(fn (int $index): string => "property_{$index}", range(1, 10)),
        array_fill(0, 10, str_repeat('a', 40)),
    )],
]);

it('never lets an invalid property reach the business flow as an exception', function (): void {
    Analytics::action('report.exported', null, ['broken' => fopen('php://memory', 'r')]);

    expect($this->queuedEvents()[0]['properties'])->toBeNull();
});
