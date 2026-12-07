<?php

declare(strict_types=1);

use Application\Http\Exceptions\Handler;
use Sentry\Event;
use Sentry\EventHint;

return [
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),

    'environment' => config('app.env'),

    'traces_sample_rate' => 0.0,

    'send_default_pii' => false,

    'before_send' => static function (Event $event, ?EventHint $hint): ?Event {
        // send_default_pii=false does not disable Sentry's legacy request-body collection.
        $request = $event->getRequest();
        $url = $request['url'] ?? null;
        if (is_string($url) && rtrim(rawurldecode(parse_url($url, PHP_URL_PATH) ?? ''), '/') === '/webhook/stripe/connect') {
            $event->setRequest(['url' => '/webhook/stripe/connect', 'method' => 'POST']);
        }

        $exception = $hint?->exception;

        if (!$exception instanceof \Throwable) {

            return null;
        }

        return Handler::shouldReportToSentry($exception) ? $event : null;
    },
];
