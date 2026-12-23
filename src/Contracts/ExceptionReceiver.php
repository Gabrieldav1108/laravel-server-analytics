<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Contracts;

interface ExceptionReceiver
{
    /** @param  array<string, mixed>  $exception */
    public function handle(string $system, array $exception): void;
}
