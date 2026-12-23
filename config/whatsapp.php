<?php

return [
    'enabled' => filter_var(env('WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'sidecar_url' => rtrim((string) env('WHATSAPP_SIDECAR_URL', 'http://127.0.0.1:3399'), '/'),
    'sidecar_token' => (string) env('WHATSAPP_SIDECAR_TOKEN', ''),
    'timeout_seconds' => max(1, (int) env('WHATSAPP_SIDECAR_TIMEOUT', 5)),
    'profile' => [
        'hours' => (string) env('BUSINESS_HOURS', ''),
        'maps_url' => (string) env('BUSINESS_MAPS_URL', ''),
        'warranty' => (string) env('BUSINESS_WARRANTY', ''),
    ],
];
