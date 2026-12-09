const SCREEN_SELECTOR = '[data-server-analytics-screen]';
const IDLE_LIMIT_MS = 60_000;
const MIN_ACTIVE_MS = 1_000;
const MAX_ACTIVE_MS = 43_200_000;
const INTERACTION_EVENTS = ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart', 'scroll'];

function startScreenTime() {
    let visit = null;
    let pageVisible = document.visibilityState === 'visible';

    function accumulate(now) {
        if (visit === null) {
            return;
        }

        if (pageVisible) {
            const activeUntil = Math.min(now, visit.lastInteractionAt + IDLE_LIMIT_MS);

            if (activeUntil > visit.lastCountedAt) {
                visit.activeMs += activeUntil - visit.lastCountedAt;
            }
        }

        visit.lastCountedAt = now;
    }

    function beginVisit() {
        const screen = document.querySelector(SCREEN_SELECTOR);
        const now = Date.now();

        visit = screen === null ? null : {
            endpoint: screen.dataset.endpoint,
            token: screen.dataset.token,
            activeMs: 0,
            lastCountedAt: now,
            lastInteractionAt: now,
            sent: false,
        };
    }

    function sendVisit() {
        if (visit === null || visit.sent) {
            return;
        }

        accumulate(Date.now());
        visit.sent = true;

        const activeMs = Math.min(Math.round(visit.activeMs), MAX_ACTIVE_MS);

        if (activeMs < MIN_ACTIVE_MS) {
            return;
        }

        const body = new URLSearchParams({ token: visit.token, active_ms: String(activeMs) });

        if (typeof navigator.sendBeacon === 'function' && navigator.sendBeacon(visit.endpoint, body)) {
            return;
        }

        fetch(visit.endpoint, { method: 'POST', body, keepalive: true, credentials: 'omit' }).catch(() => {});
    }

    function registerInteraction() {
        if (visit === null) {
            return;
        }

        const now = Date.now();

        accumulate(now);
        visit.lastInteractionAt = now;
    }

    INTERACTION_EVENTS.forEach((eventName) => {
        document.addEventListener(eventName, registerInteraction, { capture: true, passive: true });
    });

    document.addEventListener('visibilitychange', () => {
        accumulate(Date.now());
        pageVisible = document.visibilityState === 'visible';
    });

    document.addEventListener('livewire:navigate', sendVisit);

    document.addEventListener('livewire:navigated', () => {
        const screen = document.querySelector(SCREEN_SELECTOR);

        if (visit === null || visit.sent || screen?.dataset.token !== visit.token) {
            beginVisit();
        }
    });

    window.addEventListener('pagehide', sendVisit);

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            beginVisit();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', beginVisit, { once: true });
    } else {
        beginVisit();
    }
}

if (typeof window !== 'undefined' && window.serverAnalyticsScreenTime !== true) {
    window.serverAnalyticsScreenTime = true;
    startScreenTime();
}
