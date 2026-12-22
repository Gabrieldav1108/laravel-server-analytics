<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\Enums\EventType;
use Gabrieldav1108\ServerAnalytics\Recorder;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\ForgivingForm;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\InvoiceForm;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire\QuietPanel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;

beforeEach(function (): void {
    Livewire::component('invoice-form', InvoiceForm::class);
    Livewire::component('forgiving-form', ForgivingForm::class);
    Livewire::component('quiet-panel', QuietPanel::class);
});

function uiActions(array $events): array
{
    return array_values(array_filter($events, fn (array $event): bool => $event['type'] === EventType::UiAction->value));
}

function callFromScreen(string $method, array $metadata = []): array
{
    return ['method' => $method, 'params' => [], 'path' => '', 'metadata' => $metadata];
}

function runsLivewire3(): bool
{
    return version_compare((string) InstalledVersions::getVersion('livewire/livewire'), '4.0', '<');
}

it('records a method called from the screen as a ui.action', function (): void {
    ServerAnalytics::resolveActorUsing(fn (): Actor => new Actor(tenant: 'ACME', userId: '42', plan: 'pro'));

    Livewire::test('invoice-form')->call('save')->assertReturned('saved')->assertSet('saves', 1);

    $events = uiActions($this->queuedEvents());

    expect($events)->toHaveCount(1)
        ->and($events[0])
        ->type->toBe('ui.action')
        ->name->toBe('invoice-form/save')
        ->http_status->toBe(200)
        ->tenant->toBe('ACME')
        ->user_id->toBe('42')
        ->plan->toBe('pro')
        ->event_id->toBeUuid()
        ->and($events[0])->not->toHaveKeys(['subject_type', 'subject_id', 'properties']);
});

it('records every call of a request', function (): void {
    Livewire::test('invoice-form')->update(calls: [callFromScreen('save'), callFromScreen('save')]);

    expect(uiActions($this->queuedEvents()))->toHaveCount(2);
});

it('turns the namespace separator of the component name into a dot', function (): void {
    Livewire::addNamespace('admin', classNamespace: 'Gabrieldav1108\\ServerAnalytics\\Tests\\Support\\Livewire');

    Livewire::test('admin::invoice-form')->call('save');

    expect(uiActions($this->queuedEvents())[0]['name'])->toBe('admin.invoice-form/save');
})->skip(fn (): bool => runsLivewire3(), 'Component namespaces came with Livewire 4.');

it('drops the action and warns when the name does not fit the endpoint pattern', function (): void {
    Log::spy();
    $longNamedForm = new class extends Component
    {
        public int $saves = 0;

        public function save(): void
        {
            $this->saves++;
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };
    Livewire::component(str_repeat('a', 150), $longNamedForm::class);

    Livewire::test(str_repeat('a', 150))->call('save')->assertSet('saves', 1);

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
    Log::shouldHaveReceived('warning')->with('server-analytics: livewire action dropped')->once();
});

it('records a failed validation as 422 once', function (): void {
    Livewire::test('invoice-form')->call('validateDocument')->assertHasErrors('document');

    $events = uiActions($this->queuedEvents());

    expect($events)->toHaveCount(1)
        ->and($events[0]['name'])->toBe('invoice-form/validateDocument')
        ->and($events[0]['http_status'])->toBe(422);
});

it('records the status of an exception answered as an http error', function (string $method, int $status): void {
    try {
        Livewire::test('invoice-form')->call($method)->assertStatus($status);
    } catch (ModelNotFoundException $exception) {
        expect(runsLivewire3())->toBeTrue();
    }

    $events = uiActions($this->queuedEvents());

    expect($events)->toHaveCount(1)
        ->and($events[0]['http_status'])->toBe($status);
})->with([
    'http exception' => ['forbidden', 403],
    'authorization' => ['unauthorized', 403],
    'model not found' => ['missing', 404],
]);

it('records any other exception as 500 and lets it through', function (): void {
    expect(fn () => Livewire::test('invoice-form')->call('crash'))->toThrow(RuntimeException::class, 'database is down');

    $events = uiActions($this->queuedEvents());

    expect($events)->toHaveCount(1)
        ->and($events[0]['http_status'])->toBe(500);
});

it('records once an exception that the component handles itself', function (): void {
    Livewire::test('forgiving-form')->call('crash');

    $events = uiActions($this->queuedEvents());

    expect($events)->toHaveCount(1)
        ->and($events[0]['name'])->toBe('forgiving-form/crash')
        ->and($events[0]['http_status'])->toBe(500);
});

it('does not record magic, internal or polled calls', function (array $call): void {
    if (runsLivewire3() && $call['method'] !== '__dispatch') {
        $this->markTestSkipped('Livewire 3 does not send magic calls or the poll mark to the server.');
    }

    Livewire::test('invoice-form')->update(calls: [$call]);

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
})->with([
    'refresh' => [callFromScreen('$refresh')],
    'commit' => [callFromScreen('$commit')],
    'set' => [['method' => '$set', 'params' => ['document', 'x'], 'path' => '']],
    'event listener' => [['method' => '__dispatch', 'params' => ['invoice-saved', []], 'path' => '']],
    'poll' => [callFromScreen('save', ['type' => 'poll'])],
]);

it('records a polled method on livewire 3 unless it is marked as not recorded', function (): void {
    Livewire::test('invoice-form')->call('save')->call('heartbeat');

    expect(array_column(uiActions($this->queuedEvents()), 'name'))->toBe(['invoice-form/save']);
})->skip(fn (): bool => ! runsLivewire3(), 'Livewire 4 tells polled calls apart.');

it('does not record an event dispatched to the component', function (): void {
    Livewire::test('invoice-form')->dispatch('invoice-saved');

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
});

it('does not record a field update', function (): void {
    Livewire::test('invoice-form')->set('document', '12345678909');

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
});

it('does not record methods or components marked as not recorded', function (): void {
    Livewire::test('invoice-form')->call('heartbeat');
    Livewire::test('quiet-panel')->call('save');

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
});

it('does not record names matched by the ignore list', function (): void {
    config()->set('server-analytics.livewire_actions.ignore', ['invoice-form/*']);

    Livewire::test('invoice-form')->call('save');
    Livewire::test('forgiving-form')->call('crash');

    expect(array_column(uiActions($this->queuedEvents()), 'name'))->toBe(['forgiving-form/crash']);
});

it('does not record the internal calls of a file upload', function (): void {
    Livewire::test('invoice-form')->call('_startUpload');

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
});

it('does not record a method the component does not expose', function (string $method, string $exception): void {
    expect(fn () => Livewire::test('invoice-form')->call($method))->toThrow($exception);

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
})->with([
    'unknown method' => ['deleteEverything', MethodNotFoundException::class],
    'magic resolved in the browser' => ['$toggle', MethodNotFoundException::class],
    'lifecycle hook' => ['mount', Exception::class],
]);

it('records nothing when livewire actions are turned off', function (): void {
    config()->set('server-analytics.livewire_actions.enabled', false);

    Livewire::test('invoice-form')->call('save')->assertSet('saves', 1);

    expect(uiActions($this->queuedEvents()))->toBeEmpty();
});

it('records nothing when the package is turned off', function (): void {
    config()->set('server-analytics.token', null);

    Livewire::test('invoice-form')->call('save')->assertSet('saves', 1);

    expect($this->queuedEvents())->toBeEmpty();
});

it('runs the method when the queue is unavailable', function (): void {
    Log::spy();
    $this->redis->failing = true;

    Livewire::test('invoice-form')->call('save')->assertReturned('saved')->assertSet('saves', 1);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => $message === 'server-analytics: event dropped')->once();
});

it('records the action without actor when the resolver throws', function (): void {
    ServerAnalytics::resolveActorUsing(fn (): Actor => throw new RuntimeException('session expired'));

    Livewire::test('invoice-form')->call('save')->assertSet('saves', 1);

    expect(uiActions($this->queuedEvents())[0])
        ->tenant->toBeNull()
        ->user_id->toBeNull();
});

it('runs the method and warns when recording fails', function (): void {
    Log::spy();
    $this->app->instance(Recorder::class, new class extends Recorder
    {
        public function __construct() {}

        public function record(EventType $type, string $name, Actor $actor, array $attributes = []): void
        {
            throw new LogicException('recorder bug');
        }
    });

    Livewire::test('invoice-form')->call('save')->assertReturned('saved')->assertSet('saves', 1);
    expect(fn () => Livewire::test('invoice-form')->call('crash'))->toThrow(RuntimeException::class, 'database is down');

    Log::shouldHaveReceived('warning')
        ->with('server-analytics: livewire action dropped', ['error' => 'recorder bug'])
        ->twice();
});

it('never sends the parameters of the method', function (): void {
    Livewire::test('invoice-form')->call('saveDocument', '12345678909', 'fulano@x.com');

    $event = uiActions($this->queuedEvents())[0];

    expect($event['name'])->toBe('invoice-form/saveDocument')
        ->and(json_encode($event))->not->toContain('12345678909')->not->toContain('fulano');
});
