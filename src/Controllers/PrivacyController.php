<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;
use PDOException;

class PrivacyController
{
    public function export(): void
    {
        Helpers::requireAuth();
        $targetId = Helpers::currentUserId();

        if (Helpers::currentUserRole() === 'admin') {
            $requested = (int) ($_GET['user_id'] ?? 0);
            if ($requested > 0) {
                $targetId = $requested;
            }
        }

        $pdo = Helpers::pdo();
        $userStmt = $pdo->prepare('SELECT id, email, name, role, created_at, last_login, gdpr_requested_at FROM users WHERE id = ?');
        $userStmt->execute([$targetId]);
        $user = $userStmt->fetch();

        if (!$user) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        if (Helpers::currentUserRole() !== 'admin' && (int) $user['id'] !== Helpers::currentUserId()) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        $payload = [
            'user' => $user,
            'devices' => $this->fetchAll($pdo, 'SELECT id, name, device_token, registered_at, last_seen, status FROM devices WHERE user_id = ?', [$targetId]),
            'tickets' => $this->fetchAll($pdo, 'SELECT id, device_id, subject, description, status, created_at, updated_at FROM tickets WHERE user_id = ?', [$targetId]),
            'sessions' => $this->fetchAll($pdo, 'SELECT s.id, s.ticket_id, s.tech_id, s.device_id, s.room_id, s.started_at, s.ended_at, s.consent_log FROM sessions s JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ?', [$targetId]),
            'logs' => $this->fetchAll($pdo, 'SELECT l.session_id, l.type, l.message, l.created_at FROM logs l JOIN sessions s ON l.session_id = s.id JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ?', [$targetId]),
            'files' => $this->fetchAll($pdo, 'SELECT f.id, f.original_name, f.stored_name, f.mime_type, f.size, f.sha256, f.created_at FROM files f JOIN sessions s ON f.session_id = s.id JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ?', [$targetId]),
            'signalling_messages' => $this->fetchAll($pdo, 'SELECT m.session_id, m.sender_role, m.type, m.payload, m.created_at FROM signalling_messages m JOIN sessions s ON m.session_id = s.id JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ?', [$targetId]),
        ];

    $this->recordPrivacyRequest($pdo, $targetId, 'export', 'completed', 'Export generato via API');
        Helpers::logEvent('gdpr_export', 'Export dati generata per utente ' . $targetId, null);

        Helpers::jsonResponse(['export' => $payload]);
    }

    public function delete(): void
    {
        Helpers::requireAuth();
        $payload = Helpers::jsonInput();
        $targetId = Helpers::currentUserId();

        if (Helpers::currentUserRole() === 'admin' && isset($payload['user_id'])) {
            $targetId = (int) $payload['user_id'];
        }

        if (!$targetId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        if (Helpers::currentUserRole() !== 'admin' && $targetId !== Helpers::currentUserId()) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        if (!Helpers::config('gdpr.allow_self_delete', true) && Helpers::currentUserRole() !== 'admin') {
            Helpers::jsonResponse(['error' => 'gdpr_disabled'], 403);
        }

        $pdo = Helpers::pdo();
        $pdo->beginTransaction();
        $requestId = null;

        try {
            $userStmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
            $userStmt->execute([$targetId]);
            if (!$userStmt->fetch()) {
                $pdo->rollBack();
                Helpers::jsonResponse(['error' => 'not_found'], 404);
            }

            $graceDays = (int) Helpers::config('gdpr.deletion_grace_days', 0);
            if ($graceDays > 0 && Helpers::currentUserRole() !== 'admin') {
                $requestId = $this->recordPrivacyRequest($pdo, $targetId, 'delete', 'pending', 'Richiesta pianificata');
                $pdo->prepare('UPDATE users SET gdpr_requested_at = NOW() WHERE id = ?')->execute([$targetId]);
                $pdo->commit();
                Helpers::logEvent('gdpr_delete_scheduled', 'Cancellazione pianificata per utente ' . $targetId, null);
                $availableAt = gmdate('c', time() + ($graceDays * 86400));
                Helpers::jsonResponse([
                    'status' => 'scheduled',
                    'grace_days' => $graceDays,
                    'available_at' => $availableAt,
                    'request_id' => $requestId,
                ], 202);
            }

            $files = $this->fetchAll($pdo, 'SELECT stored_name FROM files f JOIN sessions s ON f.session_id = s.id JOIN tickets t ON s.ticket_id = t.id WHERE t.user_id = ?', [$targetId]);

            $requestId = $this->recordPrivacyRequest($pdo, $targetId, 'delete', 'pending', 'Richiesta immediata');

            $deleteStmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $deleteStmt->execute([$targetId]);
            if ($requestId) {
                $updateReq = $pdo->prepare('UPDATE privacy_requests SET status = ?, processed_at = NOW() WHERE id = ?');
                $updateReq->execute(['completed', $requestId]);
            }
            $pdo->commit();

            $storageDir = realpath(__DIR__ . '/../../storage/files');
            if ($storageDir) {
                foreach ($files as $file) {
                    $path = $storageDir . DIRECTORY_SEPARATOR . $file['stored_name'];
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }
            }

            Helpers::logEvent('gdpr_delete', 'Dati utente ' . $targetId . ' rimossi', null);
            Helpers::jsonResponse(['status' => 'ok', 'request_id' => $requestId]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GDPR_delete] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }
    }

    private function fetchAll(PDO $pdo, string $query, array $params): array
    {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function recordPrivacyRequest(PDO $pdo, int $userId, string $type, string $status, ?string $notes = null): int
    {
        $processed = $status === 'pending' ? null : date('Y-m-d H:i:s');
        $stmt = $pdo->prepare('INSERT INTO privacy_requests (user_id, type, status, created_at, processed_at, notes) VALUES (?, ?, ?, NOW(), ?, ?)');
        $stmt->execute([$userId, $type, $status, $processed, $notes]);

        return (int) $pdo->lastInsertId();
    }
}
