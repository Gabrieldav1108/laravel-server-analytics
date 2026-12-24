<?php

declare(strict_types=1);

return [

    /*
    | Set to false to stop recording and sending events. With the "http"
    | delivery, recording also stays off while "endpoint" or "token" is empty,
    | which is the expected setup for local and development environments.
    */
    'enabled' => (bool) env('SERVER_ANALYTICS_ENABLED', true),

    /*
    | "http" sends the events to the endpoint every minute. "queue" dispatches
    | one StoreEventJob per event to the queue below, for the application that
    | stores them to work: no endpoint, no token and no scheduled command.
    */
    'delivery' => env('SERVER_ANALYTICS_DELIVERY', 'http'),

    'queue' => [
        'system' => env('SERVER_ANALYTICS_SYSTEM'),
        'connection' => env('SERVER_ANALYTICS_QUEUE_CONNECTION'),
        'name' => env('SERVER_ANALYTICS_QUEUE', 'events'),
    ],

    /*
    | Full URL that receives the batches, and the Bearer token sent with them.
    | See "Endpoint contract" in the README.
    */
    'endpoint' => env('SERVER_ANALYTICS_ENDPOINT'),

    'token' => env('SERVER_ANALYTICS_TOKEN'),

    /*
    | Redis connection and list that hold the events until they are sent.
    | Only used by the "http" delivery.
    */
    'redis_connection' => env('SERVER_ANALYTICS_REDIS_CONNECTION', 'default'),

    'queue_key' => 'server-analytics:events',

    /*
    | Events per request to the endpoint, and request timeout in seconds.
    */
    'batch_size' => 500,

    'timeout_seconds' => 10,

    /*
    | Events older than this are dropped instead of sent, with a warning in
    | the log. Keep it in line with what the endpoint accepts.
    */
    'backlog_days' => 7,

    /*
    | Middleware groups that record page views. Use [] to register
    | RecordPageView manually.
    */
    'middleware_groups' => ['web'],

    /*
    | Route that receives the active time measured in the browser by
    | <x-server-analytics::screen /> and screen-time.js. It runs outside the
    | "web" group: no session, no cookies, no CSRF.
    */
    'screen_time' => [
        'path' => env('SERVER_ANALYTICS_SCREEN_TIME_PATH', '_sa/screen-time'),
    ],

    /*
    | Records the methods called from Livewire screens as "ui.action". Names
    | are "{component}/{method}", and "ignore" takes patterns such as
    | "invoice-form/*". Parameters are never recorded.
    */
    'livewire_actions' => [
        'enabled' => (bool) env('SERVER_ANALYTICS_LIVEWIRE_ACTIONS', true),

        'ignore' => [
            'wire-elements-modal/*',
            '*/_startUpload',
            '*/_finishUpload',
            '*/_uploadErrored',
            '*/_removeUpload',
        ],
    ],

    /*
    | Sends the exceptions of your application, reported or not, one
    | StoreExceptionJob per exception. Only works with the "queue" delivery. Messages are sent as they
    | are, SQL values included: only turn it on when the application that stores
    | them may hold that data. "per_minute" limits each distinct error.
    */
    'exceptions' => [
        'enabled' => (bool) env('SERVER_ANALYTICS_EXCEPTIONS', false),

        'per_minute' => 30,
    ],

];
