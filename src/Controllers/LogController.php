<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;

class LogController
{
    public function sessionLogs(array $params): void
    {
        Helpers::requireAuth();
        $sessionId = (int) ($params['id'] ?? 0);
        if (!$sessionId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT s.id, s.tech_id, t.user_id FROM sessions s JOIN tickets t ON s.ticket_id = t.id WHERE s.id = ?');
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

        if (in_array($role, ['technician', 'admin'], true) && (int) $session['tech_id'] !== $userId && $role !== 'admin') {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        $logsStmt = $pdo->prepare('SELECT type, message, created_at FROM logs WHERE session_id = ? ORDER BY created_at ASC');
        $logsStmt->execute([$sessionId]);
        $logs = $logsStmt->fetchAll();

        Helpers::jsonResponse(['logs' => $logs]);
    }
}
