<?php

namespace App\Controllers;

use App\Support\Helpers;
use App\Support\Totp;
use PDO;

class TwoFactorController
{
    public function setup(): void
    {
        Helpers::requireAuth();

    $pdo = Helpers::pdo();
    $stmt = $pdo->prepare('SELECT email, totp_enabled FROM users WHERE id = ?');
    $stmt->execute([Helpers::currentUserId()]);
    $user = $stmt->fetch();
        if (!$user) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        if ((int) $user['totp_enabled'] === 1) {
            Helpers::jsonResponse(['error' => 'already_enabled'], 409);
        }

        $secret = Totp::generateSecret();
        $_SESSION['totp_secret_pending'] = $secret;

    $email = $user['email'] ?? 'user@assistme';

        $issuer = Helpers::config('two_factor.issuer', 'AssistMe');
        $uri = Totp::getProvisioningUri($secret, $email, $issuer);

        Helpers::jsonResponse([
            'secret' => $secret,
            'otpauth_uri' => $uri,
        ]);
    }

    public function enable(): void
    {
        Helpers::requireAuth();
        $pendingSecret = $_SESSION['totp_secret_pending'] ?? null;
        if (!$pendingSecret) {
            Helpers::jsonResponse(['error' => 'setup_required'], 400);
        }

        $payload = Helpers::jsonInput();
        $code = trim((string) ($payload['code'] ?? ''));
        if ($code === '') {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $window = (int) Helpers::config('two_factor.window', 1);
        if (!Totp::verify($pendingSecret, $code, $window)) {
            Helpers::jsonResponse(['error' => 'totp_invalid'], 401);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('UPDATE users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?');
        $stmt->execute([$pendingSecret, Helpers::currentUserId()]);
        unset($_SESSION['totp_secret_pending']);

        Helpers::logEvent('2fa_enabled', 'TOTP attivato', null);
        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function disable(): void
    {
        Helpers::requireAuth();

        $payload = Helpers::jsonInput();
        $code = trim((string) ($payload['code'] ?? ''));
        if ($code === '') {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT totp_secret, totp_enabled FROM users WHERE id = ?');
        $stmt->execute([Helpers::currentUserId()]);
        $user = $stmt->fetch();
        if (!$user || (int) $user['totp_enabled'] === 0) {
            Helpers::jsonResponse(['error' => 'not_enabled'], 400);
        }

        $window = (int) Helpers::config('two_factor.window', 1);
        if (!Totp::verify((string) $user['totp_secret'], $code, $window)) {
            Helpers::jsonResponse(['error' => 'totp_invalid'], 401);
        }

        $update = $pdo->prepare('UPDATE users SET totp_secret = NULL, totp_enabled = 0 WHERE id = ?');
        $update->execute([Helpers::currentUserId()]);
        Helpers::logEvent('2fa_disabled', 'TOTP disattivato', null);

        Helpers::jsonResponse(['status' => 'ok']);
    }
}
