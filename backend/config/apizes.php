<?php

return [
    // Demo catalog/users are useful for local acceptance but fixed sample
    // credentials must never be seeded in a production database.
    'demo_seed_enabled' => (bool) env(
        'APIZES_DEMO_SEED_ENABLED',
        in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)
    ),
    'payments' => [
        'enabled' => (bool) env('APIZES_PAYMENTS_ENABLED', true),
        'bridge_enabled' => (bool) env(
            'APIZES_PAYMENT_BRIDGE_ENABLED',
            in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)
        ),
        'connect_timeout_seconds' => (int) env('APIZES_PAYMENT_CONNECT_TIMEOUT', 3),
        'request_timeout_seconds' => (int) env('APIZES_PAYMENT_REQUEST_TIMEOUT', 10),
        'expiry_minutes' => (int) env('APIZES_PAYMENT_EXPIRY_MINUTES', 10),
        'default_channel' => (string) env('APIZES_PAYMENT_CHANNEL', 'alipay'),
        // Payment products are configured independently from their channel.
        // A product can only be used when the channel is enabled, the product
        // is implemented by this installation, and its own switch is on.
        'products' => [
            'alipay' => [
                'native' => [
                    'code' => 'alipay.native',
                    'label' => '支付宝 Native 当面付',
                    'enabled' => (bool) env('APIZES_ALIPAY_NATIVE_ENABLED', true),
                    'implemented' => true,
                    'credential_keys' => ['app_id', 'seller_id', 'private_key', 'public_key', 'gateway_url', 'notify_url'],
                ],
                'page' => [
                    'code' => 'alipay.page',
                    'label' => '支付宝电脑网站支付',
                    'enabled' => (bool) env('APIZES_ALIPAY_PAGE_ENABLED', true),
                    'implemented' => true,
                    'credential_keys' => ['app_id', 'seller_id', 'private_key', 'public_key', 'gateway_url', 'notify_url', 'return_url'],
                ],
                'wap' => [
                    'code' => 'alipay.wap',
                    'label' => '支付宝手机网站支付',
                    'enabled' => (bool) env('APIZES_ALIPAY_WAP_ENABLED', false),
                    'implemented' => false,
                    'credential_keys' => ['app_id', 'seller_id', 'private_key', 'public_key', 'gateway_url', 'notify_url'],
                ],
            ],
            'wechat' => [
                'native' => [
                    'code' => 'wechat.native',
                    'label' => '微信 Native 扫码支付',
                    'enabled' => (bool) env('APIZES_WECHAT_NATIVE_ENABLED', true),
                    'implemented' => true,
                    'credential_keys' => ['app_id', 'merchant_id', 'serial_no', 'api_v3_key', 'private_key', 'platform_serial_no', 'platform_certificate', 'gateway_url', 'notify_url'],
                ],
                'h5' => [
                    'code' => 'wechat.h5',
                    'label' => '微信 H5 支付',
                    'enabled' => (bool) env('APIZES_WECHAT_H5_ENABLED', false),
                    'implemented' => false,
                    'credential_keys' => ['app_id', 'merchant_id', 'serial_no', 'api_v3_key', 'private_key', 'platform_serial_no', 'platform_certificate', 'gateway_url', 'notify_url'],
                ],
                'jsapi' => [
                    'code' => 'wechat.jsapi',
                    'label' => '微信 JSAPI 支付',
                    'enabled' => (bool) env('APIZES_WECHAT_JSAPI_ENABLED', false),
                    'implemented' => false,
                    'credential_keys' => ['app_id', 'merchant_id', 'serial_no', 'api_v3_key', 'private_key', 'platform_serial_no', 'platform_certificate', 'gateway_url', 'notify_url'],
                ],
                'app' => [
                    'code' => 'wechat.app',
                    'label' => '微信 APP 支付',
                    'enabled' => (bool) env('APIZES_WECHAT_APP_ENABLED', false),
                    'implemented' => false,
                    'credential_keys' => ['app_id', 'merchant_id', 'serial_no', 'api_v3_key', 'private_key', 'platform_serial_no', 'platform_certificate', 'gateway_url', 'notify_url'],
                ],
            ],
        ],
        'callback_url' => (string) env('APIZES_PAYMENT_CALLBACK_URL', ''),
        'return_url' => (string) env('APIZES_PAYMENT_RETURN_URL', ''),
        // Demo settlement is deliberately opt-in outside local/test. Never
        // allow a production request to credit a wallet without a gateway.
        'demo_enabled' => (bool) env(
            'APIZES_DEMO_PAYMENTS_ENABLED',
            in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)
        ),
        'callback_secret' => (string) env('APIZES_PAYMENT_CALLBACK_SECRET', ''),
        'callback_tolerance_seconds' => (int) env('APIZES_PAYMENT_CALLBACK_TOLERANCE', 300),
        'alipay' => [
            'enabled' => (bool) env('APIZES_ALIPAY_ENABLED', false),
            'app_id' => (string) env('APIZES_ALIPAY_APP_ID', ''),
            'seller_id' => (string) env('APIZES_ALIPAY_SELLER_ID', ''),
            'private_key' => (string) env('APIZES_ALIPAY_PRIVATE_KEY', ''),
            'public_key' => (string) env('APIZES_ALIPAY_PUBLIC_KEY', ''),
            'gateway_url' => (string) env('APIZES_ALIPAY_GATEWAY_URL', 'https://openapi.alipay.com/gateway.do'),
            'sign_type' => (string) env('APIZES_ALIPAY_SIGN_TYPE', 'RSA2'),
            'notify_url' => (string) env('APIZES_ALIPAY_NOTIFY_URL', ''),
        ],
        'wechat' => [
            'enabled' => (bool) env('APIZES_WECHAT_ENABLED', false),
            'app_id' => (string) env('APIZES_WECHAT_APP_ID', ''),
            'merchant_id' => (string) env('APIZES_WECHAT_MERCHANT_ID', ''),
            'serial_no' => (string) env('APIZES_WECHAT_SERIAL_NO', ''),
            'api_v3_key' => (string) env('APIZES_WECHAT_API_V3_KEY', ''),
            'private_key' => (string) env('APIZES_WECHAT_PRIVATE_KEY', ''),
            'gateway_url' => (string) env('APIZES_WECHAT_GATEWAY_URL', 'https://api.mch.weixin.qq.com'),
            'notify_url' => (string) env('APIZES_WECHAT_NOTIFY_URL', ''),
            'refund_notify_url' => (string) env('APIZES_WECHAT_REFUND_NOTIFY_URL', ''),
            'platform_serial_no' => (string) env('APIZES_WECHAT_PLATFORM_SERIAL_NO', ''),
            'platform_certificate' => (string) env('APIZES_WECHAT_PLATFORM_CERTIFICATE', ''),
        ],
    ],
    'referral' => [
        'enabled' => (bool) env('APIZES_REFERRAL_ENABLED', true),
        'max_level' => (int) env('APIZES_REFERRAL_MAX_LEVEL', 1),
        'commission_rate' => (float) env('APIZES_REFERRAL_COMMISSION_RATE', 0.2),
        'settlement_days' => (int) env('APIZES_REFERRAL_SETTLEMENT_DAYS', 7),
        'min_payout_amount' => (float) env('APIZES_REFERRAL_MIN_PAYOUT_AMOUNT', 10),
    ],
    'providers' => [
        // Mock upstreams are useful for local acceptance but must be disabled
        // explicitly in production deployments.
        'mock_enabled' => (bool) env(
            'APIZES_MOCK_PROVIDERS_ENABLED',
            in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)
        ),
        // Panel-managed PHP builds often do not inherit the OS CA bundle. Leave
        // this configurable for Linux/container deployments; the adapter also
        // detects common platform CA paths when it is unset.
        'ca_bundle' => env('APIZES_PROVIDER_CA_BUNDLE'),
    ],
    // Registration SMS is configured from the System Settings console. The
    // environment values below provide a safe bootstrap/fallback for
    // deployments that provision configuration before the database exists;
    // sensitive values are encrypted once saved through the console.
    'sms' => [
        'enabled' => (bool) env('APIZES_SMS_ENABLED', false),
        'provider' => (string) env('APIZES_SMS_PROVIDER', 'aliyun_sms'),
        'endpoint' => (string) env('APIZES_SMS_ENDPOINT', ''),
        'region' => (string) env('APIZES_SMS_REGION', 'cn-hangzhou'),
        // Aliyun: AccessKeyId/AccessKeySecret. Tencent: SecretId/SecretKey.
        'access_key' => (string) env('APIZES_SMS_ACCESS_KEY', ''),
        'secret_key' => (string) env('APIZES_SMS_SECRET_KEY', ''),
        'app_id' => (string) env('APIZES_SMS_APP_ID', ''),
        'sign_name' => (string) env('APIZES_SMS_SIGN_NAME', ''),
        // Aliyun TemplateCode / Tencent TemplateId.
        'template_code' => (string) env('APIZES_SMS_TEMPLATE_CODE', ''),
        'template_param' => (string) env('APIZES_SMS_TEMPLATE_PARAM', 'code'),
        'phone_param' => (string) env('APIZES_SMS_PHONE_PARAM', 'phone'),
        'timeout' => (int) env('APIZES_SMS_TIMEOUT', 8),
        'custom_method' => (string) env('APIZES_SMS_CUSTOM_METHOD', 'POST'),
        'custom_headers' => env('APIZES_SMS_CUSTOM_HEADERS', []),
        'custom_query' => env('APIZES_SMS_CUSTOM_QUERY', []),
        'custom_body' => env('APIZES_SMS_CUSTOM_BODY', []),
    ],
    'storage' => [
        'object_provider' => (string) env('APIZES_STORAGE_OBJECT_PROVIDER', 'aws_s3'),
        'prefix' => (string) env('APIZES_STORAGE_PREFIX', ''),
    ],
    'health' => [
        // Production health must prove that both the scheduler and an async
        // queue worker are alive. Local development keeps this optional.
        'heartbeat_enabled' => (bool) env(
            'APIZES_RUNTIME_HEARTBEAT_ENABLED',
            (string) env('APP_ENV', 'production') === 'production'
        ),
        'heartbeat_fresh_seconds' => (int) env('APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS', 180),
        'heartbeat_ttl_seconds' => (int) env('APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS', 900),
    ],
    'security' => [
        // Registration verification is enabled by default in non-testing
        // environments.  The testing default keeps the historical fixture
        // contract intact; feature tests can explicitly enable it when they
        // exercise the verification flow.
        'registration_verification_required' => (bool) env(
            'APIZES_REGISTRATION_VERIFICATION_REQUIRED',
            (string) env('APP_ENV', 'production') !== 'testing'
        ),
        'verification_code_ttl_seconds' => max(60, (int) env('APIZES_VERIFICATION_CODE_TTL_SECONDS', 600)),
        'verification_code_cooldown_seconds' => max(1, (int) env('APIZES_VERIFICATION_CODE_COOLDOWN_SECONDS', 60)),
        'verification_code_max_attempts' => max(1, (int) env('APIZES_VERIFICATION_CODE_MAX_ATTEMPTS', 5)),
        'allow_non_delivery_mail' => (bool) env('APIZES_ALLOW_NON_DELIVERY_MAIL', false),
        'password' => [
            'min_length' => (int) env('APIZES_PASSWORD_MIN_LENGTH', 12),
            'max_length' => (int) env('APIZES_PASSWORD_MAX_LENGTH', 128),
        ],
    ],
    'api_key_last_used_throttle_seconds' => (int) env('APIZES_API_KEY_LAST_USED_THROTTLE', 60),
    'limits' => [
        'auth_login' => [
            'max_attempts' => (int) env('APIZES_AUTH_LOGIN_MAX_ATTEMPTS', 5),
            'decay_seconds' => (int) env('APIZES_AUTH_LOGIN_RATE_DECAY', 60),
        ],
        'auth_login_ip' => [
            'max_attempts' => (int) env('APIZES_AUTH_LOGIN_IP_MAX_ATTEMPTS', 20),
            'decay_seconds' => (int) env('APIZES_AUTH_LOGIN_IP_RATE_DECAY', 300),
        ],
        'auth_register' => [
            'max_attempts' => (int) env('APIZES_AUTH_REGISTER_MAX_ATTEMPTS', 5),
            'decay_seconds' => (int) env('APIZES_AUTH_REGISTER_RATE_DECAY', 3600),
        ],
        'auth_forgot_password' => [
            'max_attempts' => (int) env('APIZES_AUTH_FORGOT_MAX_ATTEMPTS', 5),
            'decay_seconds' => (int) env('APIZES_AUTH_FORGOT_RATE_DECAY', 600),
        ],
        'auth_reset_password' => [
            'max_attempts' => (int) env('APIZES_AUTH_RESET_MAX_ATTEMPTS', 5),
            'decay_seconds' => (int) env('APIZES_AUTH_RESET_RATE_DECAY', 600),
        ],
        'auth_verification_code' => [
            'max_attempts' => (int) env('APIZES_AUTH_VERIFICATION_CODE_MAX_ATTEMPTS', 5),
            'decay_seconds' => (int) env('APIZES_AUTH_VERIFICATION_CODE_RATE_DECAY', 3600),
        ],
        'auth_verification_code_ip' => [
            'max_attempts' => (int) env('APIZES_AUTH_VERIFICATION_CODE_IP_MAX_ATTEMPTS', 30),
            'decay_seconds' => (int) env('APIZES_AUTH_VERIFICATION_CODE_IP_RATE_DECAY', 3600),
        ],
        'auth_verification_attempt' => [
            'max_attempts' => (int) env('APIZES_AUTH_VERIFICATION_ATTEMPT_MAX_ATTEMPTS', 10),
            'decay_seconds' => (int) env('APIZES_AUTH_VERIFICATION_ATTEMPT_RATE_DECAY', 600),
        ],
        'admin_sms_test' => [
            'max_attempts' => (int) env('APIZES_ADMIN_SMS_TEST_MAX_ATTEMPTS', 3),
            'decay_seconds' => (int) env('APIZES_ADMIN_SMS_TEST_RATE_DECAY', 600),
        ],
        'user' => ['max_attempts' => (int) env('APIZES_USER_RATE_LIMIT', 600), 'decay_seconds' => (int) env('APIZES_USER_RATE_DECAY', 60)],
        'api_key' => ['max_attempts' => (int) env('APIZES_KEY_RATE_LIMIT', 300), 'decay_seconds' => (int) env('APIZES_KEY_RATE_DECAY', 60)],
        'product' => ['max_attempts' => (int) env('APIZES_PRODUCT_RATE_LIMIT', 1200), 'decay_seconds' => (int) env('APIZES_PRODUCT_RATE_DECAY', 60)],
        'provider' => ['max_attempts' => (int) env('APIZES_PROVIDER_RATE_LIMIT', 1800), 'decay_seconds' => (int) env('APIZES_PROVIDER_RATE_DECAY', 60)],
        'key_product' => ['max_attempts' => (int) env('APIZES_KEY_PRODUCT_RATE_LIMIT', 300), 'decay_seconds' => (int) env('APIZES_KEY_PRODUCT_RATE_DECAY', 60)],
    ],
    'circuit' => [
        'failure_threshold' => (int) env('APIZES_CIRCUIT_FAILURE_THRESHOLD', 3),
        'open_seconds' => (int) env('APIZES_CIRCUIT_OPEN_SECONDS', 60),
        'failure_window_seconds' => (int) env('APIZES_CIRCUIT_FAILURE_WINDOW', 60),
    ],
    'stats_rebuild_lock_seconds' => (int) env('APIZES_STATS_LOCK_SECONDS', 1800),
    'stats_rebuild_lock_wait' => (int) env('APIZES_STATS_LOCK_WAIT', 300),
    'payload_retention_days' => (int) env('APIZES_PAYLOAD_RETENTION_DAYS', 30),
    'payload_archive_batch_size' => (int) env('APIZES_PAYLOAD_ARCHIVE_BATCH_SIZE', 500),
    'payload_archive_disk' => env('APIZES_PAYLOAD_ARCHIVE_DISK', 'local'),
    'payload_limits' => [
        'bytes' => (int) env('APIZES_PAYLOAD_MAX_BYTES', 65536),
        // Zero keeps the complete upstream body. Deployments with a strict
        // hot-table budget can opt into truncation by setting this value.
        'response_bytes' => (int) env('APIZES_UPSTREAM_RESPONSE_MAX_BYTES', 0),
        'fields' => (int) env('APIZES_PAYLOAD_MAX_FIELDS', 100),
        'array_items' => (int) env('APIZES_PAYLOAD_MAX_ARRAY_ITEMS', 100),
        'depth' => (int) env('APIZES_PAYLOAD_MAX_DEPTH', 8),
    ],
];
