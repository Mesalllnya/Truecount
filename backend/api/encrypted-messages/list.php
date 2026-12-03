<?php

/**
 * GET /encrypted-messages
 *
 * Daftar ID pesan terenkripsi milik user yang sedang login beserta status
 * penyimpanan hasil dekripsinya di folder storage/private/decrypted-messages/.
 *
 * Headers:
 *   Authorization: Bearer <token>
 *
 * Response 200:
 *   {
 *     "success": true,
 *     "messages": [ { id, algorithm, created_at, decrypted_storage_dir, decrypted_file_name, decrypted_relative_path, has_decrypted_file, last_decrypted_at, decrypt_count } ],
 *     "total": 1
 *   }
 */

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/crypto/EncryptedMessageService.php';

$authUser = requireAuth();
$userId   = (int) ($authUser['sub'] ?? 0);
$isAdmin  = ($authUser['role'] ?? '') === 'admin';

if ($userId <= 0) {
    jsonResponse(['error' => 'Identitas user tidak valid.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

try {
    $messages = EncryptedMessageService::listByUser($userId, $isAdmin);

    jsonResponse([
        'success'     => true,
        'messages'    => $messages,
        'total'       => count($messages),
        'storage_dir' => EncryptedMessageService::decryptedStorageDir($userId),
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 400);
}
