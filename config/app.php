<?php
declare(strict_types=1);

// Load environment overrides if present (.env style, simple key=value)
$envFile = __DIR__ . '/../.env';
$env = [];
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
        $env[trim($k)] = trim($v);
    }
}
if (!function_exists('env')) {
    function env(string $key, $default = null) {
        global $env;
        return $env[$key] ?? getenv($key) ?: $default;
    }
}

return [
    'name' => env('APP_NAME', 'EstateXchange'),
    'url' => env('APP_URL', 'http://localhost/xchange'),
    'env' => env('APP_ENV', 'development'), // development | production
    'debug' => filter_var(env('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN),
    'timezone' => env('APP_TIMEZONE', 'Africa/Lagos'),
    'currency' => env('APP_CURRENCY', 'NGN'),

    'mail' => [
        'host' => env('MAIL_HOST', ''),
        'port' => env('MAIL_PORT', '587'),
        'username' => env('MAIL_USERNAME', ''),
        'password' => env('MAIL_PASSWORD', ''),
        'encryption' => env('MAIL_ENCRYPTION', 'tls'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@estatexchange.test'),
        'from_name' => env('MAIL_FROM_NAME', 'EstateXchange'),
    ],

    'sms' => [
        'provider' => env('SMS_PROVIDER', ''), // termii, twilio...
        'api_key' => env('SMS_API_KEY', ''),
        'sender_id' => env('SMS_SENDER_ID', 'EstateX'),
    ],

    'whatsapp' => [
        'provider' => env('WHATSAPP_PROVIDER', ''), // meta_cloud_api, twilio...
        'api_key' => env('WHATSAPP_API_KEY', ''),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
    ],

    'map' => [
        'provider' => env('MAP_PROVIDER', 'google'), // google | mapbox | osm
        'api_key' => env('MAP_API_KEY', ''),
    ],

    'payments' => [
        'default_gateway' => env('PAYMENT_GATEWAY', 'paystack'),
        'paystack' => [
            'public_key' => env('PAYSTACK_PUBLIC_KEY', ''),
            'secret_key' => env('PAYSTACK_SECRET_KEY', ''),
        ],
        'flutterwave' => [
            'public_key' => env('FLUTTERWAVE_PUBLIC_KEY', ''),
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY', ''),
            'secret_hash' => env('FLUTTERWAVE_SECRET_HASH', ''),
        ],
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', ''), // anthropic, openai...
        'api_key' => env('AI_API_KEY', ''),
    ],

    'upload' => [
        'max_image_bytes' => MAX_UPLOAD_IMAGE_BYTES ?? 5242880,
        'max_doc_bytes' => MAX_UPLOAD_DOC_BYTES ?? 10485760,
        'max_video_bytes' => MAX_UPLOAD_VIDEO_BYTES ?? 104857600,
    ],

    'session' => [
        'lifetime_minutes' => 120,
        'name' => 'ex_session',
    ],
];
