<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Gabrieldav1108\ServerAnalytics\Contracts\StoresExceptions;
use Gabrieldav1108\ServerAnalytics\Enums\OriginType;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Livewire\Component;
use Livewire\Form;
use Livewire\LivewireManager;
use Throwable;
use WeakMap;

class ExceptionOrigin
{
    /** @var list<string> */
    private array $jobs = [];

    /** @var list<string> */
    private array $commands = [];

    /** @var WeakMap<Throwable, string> */
    private WeakMap $components;

    public function __construct()
    {
        $this->components = new WeakMap;
    }

    public function jobStarting(JobProcessing $event): void
    {
        $this->jobs[] = $this->jobName($event->job);
    }

    public function jobFinished(JobProcessed $event): void
    {
        array_pop($this->jobs);
    }

    public function forgetJobs(): void
    {
        $this->jobs = [];
    }

    public function commandStarting(CommandStarting $event): void
    {
        $this->commands[] = (string) $event->command;
    }

    public function commandFinished(CommandFinished $event): void
    {
        array_pop($this->commands);
    }

    public function livewireFailed(object $target, Throwable $exception): void
    {
        $component = $target instanceof Form ? $target->getComponent() : $target;

        if ($component instanceof Component) {
            $this->components[$exception] ??= $component->getName();
        }
    }

    public function isStoringException(): bool
    {
        foreach ($this->jobs as $job) {
            if (is_a($job, StoresExceptions::class, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{origin_type: string|null, origin: string|null} */
    public function describe(Throwable $exception): array
    {
        [$type, $name] = match (true) {
            $this->jobs !== [] => [OriginType::Job, end($this->jobs)],
            ($component = $this->componentOf($exception)) !== null => [OriginType::Livewire, $component],
            $this->commands !== [] => [OriginType::Command, end($this->commands)],
            ($route = request()->route()?->uri()) !== null => [OriginType::Route, $route],
            default => [null, null],
        };

        return ['origin_type' => $type?->value, 'origin' => $name === null ? null : mb_substr(mb_scrub($name), 0, 255)];
    }

    private function componentOf(Throwable $exception): ?string
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (isset($this->components[$current])) {
                return $this->components[$current];
            }
        }

        if (! class_exists(LivewireManager::class) || ! app()->bound(LivewireManager::class)) {
            return null;
        }

        $component = app(LivewireManager::class)->current();

        return $component instanceof Component ? $component->getName() : null;
    }

    private function jobName(Job $job): string
    {
        return $job->resolveName();
    }
}
