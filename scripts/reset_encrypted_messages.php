#!/usr/bin/env php
<?php

/**
 * TrueCount - Reset ID & Data Tabel encrypted_messages
 *
 * Menghapus semua baris di `encrypted_messages`, mereset AUTO_INCREMENT
 * kembali ke 1, dan membersihkan file arsip di
 * `backend/storage/private/decrypted-messages/`.
 *
 * Penggunaan:
 *   php scripts/reset_encrypted_messages.php          -> dry-run (cek jumlah data)
 *   php scripts/reset_encrypted_messages.php --apply  -> eksekusi reset ke ID 1
 */

require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/../backend/helpers/storage.php';

$apply = in_array('--apply', array_slice($argv, 1), true);

try {
    $db = getDB();

    $count = (int) $db->query('SELECT COUNT(*) FROM encrypted_messages')->fetchColumn();
    $statusStmt = $db->prepare(
        "SELECT AUTO_INCREMENT
           FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'encrypted_messages'
          LIMIT 1"
    );
    $statusStmt->execute();
    $nextId = $statusStmt->fetchColumn();

    echo "[TrueCount] Database : " . DB_NAME . "\n";
    echo "[TrueCount] Jumlah pesan saat ini : {$count}\n";
    echo "[TrueCount] Next AUTO_INCREMENT   : " . ($nextId !== false ? $nextId : '-') . "\n\n";

    $archiveRoot = storagePath('private', 'decrypted-messages');
    $archiveFiles = [];
    if (is_dir($archiveRoot)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($archiveRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isFile() && $item->getFilename() !== '.gitkeep') {
                $archiveFiles[] = $item->getPathname();
            }
        }
    }

    echo "[TrueCount] File arsip lokal di decrypted-messages : " . count($archiveFiles) . "\n\n";

    if (!$apply) {
        echo "[DRY-RUN] Tidak ada data yang diubah.\n";
        echo "Jalankan dengan --apply untuk mereset ID kembali ke 1:\n";
        echo "  php scripts/reset_encrypted_messages.php --apply\n";
        exit(0);
    }

    // TRUNCATE menghapus seluruh isi tabel sekaligus mereset AUTO_INCREMENT = 1.
    $db->exec('TRUNCATE TABLE `encrypted_messages`');

    foreach ($archiveFiles as $filePath) {
        @unlink($filePath);
    }

    echo "[✓] Tabel `encrypted_messages` berhasil di-reset. ID pesan berikutnya dimulai dari 1.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "[✗] Gagal mereset encrypted_messages: " . $e->getMessage() . "\n");
    exit(1);
}
