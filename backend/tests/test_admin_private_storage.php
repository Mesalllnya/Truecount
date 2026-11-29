<?php

/**
 * Test: Admin Private Storage (issue #76)
 *
 * Menguji langsung FileEncryptionService tanpa HTTP:
 *   1. Upload/enkripsi ke folder admin-private/{adminId}/
 *   2. File di disk bukan plaintext, path sesuai admin
 *   3. Dekripsi mengembalikan isi asli
 *   4. Scope prefix menolak file kategori lain
 *   5. File yang diubah manual ditolak (integritas)
 *   6. Hapus menghapus file di disk + baris database
 *   7. Subfolder berbahaya (path traversal) ditolak
 *
 * Jalankan dari root proyek:
 *   php backend/tests/test_admin_private_storage.php
 */

require_once __DIR__ . '/../services/crypto/FileEncryptionService.php';
require_once __DIR__ . '/../helpers/storage.php';
require_once __DIR__ . '/../config/database.php';

$failures = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $failures;

    if ($condition) {
        echo "[OK]   {$label}\n";
        return;
    }

    $failures++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function expectException(string $label, callable $fn, string $needle = ''): void
{
    try {
        $fn();
        check($label, false, 'tidak ada exception');
    } catch (Throwable $e) {
        $ok = $needle === '' || str_contains($e->getMessage(), $needle);
        check($label, $ok, $e->getMessage());
    }
}

$db = getDB();

$stmt = $db->query(
    "SELECT id FROM users
     WHERE role = 'admin' AND is_active = 1
     ORDER BY id LIMIT 1"
);
$adminId = (int) ($stmt->fetchColumn() ?: 0);

if ($adminId <= 0) {
    fwrite(STDERR, "Tidak ada admin aktif di database. Test dibatalkan.\n");
    exit(1);
}

echo "Admin ID: {$adminId}\n\n";

$plaintext = "TrueCount admin private storage test\n"
    . bin2hex(random_bytes(32)) . "\n"
    . str_repeat('rahasia-', 100);

$tmpPath = tempnam(sys_get_temp_dir(), 'tc_admin_storage_');

if ($tmpPath === false || file_put_contents($tmpPath, $plaintext) === false) {
    fwrite(STDERR, "Gagal membuat file sementara.\n");
    exit(1);
}

$subdir = FileEncryptionService::adminStorageDir($adminId);
$fileId = null;
$storedPath = null;

check('adminStorageDir() memakai folder per admin', $subdir === "admin-private/{$adminId}", $subdir);

try {
    $fileId = FileEncryptionService::encryptAndStore(
        $adminId,
        $tmpPath,
        'rahasia admin.txt',
        $subdir
    );

    check('encryptAndStore() mengembalikan file ID', $fileId > 0, (string) $fileId);

    $stmt = $db->prepare(
        "SELECT stored_path, storage_dir, algorithm, file_hash, file_size, mime_type
         FROM encrypted_files WHERE id = :id AND user_id = :user_id"
    );
    $stmt->execute([':id' => $fileId, ':user_id' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    check('baris database tersimpan', (bool) $row);

    if (!$row) {
        throw new RuntimeException('Baris encrypted_files tidak ditemukan; test dihentikan.');
    }

    check('storage_dir sesuai admin', ($row['storage_dir'] ?? '') === $subdir, (string) ($row['storage_dir'] ?? ''));
    check('algoritma non-audio = chacha20', ($row['algorithm'] ?? '') === 'chacha20', (string) ($row['algorithm'] ?? ''));
    check('ukuran plaintext tercatat', (int) ($row['file_size'] ?? 0) === strlen($plaintext));

    $storedPath = storagePath('private', 'admin-private', (string) $adminId, $row['stored_path']);

    check('file ada di folder admin-private/{adminId}', is_file($storedPath), $storedPath);

    $storedBytes = file_get_contents($storedPath);
    check('isi disk bukan plaintext', $storedBytes !== $plaintext);
    check('isi disk tidak mengandung potongan plaintext', !str_contains((string) $storedBytes, 'rahasia-'));
    check('SHA-256 disk sama dengan metadata', hash('sha256', (string) $storedBytes) === ($row['file_hash'] ?? ''));

    $decrypted = FileEncryptionService::decryptById(
        $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );

    check('dekripsi mengembalikan isi asli', $decrypted['content'] === $plaintext);
    check('nama asli dipertahankan', $decrypted['original_name'] === 'rahasia admin.txt', $decrypted['original_name']);
    check('mime type terdeteksi', $decrypted['mime_type'] === 'text/plain', $decrypted['mime_type']);

    expectException(
        'scope prefix lain ditolak',
        static fn() => FileEncryptionService::decryptById(
            $fileId,
            $adminId,
            'candidate-photos/'
        ),
        'tidak ditemukan'
    );

    $metadata = FileEncryptionService::metadataById(
        $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );

    check('metadataById mengembalikan metadata', $metadata['id'] === $fileId);
    check('metadata tidak membocorkan isi', !isset($metadata['content']));

    // Rusak satu byte di tengah ciphertext → harus ditolak.
    $tampered = $storedBytes;
    $index = intdiv(strlen($tampered), 2);
    $tampered[$index] = chr(ord($tampered[$index]) ^ 0xFF);
    file_put_contents($storedPath, $tampered);

    expectException(
        'file tampered ditolak',
        static fn() => FileEncryptionService::decryptById(
            $fileId,
            $adminId,
            FileEncryptionService::ADMIN_SUBDIR . '/'
        ),
        'Integritas'
    );

    // Kembalikan byte asli supaya delete menguji file yang valid.
    file_put_contents($storedPath, $storedBytes);

    $deleted = FileEncryptionService::deleteById(
        $fileId,
        $adminId,
        FileEncryptionService::ADMIN_SUBDIR . '/'
    );

    check('deleteById mengembalikan true', $deleted === true);
    clearstatcache(true, $storedPath); // hapus stat-cache proses
    check('file terhapus dari disk', !is_file($storedPath));

    $stmt = $db->prepare('SELECT COUNT(*) FROM encrypted_files WHERE id = :id');
    $stmt->execute([':id' => $fileId]);
    check('baris database terhapus', (int) $stmt->fetchColumn() === 0);
    $fileId = null;

    expectException(
        'subfolder path traversal ditolak',
        static fn() => FileEncryptionService::encryptAndStore(
            $adminId,
            $tmpPath,
            'x.txt',
            '../etc'
        ),
        'tidak valid'
    );

    expectException(
        'subfolder absolut ditolak',
        static fn() => FileEncryptionService::encryptAndStore(
            $adminId,
            $tmpPath,
            'x.txt',
            'C:/Windows'
        ),
        'tidak valid'
    );

} catch (Throwable $e) {
    $failures++;
    echo "[FAIL] test berhenti: {$e->getMessage()}\n";
} finally {
    // Bersihkan sisa kalau ada langkah yang gagal di tengah jalan.
    if ($fileId !== null) {
        try {
            FileEncryptionService::deleteById(
                $fileId,
                $adminId,
                FileEncryptionService::ADMIN_SUBDIR . '/'
            );
        } catch (Throwable $e) {
            // abaikan
        }
    }

    if (is_string($storedPath) && is_file($storedPath)) {
        @unlink($storedPath);
    }

    @unlink($tmpPath);
}

echo "\n";

if ($failures > 0) {
    echo "GAGAL: {$failures} pemeriksaan tidak lolos.\n";
    exit(1);
}

echo "SEMUA TEST LOLOS.\n";
