<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Listeners;

use Closure;
use Gabrieldav1108\ServerAnalytics\Attributes\NotRecorded;
use Gabrieldav1108\ServerAnalytics\Enums\EventType;
use Gabrieldav1108\ServerAnalytics\Recorder;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Form;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use WeakMap;

class RecordLivewireAction
{
    private const DROPPED_MESSAGE = 'server-analytics: livewire action dropped';

    private const INTERNAL_METHOD_PREFIXES = ['$', '__'];

    /** @var WeakMap<object, string> */
    private WeakMap $pendingNames;

    /** @var array<string, bool> */
    private array $recordableMethods = [];

    public function __construct(private readonly Recorder $recorder)
    {
        $this->pendingNames = new WeakMap;
    }

    /** @param  array<string, mixed>  $metadata */
    public function call(Component $component, string $method, array $metadata): ?Closure
    {
        try {
            unset($this->pendingNames[$component]);

            $name = $this->nameToRecord($component, $method, $metadata);

            if ($name === null) {
                return null;
            }

            $this->pendingNames[$component] = $name;
        } catch (Throwable $exception) {
            $this->warnFailure($exception);

            return null;
        }

        return function () use ($component): void {
            $this->recordPending($component, 200);
        };
    }

    public function exception(object $target, Throwable $exception): void
    {
        $this->recordPending($target, $this->statusOf($exception));
    }

    private function recordPending(object $target, int $status): void
    {
        try {
            $component = $target instanceof Form ? $target->getComponent() : $target;
            $name = $this->pendingNames[$component] ?? null;

            if ($name === null) {
                return;
            }

            unset($this->pendingNames[$component]);

            $this->recorder->record(EventType::UiAction, $name, ServerAnalytics::currentActor(), ['http_status' => $status]);
        } catch (Throwable $exception) {
            $this->warnFailure($exception);
        }
    }

    /** @param  array<string, mixed>  $metadata */
    private function nameToRecord(Component $component, string $method, array $metadata): ?string
    {
        if (! ServerAnalytics::enabled() || ! config('server-analytics.livewire_actions.enabled')) {
            return null;
        }

        if (($metadata['type'] ?? null) === 'poll' || ! $this->isRecordable($component, $method)) {
            return null;
        }

        $name = str_replace('::', '.', $component->getName()).'/'.$method;

        if (Str::is((array) config('server-analytics.livewire_actions.ignore'), $name)) {
            return null;
        }

        if (preg_match(Recorder::NAME_PATTERN, $name) !== 1) {
            Log::warning(self::DROPPED_MESSAGE);

            return null;
        }

        return $name;
    }

    private function isRecordable(Component $component, string $method): bool
    {
        if (Str::startsWith($method, self::INTERNAL_METHOD_PREFIXES) || ! method_exists($component, $method)) {
            return false;
        }

        return $this->recordableMethods[$component::class.'::'.$method] ??=
            (new ReflectionClass($component))->getAttributes(NotRecorded::class) === []
            && (new ReflectionMethod($component, $method))->getAttributes(NotRecorded::class) === [];
    }

    private function statusOf(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof AuthorizationException => 403,
            $exception instanceof ModelNotFoundException => 404,
            default => 500,
        };
    }

    private function warnFailure(Throwable $exception): void
    {
        Log::warning(self::DROPPED_MESSAGE, ['error' => $exception->getMessage()]);
    }
}
