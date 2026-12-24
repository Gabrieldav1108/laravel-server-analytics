# Changelog

All notable changes to this project are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.7.0] - 2026-12-24

### Added

- The `queue` delivery creates its own queue and Redis connections, from the
  `REDIS_*` variables or from `SERVER_ANALYTICS_REDIS_*`. Connections that
  already exist are kept.
- `tenant_session_key` option, to read the tenant from the session without a
  resolver.
- `StoresExceptions` contract, for the jobs of the application that stores the
  exceptions: their failures are not sent.

### Changed

- `config/server-analytics.php` may hold only the options that differ. Missing
  options inside a group, such as `exceptions.per_minute`, now use the default.
  Lists are still replaced as a whole.
- `queue.connection` defaults to `analytics`.

### Upgrade notes

- An application with the `queue` delivery and a system, but no connection, was
  off. It now sends.

## [0.6.0] - 2026-12-23

### Changed

- Exception recording also sends the exceptions Laravel does not report
  (validation, 401, 403, 404, 419, `$dontReport`), those caught and logged with
  the exception in the context, those handled inside a Livewire component, and
  those with their own `report()` method. Each one is still sent once.

### Upgrade notes

- With `SERVER_ANALYTICS_EXCEPTIONS=true`, expect many more exceptions.

## [0.5.0] - 2026-12-23

### Added

- Exception recording: every exception Laravel reports is sent as a
  `StoreExceptionJob`, with its message, trace (files and lines only) and the
  route, Livewire component, command or job where it happened. Off by default,
  turned on with `SERVER_ANALYTICS_EXCEPTIONS=true`, and only with the `queue`
  delivery. Messages are not masked.
- `ExceptionReceiver` contract, bound by the application that stores the
  exceptions.

### Upgrade notes

- **Update the application that stores first.** Without the job class and a
  bound `ExceptionReceiver`, its worker fails these jobs.

## [0.4.0] - 2026-12-22

### Added

- `delivery` option. `queue` dispatches one `StoreEventJob` per event, for
  another application to work, with no endpoint, token or scheduled command.
  `http` stays the default.
- `EventReceiver` contract, bound by the application that stores the events.
- Livewire 3.7+ support. Livewire 3 does not tell `wire:poll` apart: mark
  polled methods with `#[NotRecorded]`.

### Fixed

- An event that cannot be encoded as JSON is dropped with a warning, instead of
  queueing an empty item that blocked every later flush.

## [0.3.0] - 2026-12-22

### Added

- Livewire 4 integration: every method called from a screen is recorded as a
  `ui.action` event named `{component}/{method}`, with the result in
  `http_status` (200, 422 for a failed validation, or the status of the
  exception). Parameters are never recorded. Turn it off with
  `SERVER_ANALYTICS_LIVEWIRE_ACTIONS=false`, or skip names with
  `livewire_actions.ignore` and the `#[NotRecorded]` attribute.
- `Recorder::NAME_PATTERN`, the pattern of the event name, for endpoints to
  reuse.

### Changed

- Conflicts with Livewire below 4.0. Livewire remains optional.

### Upgrade notes

- **Update the endpoint first.** An endpoint that does not know `ui.action`
  rejects these events, and rejected events are not sent again.
- The number of events grows with the clicks. Turn it on one application at a
  time and measure.

## [0.2.0] - 2026-12-09

### Added

- Active time per screen: the `<x-server-analytics::screen />` component and
  `resources/js/screen-time.js` measure the time with the tab visible and an
  interaction in the last 60 seconds, and send it once per visit to a
  stateless route (`screen_time.path`, default `_sa/screen-time`). It is
  recorded as a `page.active` event with `active_ms`.
- `Actor::$plan`, sent as `plan` on every event. An invalid plan is sent as
  `null`, with a warning in the log.
- `Analytics::action($name, $subject, $properties)`: up to 10 properties with
  slug, bounded integer or boolean values. Invalid properties are dropped,
  with a warning, and the action is still recorded.
- `server-analytics:flush` logs how many events the endpoint rejected, by
  reason.

### Changed

- Events carry `plan`, and actions carry `properties`. An endpoint built for
  0.1.x rejects `page.active` events: update the endpoint first.
- Requires `illuminate/view` and `illuminate/encryption`.

## [0.1.1] - 2026-11-17

### Fixed

- Logout no longer throws a `TypeError` when the guard has no user, which
  happens when `Auth::logout()` runs on a request the guard never
  authenticated. The event is recorded with the current actor.

## [0.1.0] - 2026-11-16

### Added

- Page view recording through the `RecordPageView` middleware, prepended to
  the `web` group: route pattern, HTTP status and response time.
- Login, logout and failed login recording from Laravel's authentication
  events.
- `Analytics::action()` for business actions, with the model type and key.
- `ServerAnalytics::resolveActorUsing()` to tag events with tenant and user.
- Redis queue and the `server-analytics:flush` command, scheduled every
  minute while the endpoint and the token are set.

[0.7.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.7.0
[0.6.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.6.0
[0.5.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.5.0
[0.4.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.4.0
[0.3.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.3.0
[0.2.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.2.0
[0.1.1]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.1.1
[0.1.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.1.0
