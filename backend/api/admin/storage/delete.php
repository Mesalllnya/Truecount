<?php

/**
 * DELETE /admin/storage/{fileId}
 *
 * Hapus file pribadi admin dari disk dan database.
 *
 * Headers:
 *   Authorization: Bearer <token admin>
 *
 * Response 200:
 *   { "message": "File berhasil dihapus." }
 */

require_once __DIR__ . '/../../../helpers/response.php';
require_once __DIR__ . '/../../../middleware/auth.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../services/crypto/FileEncryptionService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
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
    $deleted = FileEncryptionService::deleteById(
        (int) $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );
} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    if (str_contains($e->getMessage(), 'tidak ditemukan')) {
        jsonResponse(['error' => $e->getMessage()], 404);
    }

    error_log('Admin storage delete failed: ' . $e->getMessage());
    jsonResponse(['error' => 'Gagal menghapus file.'], 500);
} catch (Throwable $e) {
    error_log('Admin storage delete failed: ' . $e->getMessage());
    jsonResponse(['error' => 'Gagal menghapus file.'], 500);
}

if (!$deleted) {
    jsonResponse(['error' => 'File tidak ditemukan atau tidak memiliki akses.'], 404);
}

jsonResponse(['message' => 'File berhasil dihapus.']);
