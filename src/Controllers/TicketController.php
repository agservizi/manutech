<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;
use PDOException;

class TicketController
{
    public function create(): void
    {
        Helpers::requireAuth(['client', 'admin']);
        $payload = Helpers::jsonInput();

        $subject = Helpers::sanitizeString($payload['subject'] ?? '');
        $description = trim($payload['description'] ?? '');
        $deviceId = (int) ($payload['device_id'] ?? 0);

        if (!$subject || !$description || !$deviceId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT id FROM devices WHERE id = ? AND user_id = ?');
        $stmt->execute([$deviceId, Helpers::currentUserId()]);
        if (!$stmt->fetch()) {
            Helpers::jsonResponse(['error' => 'device_not_found'], 404);
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO tickets (user_id, device_id, subject, description, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                Helpers::currentUserId(),
                $deviceId,
                $subject,
                $description,
                'open',
            ]);

            Helpers::logEvent('ticket_opened', sprintf('Ticket %s creato da utente %d su device %d', $subject, Helpers::currentUserId(), $deviceId));
        } catch (PDOException $e) {
            error_log('[TICKET_create] ' . $e->getMessage());
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        Helpers::jsonResponse(['status' => 'ok']);
    }

    public function list(): void
    {
        Helpers::requireAuth();
        $pdo = Helpers::pdo();

        if (Helpers::currentUserRole() === 'client') {
            $stmt = $pdo->prepare('SELECT t.*, d.name AS device_name FROM tickets t JOIN devices d ON t.device_id = d.id WHERE t.user_id = ? ORDER BY t.created_at DESC');
            $stmt->execute([Helpers::currentUserId()]);
            $tickets = $stmt->fetchAll();
        } else {
            $stmt = $pdo->query('SELECT t.*, d.name AS device_name, u.name AS owner_name FROM tickets t JOIN devices d ON t.device_id = d.id JOIN users u ON t.user_id = u.id ORDER BY t.created_at DESC');
            $tickets = $stmt->fetchAll();
        }

        Helpers::jsonResponse(['tickets' => $tickets]);
    }

    public function updateStatus(array $params): void
    {
        Helpers::requireAuth(['technician', 'admin']);
        $ticketId = (int) ($params['id'] ?? 0);
        $payload = Helpers::jsonInput();
        $status = $payload['status'] ?? '';

        $allowed = ['open', 'in_progress', 'resolved', 'closed'];
        if (!in_array($status, $allowed, true)) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$status, $ticketId]);

        if ($stmt->rowCount() === 0) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        Helpers::logEvent('ticket_status', sprintf('Ticket %d aggiornato a %s da utente %d', $ticketId, $status, Helpers::currentUserId()));

        Helpers::jsonResponse(['status' => 'ok']);
    }
}
