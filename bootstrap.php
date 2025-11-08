<?php

$config = require __DIR__ . '/config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name($config['session']['name']);
    session_set_cookie_params([
        'lifetime' => $config['session']['cookie_lifetime'],
        'path' => '/',
        'domain' => '',
        'secure' => $config['session']['cookie_secure'],
        'httponly' => $config['session']['cookie_httponly'],
        'samesite' => $config['session']['cookie_samesite'],
    ]);
    session_start();
}

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

require __DIR__ . '/config/database.php';

App\Support\Helpers::init($config, $pdo);
