<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Listeners;

use Gabrieldav1108\ServerAnalytics\ExceptionOrigin;
use Gabrieldav1108\ServerAnalytics\Jobs\StoreExceptionJob;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use Throwable;
use WeakMap;

class RecordException
{
    public const MAX_MESSAGE_LENGTH = 5000;

    public const MAX_TRACE_LINES = 20;

    public const MAX_PATH_LENGTH = 255;

    private const MAX_PREVIOUS = 5;

    private const NOT_APPLICATION_CODE = ['vendor/', 'public/index.php', 'artisan'];

    /** @var WeakMap<Throwable, true> */
    private WeakMap $recorded;

    private bool $recording = false;

    public function __construct(private readonly ExceptionOrigin $origin)
    {
        $this->recorded = new WeakMap;
    }

    public function requestHandled(RequestHandled $event): void
    {
        $exception = $event->response->exception ?? null;

        if ($exception instanceof Throwable) {
            $this->record($exception);
        }
    }

    public function messageLogged(MessageLogged $event): void
    {
        foreach ($event->context as $value) {
            if ($value instanceof Throwable) {
                $this->record($value);
            }
        }
    }

    public function jobFailed(JobExceptionOccurred $event): void
    {
        $this->record($event->exception);
    }

    public function scheduledTaskFailed(ScheduledTaskFailed $event): void
    {
        $this->record($event->exception);
    }

    public function record(Throwable $exception): void
    {
        if ($this->recording || ! ServerAnalytics::recordsExceptions() || $this->wasRecorded($exception) || $this->origin->isStoringException()) {
            return;
        }

        $this->recording = true;
        $this->markAsRecorded($exception);

        try {
            $this->dispatch($exception);
        } catch (Throwable $failure) {
            Log::warning('server-analytics: exception dropped', ['class' => $exception::class, 'error' => $failure->getMessage()]);
        } finally {
            $this->recording = false;
        }
    }

    private function wasRecorded(Throwable $exception): bool
    {
        if (isset($this->recorded[$exception])) {
            return true;
        }

        $previous = $exception->getPrevious();

        return $exception instanceof ViewException && $previous !== null && $this->wasRecorded($previous);
    }

    private function markAsRecorded(Throwable $exception): void
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $this->recorded[$current] = true;
        }
    }

    private function dispatch(Throwable $exception): void
    {
        $system = (string) config('server-analytics.queue.system');
        $class = $this->className($exception);
        $trace = $this->trace($exception);
        $location = $this->applicationFrame($trace) ?? $trace[0];

        $allowed = RateLimiter::attempt(
            'server-analytics:exception:'.sha1(implode('|', [$system, $class, $location['file'], $location['line']])),
            (int) config('server-analytics.exceptions.per_minute'),
            static fn (): bool => true,
        );

        if (! $allowed) {
            return;
        }

        $actor = ServerAnalytics::currentActor();

        StoreExceptionJob::dispatch($system, [
            'exception_id' => (string) Str::uuid7(),
            'class' => $class,
            'message' => $this->message($exception),
            'file' => $location['file'],
            'line' => $location['line'],
            'trace' => array_map(
                static fn (array $frame): string => "{$frame['file']}:{$frame['line']}",
                array_slice($trace, 0, self::MAX_TRACE_LINES),
            ),
            ...$this->origin->describe($exception),
            'tenant' => $actor->tenant,
            'user_id' => $actor->userId,
            'occurred_at' => now()->format('Y-m-d\TH:i:s.vP'),
        ])
            ->onConnection(config('server-analytics.queue.connection'))
            ->onQueue(config('server-analytics.queue.name'))
            ->beforeCommit();
    }

    private function message(Throwable $exception): string
    {
        $messages = [$exception->getMessage()];
        $previous = $exception->getPrevious();

        for ($depth = 0; $previous !== null && $depth < self::MAX_PREVIOUS; $depth++) {
            if (! str_contains($messages[0], $previous->getMessage())) {
                $messages[] = "{$this->className($previous)}: {$previous->getMessage()}";
            }

            $previous = $previous->getPrevious();
        }

        return mb_substr(mb_scrub(implode("\n\n", $messages)), 0, self::MAX_MESSAGE_LENGTH);
    }

    /** @return non-empty-list<array{file: string, line: int}> */
    private function trace(Throwable $exception): array
    {
        $trace = [['file' => $this->relativePath($exception->getFile()), 'line' => $exception->getLine()]];

        foreach ($exception->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $trace[] = ['file' => $this->relativePath($frame['file']), 'line' => $frame['line']];
            }
        }

        return $trace;
    }

    /**
     * @param  non-empty-list<array{file: string, line: int}>  $trace
     * @return array{file: string, line: int}|null
     */
    private function applicationFrame(array $trace): ?array
    {
        foreach ($trace as $frame) {
            if (! Str::startsWith($frame['file'], self::NOT_APPLICATION_CODE)) {
                return $frame;
            }
        }

        return null;
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $basePath = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        return mb_substr(mb_scrub(Str::after($path, $basePath)), -self::MAX_PATH_LENGTH);
    }

    private function className(Throwable $exception): string
    {
        return mb_substr(Str::before($exception::class, "\0"), 0, 255);
    }
}
