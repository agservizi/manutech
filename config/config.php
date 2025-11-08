<?php

return [
    'app_name' => 'AssistMe',
    'env' => 'development',
    'debug' => true,
    'base_url' => getenv('APP_URL') ?: 'http://localhost',
    'db' => [
        'dsn' => (function () {
            $dsn = getenv('DB_DSN');
            if ($dsn) {
                return $dsn;
            }

            $host = getenv('DB_HOST') ?: '127.0.0.1';
            $port = getenv('DB_PORT') ?: '3306';
            $name = getenv('DB_NAME') ?: 'assistme';
            $charset = getenv('DB_CHARSET') ?: 'utf8mb4';

            return sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);
        })(),
        'username' => getenv('DB_USER') ?: 'dbuser',
        'password' => getenv('DB_PASS') ?: 'strong_password_here',
        'database' => getenv('DB_NAME') ?: 'assistme',
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
    ],
    'session' => [
        'name' => 'assistme_session',
        'cookie_lifetime' => 0,
        'cookie_secure' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
    ],
    'security' => [
        'rate_limit' => [
            'login' => ['max_attempts' => 5, 'decay_seconds' => 300],
            'generic' => ['max_attempts' => 100, 'decay_seconds' => 900],
        ],
        'password_algo' => PASSWORD_DEFAULT,
    ],
    'logging' => [
        'path' => __DIR__ . '/../storage/logs/app.log',
        'level' => 'debug',
    ],
    'webrtc' => [
        'stun_servers' => array_values(array_filter(array_map('trim', explode(',', getenv('STUN_SERVERS') ?: 'stun:stun.l.google.com:19302')))),
        'turn_servers' => array_values(array_filter(array_map('trim', explode(',', getenv('TURN_SERVERS') ?: '')))),
        'websocket_url' => getenv('SIGNALLING_WS_URL') ?: 'ws://localhost:4000',
    ],
    'signalling' => [
        'service_key' => getenv('SIGNALLING_SERVICE_KEY') ?: 'change_me_service_key',
        'token_ttl' => 300,
    ],
    'two_factor' => [
        'issuer' => getenv('TWO_FACTOR_ISSUER') ?: 'AssistMe',
        'window' => 1,
    ],
    'antivirus' => [
        'enabled' => filter_var(getenv('CLAMAV_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'command' => getenv('CLAMAV_COMMAND') ?: 'clamscan --no-summary --infected',
    ],
    'remote_agent' => [
        'enabled' => filter_var(getenv('REMOTE_AGENT_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'vendor' => getenv('REMOTE_AGENT_VENDOR') ?: 'rustdesk',
        'host' => getenv('REMOTE_AGENT_HOST') ?: '',
        'port' => (int) (getenv('REMOTE_AGENT_PORT') ?: 21114),
        'api_url' => getenv('REMOTE_AGENT_API_URL') ?: '',
        'api_token_endpoint' => getenv('REMOTE_AGENT_TOKEN_ENDPOINT') ?: '',
        'api_key' => getenv('REMOTE_AGENT_API_KEY') ?: '',
        'token_ttl' => (int) (getenv('REMOTE_AGENT_TOKEN_TTL') ?: 300),
        'verify_tls' => filter_var(getenv('REMOTE_AGENT_VERIFY_TLS') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    ],
    'gdpr' => [
        'allow_self_delete' => filter_var(getenv('GDPR_ALLOW_SELF_DELETE') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'deletion_grace_days' => (int) (getenv('GDPR_DELETION_GRACE') ?: 0),
    ],
];
