<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics;

use Gabrieldav1108\ServerAnalytics\Enums\EventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class Recorder
{
    public const NAME_PATTERN = '/^[A-Za-z0-9_.\-\/{}?]{1,150}$/';

    public const PLAN_PATTERN = '/^[A-Za-z0-9_\-]{1,30}$/';

    public function __construct(private readonly EventQueue $queue) {}

    /** @param  array<array-key, mixed>  $properties */
    public function action(string $name, ?Model $subject = null, array $properties = []): void
    {
        $this->record(EventType::Action, $name, ServerAnalytics::currentActor(), [
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => ServerAnalytics::stringOrNull($subject?->getKey()),
            'properties' => $this->validProperties($name, $properties),
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    public function record(EventType $type, string $name, Actor $actor, array $attributes = []): void
    {
        if (! ServerAnalytics::enabled()) {
            return;
        }

        try {
            $this->queue->push([
                'event_id' => (string) Str::uuid7(),
                'type' => $type->value,
                'name' => $name,
                'tenant' => $actor->tenant,
                'user_id' => $actor->userId,
                'plan' => $this->validPlan($actor->plan),
                'occurred_at' => now()->format('Y-m-d\TH:i:s.vP'),
                'ip' => request()->ip(),
                'session_hash' => ServerAnalytics::sessionHash(),
                ...$attributes,
            ]);
        } catch (Throwable $exception) {
            Log::warning('server-analytics: event dropped', ['type' => $type->value, 'error' => $exception->getMessage()]);
        }
    }

    private function validPlan(?string $plan): ?string
    {
        if ($plan === null || preg_match(self::PLAN_PATTERN, $plan) === 1) {
            return $plan;
        }

        Log::warning('server-analytics: invalid plan dropped');

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $properties
     * @return array<string, string|int|bool>|null
     */
    private function validProperties(string $name, array $properties): ?array
    {
        if ($properties === []) {
            return null;
        }

        if (ActionProperties::areValid($properties)) {
            /** @var array<string, string|int|bool> $properties */
            return $properties;
        }

        Log::warning('server-analytics: action properties dropped', ['name' => $name]);

        return null;
    }
}
