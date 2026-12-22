<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Contracts;

interface EventReceiver
{
    /** @param  array<string, mixed>  $event */
    public function handle(string $system, array $event): void;
}
