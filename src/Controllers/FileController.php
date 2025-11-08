<?php

namespace App\Controllers;

use App\Support\Helpers;
use PDO;

class FileController
{
    private const MAX_FILE_SIZE = 20_000_000; // 20 MB

    public function upload(): void
    {
        Helpers::requireAuth();
        $sessionId = (int) ($_POST['session_id'] ?? 0);

        if (!$sessionId || !isset($_FILES['file'])) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $session = $this->authorizeSession($pdo, $sessionId);

        $file = $_FILES['file'];
        if (!is_uploaded_file($file['tmp_name'] ?? '')) {
            Helpers::jsonResponse(['error' => 'invalid_upload'], 400);
        }

        if (($file['size'] ?? 0) > self::MAX_FILE_SIZE) {
            Helpers::jsonResponse(['error' => 'file_too_large'], 413);
        }

        $storedName = bin2hex(random_bytes(16));
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        if ($extension) {
            $storedName .= '.' . strtolower($extension);
        }

        $targetDir = __DIR__ . '/../../storage/files';
        $targetPath = realpath($targetDir) ?: $targetDir;
        if (!is_dir($targetPath) && !mkdir($targetPath, 0755, true) && !is_dir($targetPath)) {
            Helpers::jsonResponse(['error' => 'server_error'], 500);
        }

        $destination = $targetPath . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            Helpers::jsonResponse(['error' => 'upload_failed'], 500);
        }

        Helpers::scanFileForMalware($destination);
        $hash = hash_file('sha256', $destination) ?: null;

        $stmt = $pdo->prepare('INSERT INTO files (session_id, uploader_id, original_name, stored_name, mime_type, size, sha256, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
        $stmt->execute([
            $sessionId,
            Helpers::currentUserId(),
            $file['name'],
            $storedName,
            $file['type'] ?? 'application/octet-stream',
            $file['size'],
            $hash,
        ]);

        Helpers::logEvent('file_upload', sprintf('File %s caricato da %d', $file['name'], Helpers::currentUserId()), $sessionId);

        Helpers::jsonResponse([
            'status' => 'ok',
            'file_id' => (int) $pdo->lastInsertId(),
        ]);
    }

    public function download(array $params): void
    {
        Helpers::requireAuth();
        $fileId = (int) ($params['id'] ?? 0);
        if (!$fileId) {
            Helpers::jsonResponse(['error' => 'validation_failed'], 422);
        }

        $pdo = Helpers::pdo();
        $stmt = $pdo->prepare('SELECT f.*, s.tech_id, t.user_id FROM files f JOIN sessions s ON f.session_id = s.id JOIN tickets t ON s.ticket_id = t.id WHERE f.id = ?');
        $stmt->execute([$fileId]);
        $file = $stmt->fetch();
        if (!$file) {
            Helpers::jsonResponse(['error' => 'not_found'], 404);
        }

        $role = Helpers::currentUserRole();
        $userId = Helpers::currentUserId();
        if ($role === 'client' && (int) $file['user_id'] !== $userId) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        if ($role === 'technician' && (int) $file['tech_id'] !== $userId) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        $targetDir = __DIR__ . '/../../storage/files';
        $filePath = realpath($targetDir . DIRECTORY_SEPARATOR . $file['stored_name']);
        if (!$filePath || !is_file($filePath)) {
            Helpers::jsonResponse(['error' => 'file_missing'], 410);
        }

        Helpers::logEvent('file_download', sprintf('File %s scaricato da %d', $file['original_name'], Helpers::currentUserId()), (int) $file['session_id']);

        header('Content-Type: ' . $file['mime_type']);
        header('Content-Length: ' . $file['size']);
        header('Content-Disposition: attachment; filename="' . basename($file['original_name']) . '"');
        readfile($filePath);
        exit;
    }

    private function authorizeSession(PDO $pdo, int $sessionId): array
    {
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

        if ($role === 'technician' && (int) $session['tech_id'] !== $userId) {
            Helpers::jsonResponse(['error' => 'forbidden'], 403);
        }

        return $session;
    }
}
