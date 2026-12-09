<?php

return [
    'jwt_secret' => env('SMARTCOFFEE_JWT_SECRET', 'SmartCoffeeUDC_PiedraDeBolivar_JWT_Secret_2026_SuperSeguro_HS256'),
    'jwt_ttl_min' => (int) env('SMARTCOFFEE_JWT_TTL_MIN', 480),
    'qr_secret' => env('SMARTCOFFEE_QR_SECRET', 'SmartCoffeeUDC_QR_HMAC_Key_2026_Integridad'),
    'webhook_secret' => env('SMARTCOFFEE_WEBHOOK_SECRET', 'SmartCoffeeUDC_EntidadFinanciera_Webhook_Secret_2026'),
    'ws_internal_url' => env('SMARTCOFFEE_WS_INTERNAL_URL', 'http://127.0.0.1:8080/emit'),
    'ws_public_url' => env('SMARTCOFFEE_WS_PUBLIC_URL', 'ws://localhost:8080'),
    'mail_sandbox' => filter_var(env('SMARTCOFFEE_MAIL_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
];
