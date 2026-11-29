<?php

/**
 * POST /admin/storage/upload
 *
 * Upload file ke penyimpanan pribadi admin.
 * File otomatis dienkripsi oleh FileEncryptionService:
 *   - Audio → AudioObfuscationService (header dipertahankan, samples di-XOR)
 *   - Non-audio → ChaCha20-Poly1305 (AAD terikat ke user_id)
 *
 * Multipart/form-data:
 *   file (wajib) - maksimal 20 MB
 *
 * Headers:
 *   Authorization: Bearer <token admin>
 *
 * Penyimpanan: storage/private/admin-private/{adminId}/
 *
 * Response 201:
 *   { "message": "...", "file": { id, original_name, file_size, ..., usage: {...} } }
 *
 * Response 413: kuota penyimpanan pribadi (50 MB per admin) tidak cukup.
 */

require_once __DIR__ . '/../../../helpers/response.php';
require_once __DIR__ . '/../../../middleware/auth.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../services/crypto/FileEncryptionService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

$authUser = requireAdmin();
$adminId  = (int) ($authUser['sub'] ?? 0);

if ($adminId <= 0) {
    jsonResponse(['error' => 'Identitas admin tidak valid.'], 401);
}

if (!isset($_FILES['file'])) {
    // Request body terpotong oleh `post_max_size` PHP → $_FILES & $_POST kosong.
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMax       = iniBytes(ini_get('post_max_size'));

    if ($contentLength > 0 && ($postMax === 0 || $contentLength > $postMax)) {
        jsonResponse([
            'error' => sprintf(
                'Ukuran file melebihi batas upload server (%s). Maksimal 20 MB per file.',
                formatBytes($postMax > 0 ? $postMax : FileEncryptionService::MAX_FILE_SIZE)
            )
        ], 413);
    }

    jsonResponse(['error' => 'File wajib disertakan pada field "file".'], 422);
}

$file = $_FILES['file'];

if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $message = match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
        UPLOAD_ERR_INI_SIZE,
        UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas upload server.',
        UPLOAD_ERR_PARTIAL   => 'File hanya terunggah sebagian.',
        UPLOAD_ERR_NO_FILE   => 'File belum dipilih.',
        default              => 'Terjadi kesalahan saat mengunggah file.'
    };

    jsonResponse(['error' => $message], 422);
}

if (
    !isset($file['tmp_name'], $file['size'], $file['name']) ||
    !is_uploaded_file($file['tmp_name'])
) {
    jsonResponse(['error' => 'File upload tidak valid.'], 422);
}

if ($file['size'] <= 0) {
    jsonResponse(['error' => 'File kosong.'], 422);
}

if ($file['size'] > FileEncryptionService::MAX_FILE_SIZE) {
    jsonResponse(['error' => 'Ukuran file maksimal 20 MB.'], 422);
}

// Kuota penyimpanan pribadi: 50 MB per akun admin.
$usage = FileEncryptionService::adminStorageUsage($adminId);

if ($file['size'] > $usage['remaining']) {
    jsonResponse([
        'error'     => sprintf(
            'Kuota penyimpanan tidak cukup. Sisa kuota %s, file ini %s.',
            formatBytes($usage['remaining']),
            formatBytes($file['size'])
        ),
        'used'      => $usage['used'],
        'quota'     => $usage['quota'],
        'remaining' => $usage['remaining']
    ], 413);
}

try {
    $fileId = FileEncryptionService::encryptAndStore(
        $adminId,
        $file['tmp_name'],
        (string) $file['name'],
        FileEncryptionService::adminStorageDir($adminId)
    );

    $metadata = FileEncryptionService::metadataById(
        $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );

    $metadata['usage'] = FileEncryptionService::adminStorageUsage($adminId);

    jsonResponse([
        'message' => 'File berhasil diunggah dan dienkripsi.',
        'file'    => $metadata
    ], 201);

} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Admin storage upload failed: ' . $e->getMessage());
    jsonResponse(['error' => 'Gagal menyimpan file terenkripsi.'], 500);
}

/**
 * Format byte ke KB/MB untuk pesan error.
 */
function formatBytes(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return sprintf('%.1f MB', $bytes / (1024 * 1024));
    }

    if ($bytes >= 1024) {
        return sprintf('%.1f KB', $bytes / 1024);
    }

    return $bytes . ' B';
}

/**
 * Konversi nilai php.ini bertipe ukuran ("25M", "8M", "0") ke byte.
 */
function iniBytes(string $value): int
{
    $value = trim($value);

    if ($value === '' || $value === '-1') {
        return 0;
    }

    $unit = strtolower(substr($value, -1));
    $number = (float) $value;

    return (int) match ($unit) {
        'g'    => $number * 1024 * 1024 * 1024,
        'm'    => $number * 1024 * 1024,
        'k'    => $number * 1024,
        default => $number,
    };
}
