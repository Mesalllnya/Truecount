<?php

/**
 * POST /encrypted-messages/decrypt
 *
 * Dekripsi pesan teks berdasarkan ciphertext yang tersimpan di database.
 * Jika pesan menggunakan algoritma Vigenere, key Vigenere wajib disertakan.
 * Hasil dekripsi otomatis disimpan ke storage/private/decrypted-messages/{ownerId}/.
 *
 * Headers:
 *   Authorization: Bearer <token>
 *
 * Body JSON:
 *   {
 *     "ciphertext": "...",
 *     "vigenere_key": "KUNCI" (wajib jika ciphertext Vigenere)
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    jsonResponse(['error' => 'Format JSON tidak valid.'], 400);
}

$ciphertext  = $input['ciphertext'] ?? '';
$vigenereKey = $input['vigenere_key'] ?? ($_SERVER['HTTP_X_VIGENERE_KEY'] ?? '');

if (!is_string($ciphertext) || trim($ciphertext) === '') {
    jsonResponse(['error' => 'Ciphertext wajib diisi.'], 400);
}

if (!is_string($vigenereKey)) {
    jsonResponse(['error' => 'Key Vigenere tidak valid.'], 400);
}

try {
    $result = EncryptedMessageService::decryptAndArchiveByCiphertext(
        $ciphertext,
        $userId,
        $vigenereKey,
        $isAdmin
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
