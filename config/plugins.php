<?php

return [
    'path' => dirname(__DIR__) . '/plugins',
    'auto_discover' => true,
    'auto_activate' => false,
    'hooks' => [
        'lifecycle' => [
            'plugin.install.before',
            'plugin.install.after',
            'plugin.activate.before',
            'plugin.activate.after',
            'plugin.deactivate.before',
            'plugin.deactivate.after',
        ],
        'system' => [
            'bootstrap.before',
            'bootstrap.after',
            'request.before',
            'request.after',
        ],
    ],
];
