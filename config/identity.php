<?php

return [
    'sample_sales' => env('ELECTRO_SAMPLE_SALES', true),
    'demo_skip_otp' => env('ELECTRO_DEMO_SKIP_OTP', false),
    'demo_password' => env('APP_ENV') === 'demo'
        ? env('HOSTED_DEMO_PASSWORD')
        : env('ELECTRO_DEMO_PASSWORD', 'ElectroDemo!26'),
    'owner_email' => env('ELECTRO_OWNER_EMAIL'),
    'owner_password' => env('ELECTRO_OWNER_PASSWORD'),
    'owner_name' => env('ELECTRO_OWNER_NAME', 'Shop owner'),
];
