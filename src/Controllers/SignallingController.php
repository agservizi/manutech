<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;
use PDOException;

class SignallingController
{
    public function publish(): void
    {
        Helpers::requireAuth();
        $payload = Helpers::jsonInput();
        $sessionId = (int) ($payload['session_id'] ?? 0);
        $type = Helpers::sanitizeString($payload['type'] ?? '');
        $data = $payload['data'] ?? null;

        if (!$sessionId || !$type || !is_array($data)) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $allowed = ['offer', 'answer', 'ice', 'control'];
        if (!in_array($type, $allowed, true)) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $session = $this->authorizeSession($pdo, $sessionId);

        try {
            $stmt = $pdo->prepare('INSERT INTO signalling_messages (session_id, sender_id, sender_role, type, payload, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $stmt->execute([
                $sessionId,
                Helpers::currentUserId(),
                Helpers::currentUserRole(),
                $type,
                json_encode($data),
            ]);
        } catch (PDOException $e) {
            error_log('[SIGNALLING_publish] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function fetch(array $params): void
    {
        Helpers::requireAuth();
        $sessionId = (int) ($params['id'] ?? 0);
        $afterId = (int) ($_GET['after'] ?? 0);
        if (!$sessionId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $this->authorizeSession($pdo, $sessionId);

        $stmt = $pdo->prepare('SELECT id, sender_role, type, payload, created_at FROM signalling_messages WHERE session_id = ? AND id > ? ORDER BY id ASC LIMIT 100');
        $stmt->execute([$sessionId, $afterId]);

        $messages = [];
        while ($row = $stmt->fetch()) {
            $row['payload'] = json_decode($row['payload'], true);
            $messages[] = $row;
        }

        Helpers::jsonResponse(['messages' => $messages]);
    }

    public function issueToken(): void
    {
        Helpers::requireAuth();
        $payload = Helpers::jsonInput();
        $sessionId = (int) ($payload['session_id'] ?? 0);
        if (!$sessionId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $session = $this->authorizeSession($pdo, $sessionId);

        $token = bin2hex(random_bytes(32));
        $ttl = (int) Helpers::config('signalling.token_ttl', 300);
        if ($ttl < 60) {
            $ttl = 60;
        }
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttl);

        $stmt = $pdo->prepare('INSERT INTO signalling_tokens (session_id, user_id, token, expires_at, created_at) VALUES (?, ?, ?, ?, NOW())');
        $stmt->execute([$sessionId, Helpers::currentUserId(), $token, $expiresAt]);

        Helpers::logEvent('signalling_token', 'Token generato per sessione ' . $sessionId, $sessionId);

        Helpers::jsonResponse([
            'token' => $token,
            'expires_at' => $expiresAt,
            'websocket_url' => Helpers::config('webrtc.websocket_url'),
            'session' => [
                'id' => $sessionId,
                'room_id' => $session['room_id'] ?? null,
            ],
        ]);
    }

    public function consumeToken(): void
    {
        Helpers::requireServiceKey();
        $payload = Helpers::jsonInput();
        $token = $payload['token'] ?? '';
        if (!is_string($token) || $token === '') {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
    $stmt = $pdo->prepare('SELECT st.id, st.session_id, st.user_id, st.expires_at, st.consumed_at, u.role, s.room_id FROM signalling_tokens st JOIN users u ON st.user_id = u.id JOIN sessions s ON st.session_id = s.id WHERE st.token = ? FOR UPDATE');
        $pdo->beginTransaction();

        try {
            $stmt->execute([$token]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'token_not_found'], 404);
            }

            if ($row['consumed_at']) {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'token_consumed'], 409);
            }

            if (strtotime((string) $row['expires_at']) < time()) {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'token_expired'], 410);
            }

            $update = $pdo->prepare('UPDATE signalling_tokens SET consumed_at = NOW() WHERE id = ?');
            $update->execute([$row['id']]);
            $pdo->commit();

            Helpers::logEvent('signalling_token_consumed', 'Token WebSocket consumato da utente ' . $row['user_id'], (int) $row['session_id']);

            Helpers::jsonResponse([
                'session_id' => (int) $row['session_id'],
                'user_id' => (int) $row['user_id'],
                'role' => $row['role'],
                'room_id' => $row['room_id'],
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SIGNALLING_consumeToken] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }
    }

    private function authorizeSession(PDO $pdo, int $sessionId): array
    {
        $stmt = $pdo->prepare('SELECT s.id, s.tech_id, s.room_id, t.user_id FROM sessions s JOIN tickets t ON s.ticket_id = t.id WHERE s.id = ?');
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch();
        if (!$session) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        $role = Helpers::currentUserRole();
        $userId = Helpers::currentUserId();

        if ($role === 'client' && (int) $session['user_id'] !== $userId) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        if ($role === 'technician' && (int) $session['tech_id'] !== $userId) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        return $session;
    }
}
