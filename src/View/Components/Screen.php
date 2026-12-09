<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\View\Components;

use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\ScreenToken;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Screen extends Component
{
    private readonly ?string $screen;

    private readonly Actor $actor;

    public function __construct(private readonly ScreenToken $screenToken)
    {
        $this->screen = request()->route()?->uri();
        $this->actor = ServerAnalytics::currentActor();
    }

    public function shouldRender(): bool
    {
        return ServerAnalytics::enabled() && $this->screen !== null && $this->actor->userId !== null;
    }

    public function render(): View
    {
        return view('server-analytics::components.screen', [
            'endpoint' => route('server-analytics.screen-time'),
            'token' => $this->screenToken->issue((string) $this->screen, $this->actor, ServerAnalytics::sessionHash()),
        ]);
    }
}
