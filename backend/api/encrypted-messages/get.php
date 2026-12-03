<?php

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/crypto/EncryptedMessageService.php';

$authUser = requireAuth();

$userId = (int) ($authUser['sub'] ?? 0);

if ($userId <= 0) {
    jsonResponse(['error' => 'Identitas user tidak valid.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

$messageId = (int) ($_GET['id'] ?? 0);

if ($messageId <= 0) {
    jsonResponse(['error' => 'ID pesan tidak valid.'], 400);
}

// Ambil key dari HTTP header.
$vigenereKey = $_SERVER['HTTP_X_VIGENERE_KEY'] ?? '';

if (!is_string($vigenereKey)) {
    jsonResponse(['error' => 'Key Vigenere tidak valid.'], 400);
}

try {
    $result = EncryptedMessageService::decryptAndArchiveById(
        $messageId,
        $userId,
        $vigenereKey
    );

    jsonResponse([
        'success' => true,
        'message' => 'Pesan berhasil didekripsi dan disimpan ke folder arsip.',
        'data' => [
            'id'            => $result['id'],
            'algorithm'     => $result['algorithm'],
            'plaintext'     => $result['plaintext'],
            'storage_dir'   => $result['storage_dir'],
            'file_name'     => $result['file_name'],
            'relative_path' => $result['relative_path'],
            'decrypted_at'  => $result['decrypted_at'],
            'decrypt_count' => $result['decrypt_count'],
        ]
    ]);

} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 400);

} catch (RuntimeException $e) {
    jsonResponse(['error' => $e->getMessage()], 404);
}
