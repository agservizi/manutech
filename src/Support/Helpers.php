<?php

namespace App\Support;

use PDO;

class Helpers
{
    private static array $config = [];
    private static PDO $pdo;

    public static function init(array $config, PDO $pdo): void
    {
        self::$config = $config;
        self::$pdo = $pdo;
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$config;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function pdo(): PDO
    {
        return self::$pdo;
    }

    public static function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }

    public static function requireServiceKey(): void
    {
        $expected = self::config('signalling.service_key');
        $provided = $_SERVER['HTTP_X_SERVICE_KEY'] ?? '';

        if (!$expected || !hash_equals($expected, $provided)) {
            self::jsonResponse(['error' => 'forbidden'], 403);
        }
    }

    public static function jsonInput(): array
    {
        $input = file_get_contents('php://input');
        if ($input === false || $input === '') {
            return [];
        }

        $decoded = json_decode($input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            self::jsonResponse(['error' => 'invalid_json'], 400);
        }

        return $decoded ?? [];
    }

    public static function currentUserId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    public static function currentUserRole(): ?string
    {
        return $_SESSION['role'] ?? null;
    }

    public static function requireAuth(array $roles = []): void
    {
        if (!isset($_SESSION['user_id'])) {
            self::jsonResponse(['error' => 'unauthenticated'], 401);
        }

        if ($roles && !in_array($_SESSION['role'] ?? '', $roles, true)) {
            self::jsonResponse(['error' => 'forbidden'], 403);
        }
    }

    public static function requireConsentFlag(mixed $value): void
    {
        if ($value !== 'yes') {
            self::jsonResponse(['error' => 'consent_required'], 400);
        }
    }

    public static function rateLimit(string $key, int $maxAttempts, int $decaySeconds): void
    {
        $bucket = $_SESSION['rate_limit'][$key] ?? ['attempts' => 0, 'reset' => time() + $decaySeconds];

        if (time() > $bucket['reset']) {
            $bucket = ['attempts' => 0, 'reset' => time() + $decaySeconds];
        }

        if ($bucket['attempts'] >= $maxAttempts) {
            $retry = max(0, $bucket['reset'] - time());
            self::jsonResponse([
                'error' => 'too_many_requests',
                'retry_after' => $retry,
            ], 429);
        }

        $bucket['attempts']++;
        $_SESSION['rate_limit'][$key] = $bucket;
    }

    public static function clearRateLimit(string $key): void
    {
        unset($_SESSION['rate_limit'][$key]);
    }

    public static function sanitizeString(?string $value): string
    {
        $value = $value ?? '';
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F]/', '', $value);
        return trim($value);
    }

    public static function logEvent(string $type, string $message, ?int $sessionId = null): void
    {
        try {
            $pdo = self::pdo();
            $stmt = $pdo->prepare('INSERT INTO logs (session_id, type, message, created_at) VALUES (?, ?, ?, NOW())');
            $stmt->execute([$sessionId, $type, $message]);
        } catch (\Throwable $e) {
            error_log('[LOG] ' . $e->getMessage());
        }
    }

    public static function scanFileForMalware(string $path): void
    {
        if (!self::config('antivirus.enabled', false)) {
            return;
        }

        $command = self::config('antivirus.command');
        if (!$command || !function_exists('exec')) {
            return;
        }

        $escaped = escapeshellarg($path);
        $exitCode = 0;
        $output = [];
        exec($command . ' ' . $escaped, $output, $exitCode);

        if ($exitCode === 0) {
            return;
        }

        @unlink($path);
        $message = implode("\n", $output);
        self::logEvent('antivirus', 'ClamAV detection: ' . $message, null);

        if ($exitCode === 1) {
            self::jsonResponse(['error' => 'malware_detected'], 422);
        }

        self::jsonResponse(['error' => 'antivirus_error'], 500);
    }
}
