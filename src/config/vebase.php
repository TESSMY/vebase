<?php

return [
    'discord' => [
        'webhook_url' => env('VEBASE_DISCORD_WEBHOOK'),
        'dedupe_days' => (int) env('VEBASE_DISCORD_DEDUPE_DAYS', 30),
        'release' => env('VEBASE_RELEASE'),
    ],
];
