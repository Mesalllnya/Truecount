<?php

/**
 * GET /voice-messages/{id}/download
 *
 * Unduh file pesan suara dalam bentuk terenkripsi / obfuscated (audio radio rusak).
 * File tetap berformat audio valid sehingga dapat dibuka oleh media player eksternal,
 * namun isinya berupa suara tidak jelas / seperti radio rusak.
 *
 * Hanya pengirim atau penerima (admin) yang berhak mengunduh file terenkripsi ini.
 */

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/crypto/FileEncryptionService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

$authUser = requireAdmin();
$adminId  = (int) ($authUser['sub'] ?? 0);

$voiceMessageId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($adminId <= 0 || !$voiceMessageId || $voiceMessageId <= 0) {
    jsonResponse(['error' => 'Parameter tidak valid.'], 422);
}

$db = getDB();

$stmt = $db->prepare(
    "SELECT
        vm.id,
        vm.sender_id,
        vm.file_id,
        ef.mime_type
     FROM voice_messages vm
     INNER JOIN encrypted_files ef
        ON ef.id = vm.file_id
     WHERE vm.id = :message_id
       AND (vm.recipient_id = :recipient_id OR vm.sender_id = :sender_id)
     LIMIT 1"
);

$stmt->execute([
    ':message_id'   => $voiceMessageId,
    ':recipient_id' => $adminId,
    ':sender_id'    => $adminId,
]);

$message = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$message) {
    jsonResponse([
        'error' => 'Voice message tidak ditemukan atau akses ditolak.'
    ], 404);
}

try {
    // Pemilik file di tabel encrypted_files adalah pengirim.
    $audio = FileEncryptionService::getObfuscatedAudioById(
        (int) $message['file_id'],
        (int) $message['sender_id']
    );
} catch (Throwable $e) {
    error_log('Voice encrypted download failed: ' . $e->getMessage());

    jsonResponse([
        'error' => 'Gagal menyiapkan file audio terenkripsi.'
    ], 500);
}

$mimeToExt = [
    'audio/wav'   => 'wav',
    'audio/x-wav' => 'wav',
    'audio/webm'  => 'webm',
    'video/webm'  => 'webm',
    'audio/ogg'   => 'ogg',
    'audio/mpeg'  => 'mp3',
    'audio/mp4'   => 'm4a',
    'video/mp4'   => 'm4a',
    'audio/aac'   => 'aac',
    'audio/flac'  => 'flac',
];

$rawMime = (string) ($audio['mime_type'] ?? '');
if (!isset($mimeToExt[$rawMime])) {
    jsonResponse(['error' => 'Format audio tidak didukung.'], 415);
}

$responseMimeType = match ($rawMime) {
    'video/webm'  => 'audio/webm',
    'video/mp4'   => 'audio/mp4',
    'audio/x-wav' => 'audio/wav',
    default       => $rawMime,
};

$ext      = $mimeToExt[$rawMime];
$filename = sprintf('voice-message-%d-encrypted.%s', (int) $voiceMessageId, $ext);

header('Content-Type: ' . $responseMimeType);
header('Content-Length: ' . strlen($audio['content']));
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Expose-Headers: Content-Disposition');

echo $audio['content'];
exit;
