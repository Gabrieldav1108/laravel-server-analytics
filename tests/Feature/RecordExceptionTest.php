<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\Contracts\ExceptionReceiver;
use Gabrieldav1108\ServerAnalytics\ExceptionOrigin;
use Gabrieldav1108\ServerAnalytics\Jobs\StoreExceptionJob;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Gabrieldav1108\ServerAnalytics\ServerAnalyticsServiceProvider;
use Gabrieldav1108\ServerAnalytics\Tests\Support\FailingJob;
use Gabrieldav1108\ServerAnalytics\Tests\Support\FailingStorageJob;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ViewException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @return list<array<string, mixed>> */
function sentExceptions(): array
{
    return Queue::pushed(StoreExceptionJob::class)->map(fn (StoreExceptionJob $job): array => $job->exception)->values()->all();
}

beforeEach(function (): void {
    config()->set('server-analytics.delivery', 'queue');
    config()->set('server-analytics.endpoint', null);
    config()->set('server-analytics.token', null);
    config()->set('server-analytics.queue', ['system' => 'billing', 'connection' => 'analytics', 'name' => 'events']);
    config()->set('server-analytics.exceptions.enabled', true);
});

it('sends a reported exception to the queue with where it happened and who was using it', function (): void {
    Queue::fake();
    ServerAnalytics::resolveActorUsing(fn (): Actor => new Actor(tenant: 'ACME', userId: '42'));
    Route::middleware('web')->get('invoices/{invoice}', fn () => throw new RuntimeException('Invoice 123456 of ana@example.com is locked'));

    $this->get('invoices/9?token=secret')->assertInternalServerError();

    Queue::assertPushedOn('events', StoreExceptionJob::class, fn (StoreExceptionJob $job): bool => $job->connection === 'analytics' && $job->system === 'billing');
    $sent = sentExceptions();
    expect($sent)->toHaveCount(1)
        ->and($sent[0])->toMatchArray([
            'class' => RuntimeException::class,
            'message' => 'Invoice 123456 of ana@example.com is locked',
            'origin_type' => 'route',
            'origin' => 'invoices/{invoice}',
            'tenant' => 'ACME',
            'user_id' => '42',
        ])
        ->and($sent[0]['file'])->toEndWith('tests/Feature/RecordExceptionTest.php')
        ->and($sent[0]['trace'][0])->toBe("{$sent[0]['file']}:{$sent[0]['line']}")
        ->and(count($sent[0]['trace']))->toBeLessThanOrEqual(20)
        ->and(json_encode($sent[0]))->not->toContain('secret');
});

it('sends nothing unless it is on, with the queue delivery', function (array $config): void {
    Queue::fake();
    config()->set($config);

    report(new RuntimeException('boom'));

    Queue::assertNothingPushed();
})->with([
    'exceptions off' => [['server-analytics.exceptions.enabled' => false]],
    'package off' => [['server-analytics.enabled' => false]],
    'http delivery' => [['server-analytics.delivery' => 'http', 'server-analytics.endpoint' => 'https://analytics.test', 'server-analytics.token' => 'token']],
]);

it('is off by default', function (): void {
    expect((require __DIR__.'/../../config/server-analytics.php')['exceptions']['enabled'])->toBeFalse();
});

it('sends what Laravel does not report when it answers the request', function (Closure $exception, int $status): void {
    Queue::fake();
    Route::get('invoices/{invoice}', fn () => throw $exception());

    $this->getJson('invoices/9')->assertStatus($status);

    $sent = sentExceptions();
    expect($sent)->toHaveCount(1)
        ->and($sent[0])->toMatchArray(['class' => $exception()::class, 'origin_type' => 'route', 'origin' => 'invoices/{invoice}']);
})->with([
    'not found' => [fn (): Throwable => new NotFoundHttpException('Gone'), 404],
    'validation' => [fn (): Throwable => ValidationException::withMessages(['name' => 'required']), 422],
    'unauthenticated' => [fn (): Throwable => new AuthenticationException, 401],
    'forbidden' => [fn (): Throwable => new AuthorizationException, 403],
    'expired session' => [fn (): Throwable => new TokenMismatchException, 419],
]);

it('sends the request for a page that does not exist', function (): void {
    Queue::fake();

    $this->get('missing-page')->assertNotFound();

    expect(array_column(sentExceptions(), 'class'))->toBe([NotFoundHttpException::class]);
});

it('sends an exception that reports itself', function (): void {
    Queue::fake();
    Route::get('invoices', fn () => throw new class('boom') extends RuntimeException
    {
        public function report(): void {}
    });

    $this->get('invoices')->assertInternalServerError();

    expect(array_column(sentExceptions(), 'message'))->toBe(['boom']);
});

it('sends a caught exception that only went to the log', function (string $key): void {
    Queue::fake();

    try {
        throw new RuntimeException('boom');
    } catch (RuntimeException $exception) {
        Log::error('Could not load.', [$key => $exception]);
    }

    expect(array_column(sentExceptions(), 'message'))->toBe(['boom']);
})->with(['exception', 'error']);

it('ignores what goes to the log without an exception', function (): void {
    Queue::fake();

    Log::error('Could not load.', ['error' => 'boom']);

    Queue::assertNothingPushed();
});

it('sends what Laravel does not report from a job', function (): void {
    Queue::fake([StoreExceptionJob::class]);

    expect(fn () => dispatch_sync(new FailingJob(NotFoundHttpException::class)))->toThrow(NotFoundHttpException::class);

    $sent = sentExceptions();
    expect($sent)->toHaveCount(1)
        ->and($sent[0])->toMatchArray(['class' => NotFoundHttpException::class, 'origin_type' => 'job', 'origin' => FailingJob::class]);
});

it('counts once an exception wrapped by the view that rendered it', function (): void {
    Queue::fake();
    $exception = new RuntimeException('boom');

    Log::error('Could not render.', ['exception' => $exception]);
    report(new ViewException('boom (View: invoices)', 0, 1, __FILE__, __LINE__, $exception));

    expect(sentExceptions())->toHaveCount(1);
});

it('counts once an exception that the application maps to another', function (): void {
    Queue::fake();
    app(ExceptionHandler::class)->map(LogicException::class, fn (LogicException $exception): RuntimeException => new RuntimeException('mapped', 0, $exception));
    Route::get('invoices', fn () => throw new LogicException('original'));

    $this->get('invoices')->assertInternalServerError();

    expect(sentExceptions())->toHaveCount(1);
});

it('keeps the callbacks and the log of the application working', function (): void {
    Queue::fake();
    Log::spy();
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $exception) use (&$reported): void {
        $reported[] = $exception->getMessage();
    });

    report(new RuntimeException('boom'));

    expect($reported)->toBe(['boom'])->and(sentExceptions())->toHaveCount(1);
    Log::shouldHaveReceived('error')->once();
});

it('sends the SQL with its values and groups the failure by the line of the application', function (): void {
    Queue::fake();
    config()->set('database.default', 'testing');
    app()->setBasePath(dirname(__DIR__, 2));

    try {
        DB::select('select * from missing_table where document = ?', ['12345678900']);
    } catch (QueryException $exception) {
        report($exception);
    }

    $sent = sentExceptions()[0];
    expect($sent['message'])->toContain('12345678900')
        ->and($sent['file'])->toBe('tests/Feature/RecordExceptionTest.php')
        ->and($sent['trace'][0])->toStartWith('vendor/laravel/framework/src/Illuminate/Database/Connection.php:');
});

it('adds the message of the exceptions that caused it', function (): void {
    Queue::fake();

    report(new RuntimeException('Could not save.', 0, new LogicException('Disk is full')));

    expect(sentExceptions()[0]['message'])->toBe("Could not save.\n\nLogicException: Disk is full");
});

it('sends long, binary and anonymous class exceptions safely', function (): void {
    Queue::fake();

    report(new class("\xB1".str_repeat('a', 6000)) extends RuntimeException {});

    $sent = sentExceptions()[0];
    expect(mb_strlen($sent['message']))->toBe(5000)
        ->and($sent['class'])->toBe('RuntimeException@anonymous')
        ->and(json_encode($sent))->toBeString();
});

it('counts the same exception object once', function (): void {
    Queue::fake();
    $exception = new RuntimeException('boom');

    report($exception);
    report($exception);

    expect(sentExceptions())->toHaveCount(1);
});

it('sends the same error at most 30 times a minute, without holding back the others', function (): void {
    Queue::fake();

    foreach (range(1, 40) as $attempt) {
        report(new RuntimeException("boom {$attempt}"));
    }

    report(new RuntimeException('another line'));
    expect(sentExceptions())->toHaveCount(31);

    $this->travel(61)->seconds();
    report(new RuntimeException('another line'));
    expect(sentExceptions())->toHaveCount(32);
});

it('answers the request and only warns when the queue is down', function (): void {
    Log::spy();
    config()->set('queue.connections.analytics', ['driver' => 'redis', 'connection' => 'analytics', 'queue' => 'events']);
    config()->set('database.redis.analytics', ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.2]);
    Route::get('invoices', fn () => throw new RuntimeException('boom'));

    $this->get('invoices')->assertInternalServerError();

    Log::shouldHaveReceived('warning')->with('server-analytics: exception dropped', Mockery::type('array'))->once();
});

it('does not loop when identifying the actor also reports an exception', function (): void {
    Queue::fake();
    ServerAnalytics::resolveActorUsing(function (): Actor {
        report(new RuntimeException('no tenant'));

        return Actor::anonymous();
    });

    report(new RuntimeException('boom'));

    expect(array_column(sentExceptions(), 'message'))->toBe(['boom']);
});

it('names the job that failed', function (): void {
    Queue::fake([StoreExceptionJob::class]);

    try {
        dispatch_sync(new FailingJob);
    } catch (RuntimeException $exception) {
        report($exception);
    }

    expect(sentExceptions()[0])->toMatchArray(['origin_type' => 'job', 'origin' => FailingJob::class, 'user_id' => null]);
});

it('names the command that was running, until it finishes', function (): void {
    Queue::fake();
    event(new CommandStarting('invoices:send', new ArrayInput([]), new NullOutput));
    report(new RuntimeException('during'));
    event(new CommandFinished('invoices:send', new ArrayInput([]), new NullOutput, 1));
    report(new RuntimeException('after'));

    expect(array_column(sentExceptions(), 'origin'))->toBe(['invoices:send', null]);
});

it('does not send the failure of storing an exception', function (): void {
    config()->set('queue.connections.analytics', ['driver' => 'sync']);
    $receiver = new class implements ExceptionReceiver
    {
        public int $calls = 0;

        public function handle(string $system, array $exception): void
        {
            $this->calls++;
            $failure = new RuntimeException('database is down');
            report($failure);

            throw $failure;
        }
    };
    app()->instance(ExceptionReceiver::class, $receiver);

    report(new RuntimeException('boom'));

    expect($receiver->calls)->toBe(1)
        ->and(app(ExceptionOrigin::class)->isStoringException())->toBeTrue();
});

it('hands the exception to the receiver bound by the application that stores it', function (): void {
    config()->set('queue.connections.analytics', ['driver' => 'sync']);
    $receiver = new class implements ExceptionReceiver
    {
        /** @var list<array{string, mixed}> */
        public array $received = [];

        public function handle(string $system, array $exception): void
        {
            $this->received[] = [$system, $exception['message']];
        }
    };
    app()->instance(ExceptionReceiver::class, $receiver);

    report(new RuntimeException('boom'));

    expect($receiver->received)->toBe([['billing', 'boom']]);
});

it('registers once even when the handler was resolved before the package booted', function (): void {
    Queue::fake();
    app()->register(ServerAnalyticsServiceProvider::class, force: true);

    report(new RuntimeException('boom'));

    expect(sentExceptions())->toHaveCount(1);
});

it('does not send the failure of a job of the application that stores the exceptions', function (): void {
    Queue::fake([StoreExceptionJob::class]);

    expect(fn () => FailingStorageJob::dispatchSync())->toThrow(RuntimeException::class);

    expect(sentExceptions())->toBeEmpty();
});
