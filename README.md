# Laravel Server Analytics

[![Latest Version on Packagist](https://img.shields.io/packagist/v/gabrieldav1108/laravel-server-analytics.svg?style=flat-square)](https://packagist.org/packages/gabrieldav1108/laravel-server-analytics)
[![Tests](https://img.shields.io/github/actions/workflow/status/Gabrieldav1108/laravel-server-analytics/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Gabrieldav1108/laravel-server-analytics/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/gabrieldav1108/laravel-server-analytics.svg?style=flat-square)](LICENSE)

**Know which screens your users open, for how long, who logs in and what they
do, without handing the data to a third party.**

Laravel Server Analytics records usage on the server: every page view, every
login, logout and failed login, and the business actions you name in your
code. Events wait in Redis and are sent every minute, in batches, to an
endpoint you own. Ad blockers do not affect it.

The only part that runs in the browser is optional: a small script that
measures the active time on each screen and posts it back to your own
application, never to a third party.

It collects and ships. Storing and charting the events is up to the endpoint,
which follows the [contract](#endpoint-contract) below.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Configuration](#configuration)
- [Endpoint contract](#endpoint-contract)
- [Privacy](#privacy)
- [Development](#development)
- [Changelog](#changelog)
- [License](#license)

## Features

- **Page views.** The route pattern (`invoices/{invoice}/edit`), the HTTP
  status and the response time of every full page request. The real URL and
  the query string are never recorded.
- **Sessions.** Login, logout and failed login, from Laravel's authentication
  events.
- **Business actions.** `Analytics::action('invoice.cancelled', $invoice)`
  records the action name and the model type and key, plus optional
  properties restricted to slugs, bounded integers and booleans.
- **Livewire actions.** With Livewire installed, every method called from a
  screen (`invoice-form/save`) and whether it worked, failed validation or
  broke. No code needed, and parameters are never recorded.
- **Active time.** Optional. How long each screen was used: tab visible and
  an interaction in the last 60 seconds.
- **Exceptions.** Optional. The exceptions of your application, reported or
  not, with where they happened, sent to the same place as the events.
- **Multi-tenant aware.** Tag every event with the current tenant, user and
  plan.
- **Never in the way.** Page views are recorded after the response is sent.
  If Redis is down, the event is dropped with a warning and the request goes
  on. If the endpoint is down, events wait in Redis and are retried the next
  minute.
- **Off by default.** Nothing is recorded until an endpoint and a token are
  set, or the [queue delivery](#delivering-through-a-queue) is
  chosen, so local and development environments stay quiet.

## Requirements

| Dependency | Version |
|---|---|
| PHP | 8.2 or higher |
| Laravel | 12.x or 13.x |
| Livewire | Optional. 3.7+ or 4.x to record Livewire actions |
| Redis | Any version supported by Laravel |
| Scheduler | `php artisan schedule:run` in the cron |

## Installation

Install the package with Composer:

```bash
composer require gabrieldav1108/laravel-server-analytics
```

Point it to your endpoint:

```env
SERVER_ANALYTICS_ENDPOINT=https://analytics.example.com/api/v1/events
SERVER_ANALYTICS_TOKEN=your-token
```

The service provider is auto-discovered. Out of the box it:

- prepends the `RecordPageView` middleware to the `web` middleware group;
- listens to the `Login`, `Logout` and `Failed` authentication events;
- records the methods called from Livewire screens, when Livewire is
  installed;
- schedules `server-analytics:flush` every minute, without overlapping, while
  the endpoint and the token are set.

Optionally, publish the configuration file:

```bash
php artisan vendor:publish --tag=server-analytics-config
```

## Usage

### Business actions

```php
use Gabrieldav1108\ServerAnalytics\Facades\Analytics;

Analytics::action('invoice.cancelled', $invoice);
Analytics::action('report.exported');
```

Only the action name and the model type and key are recorded, never its
attributes. Name actions as `entity.past_participle`.

Describe the action with up to 10 properties:

```php
Analytics::action('report.exported', null, ['format' => 'xlsx', 'rows' => 120, 'filtered' => true]);
```

| Rule | Limit |
|---|---|
| Keys | `^[a-z][a-z0-9_]{0,29}$`, and no `_` segment in `cpf, cnpj, email, nome, name, telefone, phone, url, ip, senha, password, token, documento, endereco` |
| Values | slug `^[a-z][a-z0-9_.\-]{0,39}$`, integer between -1,000,000 and 1,000,000, or boolean |
| Size | 512 bytes of JSON |

Invalid properties are dropped with a warning in the log, and the action is
recorded without them. Nothing is thrown to your code.

### Livewire actions

With Livewire installed, each method called from a screen is recorded as a
`ui.action` event, with no code in your components. The name is
`{component}/{method}`, with `::` turned into `.`, and `http_status` tells the
result:

| `http_status` | When |
|---|---|
| `200` | The method finished |
| `422` | The validation failed |
| `403`, `404`, ... | Authorization, model not found or HTTP exception |
| `500` | Any other exception, even when the component handles it in `exception()` |

Not recorded: magic actions (`$refresh`, `$set`), `wire:model` updates,
`wire:poll`, events received with `#[On]`, file upload internals and the names
matched by `livewire_actions.ignore`. To skip a method or a whole component:

```php
use Gabrieldav1108\ServerAnalytics\Attributes\NotRecorded;

#[NotRecorded]
public function heartbeat(): void {}
```

Good to know:

- `wire:init`, `x-init`, `wire:intersect` and `$wire.method()` are recorded as
  well. Use `ignore` or `#[NotRecorded]` for the noisy ones.
- Livewire 3 does not tell `wire:poll` apart from a click, so a polled method
  is recorded at every tick. Mark it with `#[NotRecorded]`.
- Methods with `#[Json]` are always recorded as `200`.
- Renaming a component or a method starts a new series.
- Use `Analytics::action()` for what happened in the business; `ui.action` only
  tells what was used on the screen.

**Update the endpoint before the applications.** An endpoint that does not know
`ui.action` rejects these events, and rejected events are not sent again.

### Identifying the tenant, the user and the plan

Events carry `Auth::id()` and no tenant by default. When the tenant is in the
session, name its key, in dot notation:

```env
SERVER_ANALYTICS_TENANT_SESSION_KEY=company.code
```

A value that does not match `^[A-Za-z0-9_\-]{1,20}$` is sent as `null`. For any
other rule, register a resolver, which takes the place of both:

```php
use Gabrieldav1108\ServerAnalytics\Actor;
use Gabrieldav1108\ServerAnalytics\ServerAnalytics;

public function boot(): void
{
    ServerAnalytics::resolveActorUsing(fn (): Actor => new Actor(
        tenant: auth()->user()?->company_id,
        userId: (string) auth()->id(),
        plan: auth()->user()?->company?->plan_slug,
    ));
}
```

A resolver that throws is treated as anonymous, and the request goes on.
`plan` is optional and must match `^[A-Za-z0-9_\-]{1,30}$`; any other value is
sent as `null`, with a warning in the log.

### Active time per screen

Page views tell when a screen was opened. To know how long it was used, add
the component once to every layout of logged-in users, inside `<body>` and
outside `@persist`, so it is rendered again on each `wire:navigate`:

```blade
<body>
    {{ $slot }}

    <x-server-analytics::screen />
</body>
```

Then import the script in `resources/js/app.js`:

```js
import '../../vendor/gabrieldav1108/laravel-server-analytics/resources/js/screen-time.js';
```

The component renders a hidden element with an encrypted token of the route
pattern, the actor and the session. It renders nothing for visitors without a
user or while the package is disabled. The script counts the time with the tab
visible and an interaction in the last 60 seconds, and sends it once per visit,
on `livewire:navigate` or `pagehide`, when it reaches one second. Going back
through the browser cache starts a new visit.

The script posts to `screen_time.path` (`_sa/screen-time`), a route outside
the `web` group: no session, no cookie and no CSRF token. It answers:

| Status | When |
|---|---|
| `204` | Recorded as a `page.active` event, or the package is disabled |
| `403` | Invalid token, or issued more than 24 hours ago |
| `413` | Body larger than 2 KB |
| `422` | `active_ms` outside 1,000 to 43,200,000 |
| `429` | More than 60 sends per minute in the same session |

If a global middleware of your application requires a session or a user,
exclude this route from it. `vite build` needs `vendor/` installed.

### Routes outside the `web` group

Only the groups listed in `middleware_groups` record page views. Add the
middleware to any other route or group yourself:

```php
use Gabrieldav1108\ServerAnalytics\Http\Middleware\RecordPageView;

Route::middleware(['api', RecordPageView::class])->group(...);
```

### Sending

`server-analytics:flush` runs every minute:

- sends batches of up to 500 events until the queue is empty;
- keeps the events in Redis when the endpoint fails or cannot be reached, and
  tries again the next minute;
- drops events older than `backlog_days`, with a warning in the log.

### Delivering through a queue

When the application that stores the events reaches the same Redis, skip the
endpoint, the token and the scheduled command. Each event becomes a
`StoreEventJob` on a queue that application works.

In the applications that record, create `config/server-analytics.php`. Only
write what differs from the defaults:

```php
return [
    'enabled' => (bool) env('SERVER_ANALYTICS_ENABLED', false),
    'delivery' => 'queue',
    'queue' => ['system' => 'billing'],
    'tenant_session_key' => 'company.code',
    'exceptions' => ['enabled' => true],
];
```

That is all: the package creates the `analytics` queue and Redis connections,
on the server of your `REDIS_*` variables. When the events go to another Redis,
set `SERVER_ANALYTICS_REDIS_HOST` and, if they differ, `_PORT`, `_USERNAME` and
`_PASSWORD`. Do not work the `events` queue in these applications.

In the application that stores, install the package, bind the receiver and run
a worker for the queue:

```php
use Gabrieldav1108\ServerAnalytics\Contracts\EventReceiver;

$this->app->bind(EventReceiver::class, StoreEvent::class);
```

```bash
php artisan queue:work analytics --queue=events
```

The receiver gets the system name and the event, in the format of the
[endpoint contract](#endpoint-contract). A job that fails is tried 5 times over
about 80 minutes, so store with `event_id` as a unique key.

- In the application that stores, create the `analytics` connection in
  `config/queue.php` and `config/database.php`, with the Redis `prefix`
  `analytics:` and database `0`, the defaults of the applications that record.
- Events are dispatched during the request. The connection created by the
  package waits at most 0.3 s to connect and 0.5 s to write. A connection with
  the same name in your `config/queue.php` is used as it is.
- Send what is waiting before changing `delivery`: set
  `SERVER_ANALYTICS_ENABLED=false` and run `server-analytics:flush`.
- Whoever can write to the queue can run jobs in the application that stores
  the events. Only share that Redis with applications you trust.

### Exceptions

With the [queue delivery](#delivering-through-a-queue), the package can also
send the exceptions of your application. It is off by default:

```env
SERVER_ANALYTICS_EXCEPTIONS=true
```

There is nothing to change in `Handler.php` or `bootstrap/app.php`. Your log
and your other `reportable` callbacks keep working. Each exception is sent once,
from the first of these places it goes through:

- **Reported**, by Laravel or by `report($exception)` in a `catch`.
- **Logged** with the exception in the context, at any level:
  `Log::error('Could not load.', ['exception' => $exception])`.
- **Answered by a request**, even when Laravel does not report it: validation,
  401, 403, 404, 419 and `$dontReport`.
- **Thrown in a Livewire method**, even when it never leaves the component.
- **Thrown in a job or a scheduled task.**

PHP tells nobody about an exception caught and discarded. Call
`report($exception)` in that `catch` to send it.

In the application that stores, bind the receiver. The same worker runs it:

```php
use Gabrieldav1108\ServerAnalytics\Contracts\ExceptionReceiver;

$this->app->bind(ExceptionReceiver::class, StoreException::class);
```

| Field | Content |
|---|---|
| `exception_id` | UUID v7. Use it to deduplicate, as jobs may run twice. |
| `class` | Class of the exception |
| `message` | Message, followed by the messages of the previous exceptions. Up to 5,000 characters. |
| `file`, `line` | First line of your own code in the trace, relative to the project; where it was thrown when there is none |
| `trace` | Up to 20 `file:line`, starting where it was thrown. Never the arguments. |
| `origin_type`, `origin` | `route`, `livewire`, `command` or `job`, and its name. `null` when unknown. |
| `tenant`, `user_id` | From the resolver |
| `occurred_at` | ISO 8601 with milliseconds and offset |

Good to know:

- **Messages are not masked.** They are sent as they are, including the values
  of a failed SQL query, and may carry personal data or secrets.
- The same error (class, file and line) is sent at most 30 times a minute. The
  count uses the default cache: when the cache is down, exceptions are dropped
  with a warning in the log.
- Validation errors and 404s are part of normal use, bots included: expect many
  more exceptions than in your log. The message of a 404 carries the path.
- Not sent: what Laravel does not report when it is thrown in an Artisan command
  or only passed to `report()`, and `Log::error($exception->getMessage())`,
  which carries only text.
- A failure while storing an exception is not sent, so it cannot loop. If your
  receiver dispatches a job of its own, implement the `StoresExceptions`
  contract in that job.

## Configuration

| Option | Env | Default | Description |
|---|---|---|---|
| `enabled` | `SERVER_ANALYTICS_ENABLED` | `true` | Turns recording and sending off |
| `delivery` | `SERVER_ANALYTICS_DELIVERY` | `http` | `http` sends to the endpoint; `queue` dispatches a job per event |
| `queue.system` | `SERVER_ANALYTICS_SYSTEM` | `null` | Name of this application, for the `queue` delivery |
| `queue.connection` | `SERVER_ANALYTICS_QUEUE_CONNECTION` | `analytics` | Queue connection, for the `queue` delivery. Created when it does not exist |
| `queue.name` | `SERVER_ANALYTICS_QUEUE` | `events` | Queue name, for the `queue` delivery |
| `queue.redis` | `SERVER_ANALYTICS_REDIS_HOST`, `_PORT`, `_USERNAME`, `_PASSWORD`, `_DB`, `_PREFIX` | `REDIS_*`, database `0`, prefix `analytics:` | Redis of the connection created by the package |
| `tenant_session_key` | `SERVER_ANALYTICS_TENANT_SESSION_KEY` | `null` | Session key that holds the tenant |
| `endpoint` | `SERVER_ANALYTICS_ENDPOINT` | `null` | Full URL that receives the batches |
| `token` | `SERVER_ANALYTICS_TOKEN` | `null` | Sent as `Authorization: Bearer` |
| `redis_connection` | `SERVER_ANALYTICS_REDIS_CONNECTION` | `default` | Redis connection that holds the queue |
| `queue_key` | | `server-analytics:events` | Redis list name |
| `batch_size` | | `500` | Events per request |
| `timeout_seconds` | | `10` | Request timeout |
| `backlog_days` | | `7` | Older events are dropped instead of sent |
| `middleware_groups` | | `['web']` | Groups that record page views |
| `screen_time.path` | `SERVER_ANALYTICS_SCREEN_TIME_PATH` | `_sa/screen-time` | Route that receives the active time |
| `livewire_actions.enabled` | `SERVER_ANALYTICS_LIVEWIRE_ACTIONS` | `true` | Records the methods called from Livewire screens |
| `livewire_actions.ignore` | | Modal and upload internals | Patterns of `{component}/{method}` to skip |
| `exceptions.enabled` | `SERVER_ANALYTICS_EXCEPTIONS` | `false` | Sends the exceptions, with the `queue` delivery |
| `exceptions.per_minute` | | `30` | Limit of the same error per minute |

## Endpoint contract

`POST {endpoint}` with `Authorization: Bearer {token}` and a JSON body:

```json
{
  "events": [
    {
      "event_id": "0196...",
      "type": "page.view",
      "name": "invoices/{invoice}/edit",
      "tenant": "ACME",
      "user_id": "42",
      "plan": "premium",
      "occurred_at": "2026-11-16T14:03:27.123-03:00",
      "duration_ms": 120,
      "http_status": 200,
      "ip": "203.0.113.10",
      "session_hash": "<sha256>"
    }
  ]
}
```

| Field | Content |
|---|---|
| `event_id` | UUID v7. The same event may arrive twice after a retry; use it to deduplicate. |
| `type` | `page.view`, `page.active`, `session.login`, `session.logout`, `session.login_failed`, `action` or `ui.action` |
| `name` | Route pattern for `page.view` and `page.active`, guard name for `session.*`, action name for `action`, `{component}/{method}` for `ui.action`. Matches `^[A-Za-z0-9_.\-\/{}?]{1,150}$`. |
| `tenant`, `user_id` | From the resolver. `null` when unknown. |
| `plan` | From the resolver. `null` when unknown or invalid. |
| `occurred_at` | ISO 8601 with milliseconds and offset. On `page.active`, the moment the visit ended. |
| `duration_ms` | Only on `page.view` |
| `http_status` | On `page.view`, and on `ui.action` with the result of the method |
| `active_ms` | Only on `page.active`: active time of the visit, 1,000 to 43,200,000 |
| `subject_type`, `subject_id` | Only on `action`: the model's morph class and key |
| `properties` | Only on `action`: object with the properties, or `null` |
| `ip` | Client IP, as resolved by Laravel (configure trusted proxies) |
| `session_hash` | HMAC-SHA256 of the session ID with the application key, to group a visit |

Any `2xx` response removes the batch from the queue. Anything else, or no
response, keeps it for the next run. Reject invalid events inside a `2xx`
response rather than refusing the whole batch, because a refused batch is sent
again. The response may list the rejected events as
`{"rejected": [{"event_id": "...", "reason": "invalid_plan"}]}`;
`server-analytics:flush` logs how many were rejected, by reason.

## Privacy

- The real URL, the query string, request bodies and model attributes are
  never recorded in events.
- Exceptions, when turned on, carry their raw message, which may hold any of
  that. Restrict who can read them and for how long they are kept.
- A failed login records the guard, the IP and the time, never the typed
  credentials.
- The session ID is never sent, only a keyed hash of it.
- The IP is sent because access logs usually need it. Drop it on the endpoint
  if you do not.
- Livewire actions record the component, the method and the result, never the
  parameters, the field values or the exception message. They tell what each
  person clicked: check your legal basis before turning them on.
- The screen-time script never sends the URL. It posts only the encrypted
  token rendered by the server and the active time, to your own application.
- Active time is recorded per user. It can measure how much each person works
  in each screen: check your legal basis and tell your users before turning it
  on, and keep the endpoint's screens to aggregates.

## Development

```bash
composer install
composer test
composer analyse
composer format
```

Tests run against an in-memory fake of Redis (`tests/Support/FakeRedis.php`).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).
