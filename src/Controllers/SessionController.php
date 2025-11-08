<?php

namespace App\Controllers;

use App\Services\RemoteAgentService;
use App\Support\Helpers;
use PDO;
use PDOException;

class SessionController
{
    public function start(): void
    {
        Helpers::requireAuth(['technician', 'admin']);
        $payload = Helpers::jsonInput();

        $ticketId = (int) ($payload['ticket_id'] ?? 0);
        $deviceId = (int) ($payload['device_id'] ?? 0);
        $consent = $payload['consent'] ?? 'no';
        $consentNote = trim($payload['consent_note'] ?? '');

        Helpers::requireConsentFlag($consent);

        if (!$ticketId || !$deviceId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $sessionId = null;
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT t.id, t.status, t.user_id, d.id AS device_id FROM tickets t JOIN devices d ON t.device_id = d.id WHERE t.id = ? AND d.id = ? FOR UPDATE');
            $stmt->execute([$ticketId, $deviceId]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'ticket_or_device_not_found'], 404);
            }

            if ($row['status'] === 'closed') {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'ticket_closed'], 409);
            }

            $roomId = bin2hex(random_bytes(16));
            $consentLog = 'consent: yes at ' . gmdate('c');
            if ($consentNote !== '') {
                $consentLog .= ' note: ' . $consentNote;
            }

            $stmt = $pdo->prepare('INSERT INTO sessions (ticket_id, tech_id, device_id, room_id, started_at, consent_log) VALUES (?, ?, ?, ?, NOW(), ?)');
            $stmt->execute([$ticketId, Helpers::currentUserId(), $deviceId, $roomId, $consentLog]);
            $sessionId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ?')->execute(['in_progress', $ticketId]);

            Helpers::logEvent('session_started', sprintf('Sessione avviata da %d', Helpers::currentUserId()), $sessionId);

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SESSION_start] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        $remoteAgentConfig = Helpers::config('remote_agent', []);
        $remoteAgentResponse = null;

        if (is_array($remoteAgentConfig) && !empty($remoteAgentConfig['enabled'])) {
            $sessionContext = [
                'id' => $sessionId,
                'ticket_id' => $ticketId,
                'device_id' => $deviceId,
                'room_id' => $roomId,
                'operator' => Helpers::currentUserId(),
            ];

            $agentProvision = RemoteAgentService::provisionToken($sessionContext);

            $remoteAgentResponse = [
                'vendor' => $remoteAgentConfig['vendor'] ?? null,
                'host' => $remoteAgentConfig['host'] ?? null,
                'port' => $remoteAgentConfig['port'] ?? null,
            ];

            if ($agentProvision) {
                $remoteAgentResponse['token'] = $agentProvision['token'] ?? null;
                if (isset($agentProvision['expires_at'])) {
                    $remoteAgentResponse['expires_at'] = $agentProvision['expires_at'];
                }
                if (isset($agentProvision['connection_url'])) {
                    $remoteAgentResponse['connection_url'] = $agentProvision['connection_url'];
                }
                if (!empty($agentProvision['extra'])) {
                    $remoteAgentResponse['extra'] = $agentProvision['extra'];
                }
            }
        }

        Helpers::jsonResponse([
            'status' => 'ok',
            'room' => $roomId,
            'session_id' => $sessionId ?? null,
            'signalling' => [
                'endpoint' => '/api/signalling',
                'websocket_url' => Helpers::config('webrtc.websocket_url'),
                'token_endpoint' => '/api/signalling/token',
            ],
            'webrtc' => [
                'stun' => Helpers::config('webrtc.stun_servers', []),
                'turn' => Helpers::config('webrtc.turn_servers', []),
            ],
            'remote_agent' => $remoteAgentResponse,
        ]);
    }

    public function end(array $params): void
    {
        Helpers::requireAuth(['technician', 'admin']);
        $sessionId = (int) ($params['id'] ?? 0);

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('UPDATE sessions SET ended_at = NOW() WHERE id = ? AND tech_id = ?');
        $stmt->execute([$sessionId, Helpers::currentUserId()]);

        if ($stmt->rowCount() === 0) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        Helpers::logEvent('session_ended', sprintf('Sessione chiusa da %d', Helpers::currentUserId()), $sessionId);

        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function list(): void
    {
        Helpers::requireAuth();
        $pdo = Helpers::pdo();

        if (Helpers::currentUserRole() === 'client') {
            $stmt = $pdo->prepare('SELECT s.*, t.subject FROM sessions s JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ? ORDER BY s.started_at DESC');
            $stmt->execute([Helpers::currentUserId()]);
            $sessions = $stmt->fetchAll();
        } else {
            $stmt = $pdo->prepare('SELECT s.*, t.subject, u.name AS client_name FROM sessions s JOIN tickets t ON s.ticket_id = t.id JOIN users u ON t.user_id = u.id WHERE s.tech_id = ? ORDER BY s.started_at DESC');
            $stmt->execute([Helpers::currentUserId()]);
            $sessions = $stmt->fetchAll();
        }

        Helpers::jsonResponse(['sessions' => $sessions]);
    }
}
