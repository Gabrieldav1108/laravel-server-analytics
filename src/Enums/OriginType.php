<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Enums;

enum OriginType: string
{
    case Route = 'route';
    case Livewire = 'livewire';
    case Command = 'command';
    case Job = 'job';
}
