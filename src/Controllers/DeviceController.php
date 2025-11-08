<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;
use PDOException;

class DeviceController
{
    public function register(): void
    {
    Helpers::requireAuth(['client', 'technician', 'admin']);
        $data = Helpers::jsonInput();

        $name = Helpers::sanitizeString($data['name'] ?? '');
        $deviceToken = Helpers::sanitizeString($data['device_token'] ?? '');
        $ownerId = Helpers::currentUserId();

        if (Helpers::currentUserRole() !== 'client') {
            $ownerId = (int) ($data['user_id'] ?? 0) ?: $ownerId;
        }

        if (!$name || strlen($deviceToken) < 16 || !$ownerId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        try {
            if ($ownerId !== Helpers::currentUserId()) {
                $check = $pdo->prepare('SELECT id FROM users WHERE id = ?');
                $check->execute([$ownerId]);
                if (!$check->fetch()) {
                    Helpers::jsonResponse(['error' => 'owner_not_found'], 404);
                }
            }

            $stmt = $pdo->prepare('INSERT INTO devices (user_id, name, device_token, registered_at, status) VALUES (?, ?, ?, NOW(), ?)');
            $stmt->execute([
                $ownerId,
                $name,
                $deviceToken,
                'offline',
            ]);

            Helpers::logEvent('device_registered', sprintf('Dispositivo %s registrato da utente %d per utente %d', $name, Helpers::currentUserId(), $ownerId));
        } catch (PDOException $e) {
            error_log('[DEVICE_register] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function list(): void
    {
        Helpers::requireAuth();
        $pdo = Helpers::pdo();

        if (Helpers::currentUserRole() === 'client') {
            $stmt = $pdo->prepare('SELECT id, name, device_token, registered_at, last_seen, status FROM devices WHERE user_id = ? ORDER BY registered_at DESC');
            $stmt->execute([Helpers::currentUserId()]);
            $devices = $stmt->fetchAll();
        } else {
            $stmt = $pdo->query('SELECT d.id, d.name, d.device_token, d.registered_at, d.last_seen, d.status, u.name AS owner_name FROM devices d JOIN users u ON d.user_id = u.id ORDER BY d.registered_at DESC');
            $devices = $stmt->fetchAll();
        }

        Helpers::jsonResponse(['devices' => $devices]);
    }

    public function heartbeat(): void
    {
        $data = Helpers::jsonInput();
        $token = Helpers::sanitizeString($data['device_token'] ?? '');
        if (!$token) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('UPDATE devices SET last_seen = NOW(), status = ? WHERE device_token = ?');
        $stmt->execute(['online', $token]);

        if ($stmt->rowCount() === 0) {
            Helpers::jsonResponse(['error' => 'device_not_found'], 404);
        }

        Helpers::jsonResponse(['status' => 'ok']);
    }
}
