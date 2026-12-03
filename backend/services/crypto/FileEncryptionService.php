<?php

/**
 * File Encryption Service
 * TrueCount - Cryptography Module
 *
 * File audio disimpan menggunakan AudioObfuscationService:
 *   - Header format audio (WAV/WebM/OGG/dll.) dipertahankan agar file bisa
 *     dibuka oleh media player di luar aplikasi.
 *   - Audio samples di-XOR dengan keystream sehingga suara yang keluar
 *     berupa noise/distorsi — bukan audio asli.
 *   - Aplikasi TrueCount melakukan de-obfuscation saat playback sehingga
 *     suara asli dapat didengar.
 *
 * File non-audio (mis. foto kandidat) tetap menggunakan ChaCha20-Poly1305.
 */

require_once __DIR__ . '/ChaCha20Poly1305Service.php';
require_once __DIR__ . '/AudioObfuscationService.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/storage.php';

class FileEncryptionService
{
    private const ALGORITHM       = 'chacha20';
    private const ALGORITHM_AUDIO = 'audio_obfuscated';

    /**
     * Batas ukuran file (plaintext). Dibuat public agar endpoint bisa
     * menolak lebih awal dengan pesan yang sama.
     */
    public const MAX_FILE_SIZE = 20 * 1024 * 1024; // 20 MB

    /**
     * Folder default di bawah storage/private/.
     * Dipakai untuk file yang tidak punya kategori (mis. voice message).
     */
    private const DEFAULT_SUBDIR = 'encrypted-files';

    /**
     * Folder induk penyimpanan pribadi admin.
     * Tiap admin mendapat subfolder sendiri: admin-private/{userId}/
     * supaya file antar-admin terpisah secara visual di filesystem.
     */
    public const ADMIN_SUBDIR = 'admin-private';

    /**
     * Kuota penyimpanan pribadi per akun admin (50 MB).
     * Dihitung dari total file_size baris milik admin di admin-private/.
     */
    public const ADMIN_STORAGE_QUOTA = 50 * 1024 * 1024; // 50 MB

    /**
     * Nama subfolder yang diizinkan.
     *
     * Satu segmen  : 'encrypted-files', 'candidate-photos'
     * Dua segmen   : 'admin-private/79'
     *
     * Hanya huruf kecil, angka, strip, underscore. Tidak ada titik sama
     * sekali sehingga '..' / path absolut tidak mungkin lolos.
     */
    private const SUBDIR_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}(\/[a-z0-9][a-z0-9_-]{0,63}){0,2}$/';

    /**
     * Panjang maksimum storage_dir — sama dengan kolom database
     * encrypted_files.storage_dir (VARCHAR(64)).
     */
    private const SUBDIR_MAX_LENGTH = 64;

    /**
     * Direktori penyimpanan di luar public backend.
     * Root bisa dioverride lewat env TC_STORAGE_ROOT.
     *
     * @param string $subdir Subfolder di bawah storage/private/
     *                       (mis. 'candidate-photos' atau 'admin-private/79').
     */
    private static function getStorageDirectory(string $subdir = self::DEFAULT_SUBDIR): string
    {
        if (
            strlen($subdir) > self::SUBDIR_MAX_LENGTH ||
            !preg_match(self::SUBDIR_PATTERN, $subdir)
        ) {
            throw new InvalidArgumentException('Lokasi penyimpanan file tidak valid.');
        }

        return storagePath('private', $subdir);
    }

    /**
     * Subfolder penyimpanan pribadi milik satu admin.
     * Contoh: adminStorageDir(79) → 'admin-private/79'
     */
    public static function adminStorageDir(int $adminId): string
    {
        if ($adminId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        return self::ADMIN_SUBDIR . '/' . $adminId;
    }

    /**
     * Pemakaian kuota penyimpanan pribadi satu admin.
     *
     * @return array{used:int, quota:int, remaining:int, files:int}
     */
    public static function adminStorageUsage(int $adminId): array
    {
        if ($adminId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        $db = getDB();

        $stmt = $db->prepare(
            "SELECT
                COALESCE(SUM(file_size), 0) AS used_bytes,
                COUNT(*)                    AS file_count
             FROM encrypted_files
             WHERE user_id = :user_id
               AND storage_dir LIKE :prefix"
        );

        $stmt->execute([
            ':user_id' => $adminId,
            ':prefix'  => self::ADMIN_SUBDIR . '/%'
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $used = max(0, (int) ($row['used_bytes'] ?? 0));
        $quota = self::ADMIN_STORAGE_QUOTA;

        return [
            'used'      => $used,
            'quota'     => $quota,
            'remaining' => max(0, $quota - $used),
            'files'     => (int) ($row['file_count'] ?? 0)
        ];
    }

    /**
     * AAD mengikat ciphertext dengan konteks dan pemilik file.
     */
    private static function getAAD(int $userId): string
    {
        return 'truecount:file:v1:user:' . $userId;
    }

    /**
     * Enkripsi file dan simpan metadata ke database.
     *
     * @param string $subdir Subfolder di bawah storage/private/
     *                       (mis. 'candidate-photos' untuk foto paslon).
     */
    public static function encryptAndStore(
        int $userId,
        string $tmpPath,
        string $originalName,
        string $subdir = self::DEFAULT_SUBDIR
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        // Validasi subfolder lebih dulu (melempar exception sebelum ada file ditulis).
        $storageDirectory = self::getStorageDirectory($subdir);

        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new InvalidArgumentException(
                'File tidak ditemukan atau tidak dapat dibaca.'
            );
        }

        // Bersihkan nama file dari path direktori.
        $originalName = basename(str_replace('\\', '/', $originalName));

        if (
            $originalName === '' ||
            strlen($originalName) > 255
        ) {
            throw new InvalidArgumentException('Nama file tidak valid.');
        }

        $fileSize = filesize($tmpPath);

        if ($fileSize === false || $fileSize <= 0) {
            throw new InvalidArgumentException(
                'File kosong atau ukuran tidak valid.'
            );
        }

        if ($fileSize > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException(
                'Ukuran file maksimal 20 MB.'
            );
        }

        $plaintext = file_get_contents($tmpPath);

        if ($plaintext === false) {
            throw new RuntimeException('Gagal membaca file.');
        }

        // Validasi ukuran aktual setelah file dibaca.
        $actualFileSize = strlen($plaintext);

        if ($actualFileSize !== $fileSize) {
            throw new RuntimeException(
                'Ukuran file berubah saat proses pembacaan.'
            );
        }

        // Deteksi MIME berdasarkan isi file, bukan nama file.
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tmpPath);

        if ($mimeType === false) {
            $mimeType = 'application/octet-stream';
        }

        // Pilih algoritma berdasarkan tipe file:
        // - Audio → AudioObfuscationService (file bisa dibuka player, suara noise)
        // - Lainnya → ChaCha20-Poly1305 (ciphertext biner penuh)
        $isAudio = AudioObfuscationService::supports($mimeType);

        $mimeToExt = [
            'audio/webm'  => 'webm',
            'video/webm'  => 'webm',
            'audio/ogg'   => 'ogg',
            'audio/mpeg'  => 'mp3',
            'audio/wav'   => 'wav',
            'audio/x-wav' => 'wav',
            'audio/mp4'   => 'm4a',
            // finfo mendeteksi MP4 audio dari browser sebagai video/mp4
            // (bukan audio/mp4) — tanpa ini ekstensi jatuh ke fallback 'enc'.
            'video/mp4'   => 'm4a',
            'audio/aac'   => 'aac',
            'audio/flac'  => 'flac',
        ];
        $ext = $mimeToExt[$mimeType] ?? 'enc';

        if ($isAudio) {
            // Obfuscate: header format dipertahankan, samples diacak dengan
            // broken-radio cipher (v2). Nonce disimpan di kolom `nonce`
            // database (tidak diprefix ke file) agar signature audio tetap
            // berada di offset 0 dan file dapat dibuka media player eksternal
            // dengan suara radio rusak / tidak jelas.
            $obfResult   = AudioObfuscationService::obfuscate($plaintext, $mimeType);
            $storedBytes = $obfResult['data'];
            $algorithm   = self::ALGORITHM_AUDIO;
            $dbNonce     = $obfResult['nonce'];   // 32 hex chars — disimpan di DB
            $dbAuthTag   = $obfResult['mode'];    // 'radio_v2'
        } else {
            // ChaCha20-Poly1305 untuk file non-audio.
            $aad       = self::getAAD($userId);
            $encrypted = ChaCha20Poly1305Service::encrypt($plaintext, $aad);
            $cipherRaw = base64_decode($encrypted['ciphertext'], true);
            if ($cipherRaw === false) {
                throw new RuntimeException('Format ciphertext tidak valid.');
            }
            $storedBytes = $cipherRaw;
            $algorithm   = self::ALGORITHM;
            $dbNonce     = $encrypted['nonce'];
            $dbAuthTag   = $encrypted['tag'];
        }

        // SHA-256 dari bytes yang akan disimpan untuk verifikasi integritas.
        $fileHash = hash('sha256', $storedBytes);

        if (
            !is_dir($storageDirectory) &&
            !mkdir($storageDirectory, 0700, true) &&
            !is_dir($storageDirectory)
        ) {
            throw new RuntimeException(
                'Gagal membuat private storage.'
            );
        }

        // Nama acak dengan ekstensi audio asli agar terlihat seperti file
        // audio biasa di file explorer — isinya tetap ter-obfuscate.
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $storedPath = $storageDirectory
            . DIRECTORY_SEPARATOR . $storedName;

        if (
            file_put_contents($storedPath, $storedBytes, LOCK_EX) === false
        ) {
            throw new RuntimeException(
                'Gagal menyimpan file.'
            );
        }

        @chmod($storedPath, 0600);

        try {
            $db = getDB();

            $sql = "INSERT INTO encrypted_files (
                        user_id,
                        original_name,
                        stored_path,
                        storage_dir,
                        algorithm,
                        nonce,
                        auth_tag,
                        file_hash,
                        file_size,
                        mime_type
                    ) VALUES (
                        :user_id,
                        :original_name,
                        :stored_path,
                        :storage_dir,
                        :algorithm,
                        :nonce,
                        :auth_tag,
                        :file_hash,
                        :file_size,
                        :mime_type
                    )";

            $stmt = $db->prepare($sql);

            $stmt->execute([
                ':user_id'       => $userId,
                ':original_name' => $originalName,
                ':stored_path'   => $storedName,
                ':storage_dir'   => $subdir,
                ':algorithm'     => $algorithm,
                ':nonce'         => $dbNonce,
                ':auth_tag'      => $dbAuthTag,
                ':file_hash'     => $fileHash,
                ':file_size'     => $actualFileSize,
                ':mime_type'     => $mimeType
            ]);

            return (int) $db->lastInsertId();

        } catch (Throwable $e) {
            // Jangan tinggalkan file yatim jika insert database gagal.
            if (is_file($storedPath)) {
                unlink($storedPath);
            }

            throw $e;
        }
    }

    /**
     * Ambil record file milik user dari database, validasi path & metadata,
     * baca bytes dari disk, dan verifikasi SHA-256.
     *
     * @return array{file: array<string, mixed>, storedRaw: string}
     */
    private static function loadVerifiedFileRecord(
        int $fileId,
        int $userId,
        ?string $subdirPrefix = null
    ): array {
        if ($fileId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID tidak valid.');
        }

        $db = getDB();

        $sql = "SELECT
                    original_name,
                    stored_path,
                    storage_dir,
                    algorithm,
                    nonce,
                    auth_tag,
                    file_hash,
                    file_size,
                    mime_type
                FROM encrypted_files
                WHERE id = :id AND user_id = :user_id
                LIMIT 1";

        $stmt = $db->prepare($sql);

        $stmt->execute([
            ':id'      => $fileId,
            ':user_id' => $userId
        ]);

        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        if (
            $file['algorithm'] !== self::ALGORITHM &&
            $file['algorithm'] !== self::ALGORITHM_AUDIO
        ) {
            throw new RuntimeException(
                'Algoritma file tidak didukung.'
            );
        }

        // Validasi metadata ukuran.
        if (
            !isset($file['file_size']) ||
            !is_numeric($file['file_size']) ||
            (int) $file['file_size'] <= 0
        ) {
            throw new RuntimeException(
                'Metadata ukuran file tidak valid.'
            );
        }

        // Hanya izinkan nama file acak dengan format yang kita buat.
        // Format: 32 hex chars + ekstensi audio yang diizinkan (atau .enc lama).
        if (
            !is_string($file['stored_path']) ||
            !preg_match('/^[a-f0-9]{32}\.(enc|webm|ogg|mp3|wav|m4a|aac|flac)$/', $file['stored_path'])
        ) {
            throw new RuntimeException(
                'Lokasi file tidak valid.'
            );
        }

        // Lokasi folder dari database; baris lama (sebelum migration 016)
        // tidak punya storage_dir → pakai folder default.
        $storageDir = $file['storage_dir'] ?? self::DEFAULT_SUBDIR;
        if (!is_string($storageDir) || $storageDir === '') {
            $storageDir = self::DEFAULT_SUBDIR;
        }

        // Scope opsional: file di luar subfolder yang diminta dianggap
        // tidak ditemukan (mis. admin tidak boleh mengunduh file kategori lain).
        if (
            $subdirPrefix !== null &&
            !str_starts_with($storageDir, $subdirPrefix)
        ) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        $storedPath = self::getStorageDirectory($storageDir)
            . DIRECTORY_SEPARATOR . $file['stored_path'];

        if (!is_file($storedPath) || !is_readable($storedPath)) {
            throw new RuntimeException(
                'Encrypted file tidak ditemukan.'
            );
        }

        $storedRaw = file_get_contents($storedPath);

        if ($storedRaw === false) {
            throw new RuntimeException(
                'Gagal membaca file.'
            );
        }

        // Validasi format SHA-256 pada metadata.
        if (
            !is_string($file['file_hash']) ||
            !preg_match('/^[a-f0-9]{64}$/i', $file['file_hash'])
        ) {
            throw new RuntimeException(
                'Metadata hash file tidak valid.'
            );
        }

        // Verifikasi SHA-256 sebelum proses dekripsi/de-obfuscation.
        $actualHash = hash('sha256', $storedRaw);

        if (!hash_equals($file['file_hash'], $actualHash)) {
            throw new RuntimeException(
                'Integritas file gagal: data telah dimodifikasi.'
            );
        }

        return [
            'file'      => $file,
            'storedRaw' => $storedRaw,
        ];
    }

    /**
     * Ambil file milik user dan lakukan dekripsi.
     *
     * @param string|null $subdirPrefix Batasi ke subfolder tertentu,
     *                                  mis. 'admin-private/' untuk storage
     *                                  pribadi admin. Null = semua subfolder.
     */
    public static function decryptById(
        int $fileId,
        int $userId,
        ?string $subdirPrefix = null
    ): array {
        $record    = self::loadVerifiedFileRecord($fileId, $userId, $subdirPrefix);
        $file      = $record['file'];
        $storedRaw = $record['storedRaw'];

        if ($file['algorithm'] === self::ALGORITHM_AUDIO) {
            // Nonce diambil dari database (kolom `nonce`).
            $nonce = is_string($file['nonce']) ? $file['nonce'] : '';

            if (!preg_match('/^[a-f0-9]{32}$/', $nonce)) {
                throw new RuntimeException(
                    'Metadata nonce audio tidak valid.'
                );
            }

            $obfuscated = $storedRaw;

            // Kompatibilitas format lama: file yang dibuat sebelum perbaikan
            // menyimpan nonce sebagai prefix 32 byte pertama sehingga signature
            // audio bergeser. Deteksi: 32 byte pertama sama persis dengan nonce
            // di database → buang prefix-nya.
            if (substr($storedRaw, 0, 32) === $nonce) {
                $obfuscated = substr($storedRaw, 32);
            }

            $mode = ($file['auth_tag'] === 'obfuscated')
                ? AudioObfuscationService::MODE_V1
                : AudioObfuscationService::MODE_V2;

            $plaintext = AudioObfuscationService::deobfuscate(
                $obfuscated,
                $file['mime_type'],
                $nonce,
                $mode
            );
        } else {
            // ChaCha20-Poly1305 untuk file non-audio (backward compatible).
            $plaintext = ChaCha20Poly1305Service::decrypt(
                base64_encode($storedRaw),
                $file['nonce'],
                $file['auth_tag'],
                self::getAAD($userId)
            );
        }

        // Validasi konsistensi ukuran plaintext dengan metadata database.
        if (strlen($plaintext) !== (int) $file['file_size']) {
            throw new RuntimeException(
                'Integritas metadata gagal: ukuran plaintext tidak sesuai.'
            );
        }

        return [
            'original_name' => $file['original_name'],
            'mime_type'     => $file['mime_type'],
            'file_size'     => (int) $file['file_size'],
            'content'       => $plaintext
        ];
    }

    /**
     * Ambil audio dalam bentuk terenkripsi/obfuscated (suara radio rusak)
     * untuk kebutuhan unduhan eksternal tanpa membocorkan plaintext.
     */
    public static function getObfuscatedAudioById(
        int $fileId,
        int $userId,
        ?string $subdirPrefix = null
    ): array {
        $record    = self::loadVerifiedFileRecord($fileId, $userId, $subdirPrefix);
        $file      = $record['file'];
        $storedRaw = $record['storedRaw'];

        if ($file['algorithm'] === self::ALGORITHM_AUDIO) {
            $nonce      = is_string($file['nonce']) ? $file['nonce'] : '';
            $obfuscated = $storedRaw;

            if ($nonce !== '' && substr($storedRaw, 0, 32) === $nonce) {
                $obfuscated = substr($storedRaw, 32);
            }
        } else {
            // Fallback untuk rekaman lama yang tersimpan sebagai ChaCha20-Poly1305 murni:
            // dekripsi sementara lalu obfuscate agar unduhan tetap berupa audio radio rusak.
            $plaintext = ChaCha20Poly1305Service::decrypt(
                base64_encode($storedRaw),
                $file['nonce'],
                $file['auth_tag'],
                self::getAAD($userId)
            );
            $obfResult  = AudioObfuscationService::obfuscate($plaintext, $file['mime_type']);
            $obfuscated = $obfResult['data'];
        }

        return [
            'original_name' => $file['original_name'],
            'mime_type'     => $file['mime_type'],
            'file_size'     => strlen($obfuscated),
            'content'       => $obfuscated,
        ];
    }

    /**
     * Metadata file milik user tanpa mendekripsi isinya.
     *
     * @param string|null $subdirPrefix Batasi ke subfolder tertentu.
     */
    public static function metadataById(
        int $fileId,
        int $userId,
        ?string $subdirPrefix = null
    ): array {
        if ($fileId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID tidak valid.');
        }

        $db = getDB();

        $stmt = $db->prepare(
            "SELECT
                id,
                original_name,
                storage_dir,
                algorithm,
                file_hash,
                file_size,
                mime_type,
                uploaded_at
             FROM encrypted_files
             WHERE id = :id AND user_id = :user_id
             LIMIT 1"
        );

        $stmt->execute([
            ':id'      => $fileId,
            ':user_id' => $userId
        ]);

        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        $storageDir = $file['storage_dir'] ?? self::DEFAULT_SUBDIR;
        if (!is_string($storageDir) || $storageDir === '') {
            $storageDir = self::DEFAULT_SUBDIR;
        }

        if (
            $subdirPrefix !== null &&
            !str_starts_with($storageDir, $subdirPrefix)
        ) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        return [
            'id'            => (int) $file['id'],
            'original_name' => $file['original_name'],
            'storage_dir'   => $storageDir,
            'algorithm'     => $file['algorithm'],
            'file_hash'     => $file['file_hash'],
            'file_size'     => (int) $file['file_size'],
            'mime_type'     => $file['mime_type'],
            'uploaded_at'   => $file['uploaded_at']
        ];
    }

    /**
     * Hapus file dari disk lalu dari database.
     * Hanya berlaku untuk file milik user tersebut.
     *
     * @param string|null $subdirPrefix Batasi ke subfolder tertentu.
     */
    public static function deleteById(
        int $fileId,
        int $userId,
        ?string $subdirPrefix = null
    ): bool {
        if ($fileId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID tidak valid.');
        }

        $db = getDB();

        $stmt = $db->prepare(
            "SELECT stored_path, storage_dir
             FROM encrypted_files
             WHERE id = :id AND user_id = :user_id
             LIMIT 1"
        );

        $stmt->execute([
            ':id'      => $fileId,
            ':user_id' => $userId
        ]);

        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        $storageDir = $file['storage_dir'] ?? self::DEFAULT_SUBDIR;
        if (!is_string($storageDir) || $storageDir === '') {
            $storageDir = self::DEFAULT_SUBDIR;
        }

        if (
            $subdirPrefix !== null &&
            !str_starts_with($storageDir, $subdirPrefix)
        ) {
            throw new RuntimeException(
                'File tidak ditemukan atau tidak memiliki akses.'
            );
        }

        // Hanya izinkan nama file acak dengan format yang kita buat.
        if (
            !is_string($file['stored_path']) ||
            !preg_match('/^[a-f0-9]{32}\.(enc|webm|ogg|mp3|wav|m4a|aac|flac)$/', $file['stored_path'])
        ) {
            throw new RuntimeException('Lokasi file tidak valid.');
        }

        $storedPath = self::getStorageDirectory($storageDir)
            . DIRECTORY_SEPARATOR . $file['stored_path'];

        // File yang sudah hilang dari disk tetap boleh dihapus dari database.
        if (is_file($storedPath) && !unlink($storedPath)) {
            throw new RuntimeException('Gagal menghapus file terenkripsi.');
        }

        $deleteStmt = $db->prepare(
            "DELETE FROM encrypted_files
             WHERE id = :id AND user_id = :user_id"
        );

        $deleteStmt->execute([
            ':id'      => $fileId,
            ':user_id' => $userId
        ]);

        return $deleteStmt->rowCount() > 0;
    }
}
