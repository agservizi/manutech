<?php

namespace App\Controllers;

use App\Support\Helpers;
use App\Support\Totp;
use PDOException;

class AuthController
{
    public function register(): void
    {
        $data = Helpers::jsonInput();
        $email = filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $password = $data['password'] ?? '';
        $name = Helpers::sanitizeString($data['name'] ?? '');
        $role = 'client';

        if (!$email || strlen($password) < 10 || !$name) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        try {
            $pdo = Helpers::pdo();
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                Helpers::jsonResponse(['error' => 'email_taken'], 409);
            }

            $hash = password_hash($password, Helpers::config('security.password_algo'));
            $stmt = $pdo->prepare('INSERT INTO users (email, password, name, role, created_at) VALUES (?, ?, ?, ?, NOW())');
            $stmt->execute([$email, $hash, $name, $role]);
        } catch (PDOException $e) {
            error_log('[AUTH_register] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function login(): void
    {
        $rate = Helpers::config('security.rate_limit.login');
        Helpers::rateLimit('login', $rate['max_attempts'], $rate['decay_seconds']);

        $data = Helpers::jsonInput();
        $email = filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $password = $data['password'] ?? '';

        if (!$email || !$password) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT id, password, role, name, totp_enabled, totp_secret FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            Helpers::jsonResponse(['error' => 'invalid_credentials'], 401);
        }

        if ((int) ($user['totp_enabled'] ?? 0) === 1) {
            $token = trim((string) ($data['totp_token'] ?? ''));
            if ($token === '') {
                Helpers::jsonResponse(['error' => 'totp_required'], 401);
            }

            $window = (int) Helpers::config('two_factor.window', 1);
            if (empty($user['totp_secret'])) {
                Helpers::jsonResponse(['error' => 'server_error'], 500);
            }

            if (!Totp::verify((string) $user['totp_secret'], $token, $window)) {
                Helpers::jsonResponse(['error' => 'totp_invalid'], 401);
            }
        }

        Helpers::clearRateLimit('login');
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['name'] = $user['name'];

        Helpers::jsonResponse([
            'status' => 'ok',
            'user' => [
                'id' => (int) $user['id'],
                'email' => $email,
                'name' => $user['name'],
                'role' => $user['role'],
                'totp_enabled' => (bool) $user['totp_enabled'],
            ],
        ]);
    }

    public function logout(): void
    {
        Helpers::requireAuth();
        session_unset();
        session_destroy();
        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function profile(): void
    {
        Helpers::requireAuth();

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT id, email, name, role, created_at, last_login, totp_enabled FROM users WHERE id = ?');
        $stmt->execute([Helpers::currentUserId()]);
        $user = $stmt->fetch();

        if (!$user) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        $user['totp_enabled'] = (bool) ($user['totp_enabled'] ?? false);

        Helpers::jsonResponse(['user' => $user]);
    }
}
