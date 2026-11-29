<?php

/**
 * GET /admin/storage/list
 *
 * Daftar file pribadi milik admin yang sedang login.
 * Hanya metadata — isi file tetap terenkripsi di disk.
 *
 * Headers:
 *   Authorization: Bearer <token admin>
 *
 * Response 200:
 *   {
 *     "files": [ { id, original_name, file_size, mime_type, algorithm, uploaded_at } ],
 *     "total": 3,
 *     "total_size": 123456,
 *     "storage_dir": "admin-private/79",
 *     "usage": { "used": 123456, "quota": 52428800, "remaining": 52305344, "files": 3 }
 *   }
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

if ($adminId <= 0) {
    jsonResponse(['error' => 'Identitas admin tidak valid.'], 401);
}

$db = getDB();

// Prefix dengan '/' supaya folder lain yang namanya mirip tidak ikut terbaca.
$prefix = FileEncryptionService::ADMIN_SUBDIR . '/%';

$stmt = $db->prepare(
    "SELECT
        id,
        original_name,
        storage_dir,
        algorithm,
        file_size,
        mime_type,
        uploaded_at
     FROM encrypted_files
     WHERE user_id = :user_id
       AND storage_dir LIKE :prefix
     ORDER BY uploaded_at DESC, id DESC"
);

$stmt->execute([
    ':user_id' => $adminId,
    ':prefix'  => $prefix
]);

$files = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $files[] = [
        'id'            => (int) $row['id'],
        'original_name' => $row['original_name'],
        'storage_dir'   => $row['storage_dir'],
        'algorithm'     => $row['algorithm'],
        'file_size'     => (int) $row['file_size'],
        'mime_type'     => $row['mime_type'],
        'uploaded_at'   => $row['uploaded_at']
    ];
}

$totalSize = 0;
foreach ($files as $item) {
    $totalSize += $item['file_size'];
}

jsonResponse([
    'files'       => $files,
    'total'       => count($files),
    'total_size'  => $totalSize,
    'storage_dir' => FileEncryptionService::adminStorageDir($adminId),
    'usage'       => FileEncryptionService::adminStorageUsage($adminId)
]);
