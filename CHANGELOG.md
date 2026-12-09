# Changelog

All notable changes to this project are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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

[0.2.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.2.0
[0.1.1]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.1.1
[0.1.0]: https://github.com/Gabrieldav1108/laravel-server-analytics/releases/tag/v0.1.0
