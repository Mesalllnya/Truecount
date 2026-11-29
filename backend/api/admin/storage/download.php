<?php

/**
 * GET /admin/storage/{fileId}/download
 *
 * Unduh file pribadi admin lalu dekripsi otomatis.
 * Integritas diverifikasi (SHA-256 + AEAD) oleh FileEncryptionService.
 *
 * Headers:
 *   Authorization: Bearer <token admin>
 *
 * Response 200: isi file asli (Content-Disposition: attachment)
 */

require_once __DIR__ . '/../../../helpers/response.php';
require_once __DIR__ . '/../../../middleware/auth.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../services/crypto/FileEncryptionService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

$authUser = requireAdmin();
$adminId  = (int) ($authUser['sub'] ?? 0);

$fileId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if ($adminId <= 0) {
    jsonResponse(['error' => 'Identitas admin tidak valid.'], 401);
}

if (!$fileId || $fileId <= 0) {
    jsonResponse(['error' => 'ID file tidak valid.'], 422);
}

try {
    $file = FileEncryptionService::decryptById(
        (int) $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );
} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    $message = $e->getMessage();

    if (str_contains($message, 'tidak ditemukan') || str_contains($message, 'akses')) {
        jsonResponse(['error' => $message], 404);
    }

    if (str_contains($message, 'Integritas') || str_contains($message, 'Algoritma')) {
        jsonResponse(['error' => $message], 422);
    }

    error_log('Admin storage download failed: ' . $message);
    jsonResponse(['error' => 'Gagal mendekripsi file.'], 500);
} catch (Throwable $e) {
    error_log('Admin storage download failed: ' . $e->getMessage());
    jsonResponse(['error' => 'Gagal mendekripsi file.'], 500);
}

$originalName = (string) $file['original_name'];

// Fallback ASCII untuk browser lama; filename* membawa nama UTF-8 asli.
$fallbackName = preg_replace('/[^\x20-\x7E]/', '_', $originalName);
$fallbackName = str_replace(['"', '\\', '/'], '_', (string) $fallbackName);

if ($fallbackName === '') {
    $fallbackName = 'download';
}

header('Content-Type: ' . $file['mime_type']);
header('Content-Length: ' . strlen($file['content']));
header(
    'Content-Disposition: attachment; filename="' . $fallbackName . '"; '
    . "filename*=UTF-8''" . rawurlencode($originalName)
);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

echo $file['content'];
exit;
