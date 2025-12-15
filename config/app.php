<?php

return [
    'name' => 'Platform Core',
    'version' => '1.0.0',
    'debug' => $_ENV['APP_DEBUG'] ?? false,
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'UTC',
    'charset' => 'UTF-8',
    'locale' => 'en',
    'fallback_locale' => 'en',
    'key' => $_ENV['APP_KEY'] ?? 'key',
    'maintenance' => [
        'driver' => 'file',
    ],
];
