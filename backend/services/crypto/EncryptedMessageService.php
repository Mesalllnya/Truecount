<?php

/**
 * Encrypted Message Service
 * TrueCount - Cryptography Module
 *
 * Crypto version:
 * - 0: Legacy message / Vigenere without AAD.
 * - 1: Message encrypted with user-specific AAD.
 */

require_once __DIR__ . '/AESGCMService.php';
require_once __DIR__ . '/ChaCha20Poly1305Service.php';
require_once __DIR__ . '/VigenereCipherService.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/storage.php';

class EncryptedMessageService
{
    private const SUPPORTED_ALGORITHMS = [
        'aes256gcm',
        'chacha20',
        'vigenere'
    ];

    private const CRYPTO_VERSION = 1;

    /**
     * Subfolder penyimpanan hasil dekripsi pesan teks di bawah storage/private/.
     * Tiap user mendapat folder sendiri: decrypted-messages/{userId}/.
     */
    public const DECRYPTED_SUBDIR = 'decrypted-messages';

    private static function buildAAD(int $userId): string
    {
        return 'truecount:message:v1:user:' . $userId;
    }

    /**
     * Subfolder relatif di bawah storage/private/ untuk satu user.
     */
    public static function decryptedStorageDir(int $userId): string
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        return self::DECRYPTED_SUBDIR . '/' . $userId;
    }

    /**
     * Nama file hasil dekripsi untuk satu ID pesan.
     */
    private static function decryptedFileName(int $messageId): string
    {
        return 'message_' . $messageId . '.json';
    }

    /**
     * Cek apakah kolom pelacakan hasil dekripsi (migration 021) sudah tersedia.
     */
    private static function hasDecryptedTrackingColumns(PDO $db): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $stmt = $db->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'encrypted_messages'
               AND COLUMN_NAME = 'decrypted_storage_dir'"
        );
        $cached = ((int) $stmt->fetchColumn()) > 0;

        return $cached;
    }

    /**
     * Resolve path absolut file hasil dekripsi dengan validasi aman.
     */
    private static function resolveDecryptedFilePath(
        int $userId,
        string $storageDir,
        string $fileName
    ): ?string {
        $expectedDir = self::decryptedStorageDir($userId);

        if ($storageDir !== $expectedDir) {
            return null;
        }

        if (!preg_match('/^message_\d+\.json$/', $fileName)) {
            return null;
        }

        return storagePath('private', self::DECRYPTED_SUBDIR, (string) $userId, $fileName);
    }

    /**
     * Simpan hasil dekripsi pesan ke folder storage/private/decrypted-messages/{userId}/
     * dan sinkronkan metadata-nya ke database.
     */
    private static function storeDecryptedResult(
        PDO $db,
        int $messageId,
        int $userId,
        string $algorithm,
        string $plaintext,
        ?string $createdAt,
        int $previousCount
    ): array {
        $storageDir = self::decryptedStorageDir($userId);
        $fileName   = self::decryptedFileName($messageId);
        $targetDir  = storagePath('private', self::DECRYPTED_SUBDIR, (string) $userId);
        $filePath   = $targetDir . DIRECTORY_SEPARATOR . $fileName;

        ensureStorageDir($targetDir);
        @chmod($targetDir, 0700);

        $decryptedAt = date('c');
        $payload     = json_encode([
            'id'           => $messageId,
            'user_id'      => $userId,
            'algorithm'    => $algorithm,
            'plaintext'    => $plaintext,
            'created_at'   => $createdAt,
            'decrypted_at' => $decryptedAt,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            throw new RuntimeException('Gagal memformat hasil dekripsi pesan.');
        }

        if (file_put_contents($filePath, $payload, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menyimpan file hasil dekripsi pesan.');
        }

        @chmod($filePath, 0600);

        $fileHash = hash('sha256', $payload);
        $newCount = $previousCount + 1;

        if (self::hasDecryptedTrackingColumns($db)) {
            $update = $db->prepare(
                "UPDATE encrypted_messages
                    SET decrypted_storage_dir = :storage_dir,
                        decrypted_file_name   = :file_name,
                        decrypted_hash        = :file_hash,
                        last_decrypted_at     = NOW(),
                        decrypt_count         = decrypt_count + 1
                  WHERE id = :id AND user_id = :user_id"
            );
            $update->execute([
                ':storage_dir' => $storageDir,
                ':file_name'   => $fileName,
                ':file_hash'   => $fileHash,
                ':id'          => $messageId,
                ':user_id'     => $userId,
            ]);
        }

        return [
            'storage_dir'   => $storageDir,
            'file_name'     => $fileName,
            'relative_path' => 'private/' . $storageDir . '/' . $fileName,
            'file_hash'     => $fileHash,
            'decrypted_at'  => $decryptedAt,
            'decrypt_count' => $newCount,
        ];
    }

    /**
     * Enkripsi pesan dan simpan ke database, mengembalikan detail ID dan ciphertext.
     *
     * @return array{id:int, algorithm:string, ciphertext:string}
     */
    public static function encryptAndStoreResult(
        int $userId,
        string $plaintext,
        string $algorithm = 'aes256gcm',
        string $vigenereKey = ''
    ): array {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        if ($plaintext === '') {
            throw new InvalidArgumentException('Pesan tidak boleh kosong.');
        }

        if (!in_array($algorithm, self::SUPPORTED_ALGORITHMS, true)) {
            throw new InvalidArgumentException(
                'Algoritma enkripsi tidak didukung.'
            );
        }

        $nonce = null;
        $tag = null;

        if ($algorithm === 'vigenere') {
            $ciphertext = VigenereCipherService::encrypt(
                $plaintext,
                $vigenereKey
            );

            // Vigenere tidak menggunakan nonce, tag, maupun AAD.
            $cryptoVersion = 0;
        } else {
            $aad = self::buildAAD($userId);

            switch ($algorithm) {
                case 'aes256gcm':
                    $encrypted = AESGCMService::encrypt($plaintext, $aad);
                    break;

                case 'chacha20':
                    $encrypted = ChaCha20Poly1305Service::encrypt(
                        $plaintext,
                        $aad
                    );
                    break;

                default:
                    throw new InvalidArgumentException(
                        'Algoritma tidak valid.'
                    );
            }

            $ciphertext = $encrypted['ciphertext'];
            $nonce = $encrypted['nonce'];
            $tag = $encrypted['tag'];
            $cryptoVersion = self::CRYPTO_VERSION;
        }

        $db = getDB();

        $sql = "INSERT INTO encrypted_messages
                (
                    user_id,
                    algorithm,
                    ciphertext,
                    iv_nonce,
                    auth_tag,
                    crypto_version
                )
                VALUES
                (
                    :user_id,
                    :algorithm,
                    :ciphertext,
                    :nonce,
                    :auth_tag,
                    :crypto_version
                )";

        $stmt = $db->prepare($sql);

        $stmt->execute([
            ':user_id' => $userId,
            ':algorithm' => $algorithm,
            ':ciphertext' => $ciphertext,
            ':nonce' => $nonce,
            ':auth_tag' => $tag,
            ':crypto_version' => $cryptoVersion
        ]);

        return [
            'id'         => (int) $db->lastInsertId(),
            'algorithm'  => $algorithm,
            'ciphertext' => $ciphertext,
        ];
    }

    public static function encryptAndStore(
        int $userId,
        string $plaintext,
        string $algorithm = 'aes256gcm',
        string $vigenereKey = ''
    ): int {
        $result = self::encryptAndStoreResult($userId, $plaintext, $algorithm, $vigenereKey);
        return $result['id'];
    }

    /**
     * Dekripsi pesan berdasarkan ID, simpan hasilnya ke folder
     * storage/private/decrypted-messages/{userId}/, dan perbarui
     * metadata pelacakan di database.
     *
     * @return array{
     *   id:int,
     *   algorithm:string,
     *   plaintext:string,
     *   storage_dir:string,
     *   file_name:string,
     *   relative_path:string,
     *   file_hash:string,
     *   decrypted_at:string,
     *   decrypt_count:int
     * }
     */
    public static function decryptAndArchiveById(
        int $messageId,
        int $userId,
        string $vigenereKey = ''
    ): array {
        if ($messageId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID tidak valid.');
        }

        $db = getDB();
        $hasTracking = self::hasDecryptedTrackingColumns($db);

        $sql = $hasTracking
            ? "SELECT
                    ciphertext,
                    iv_nonce,
                    auth_tag,
                    algorithm,
                    crypto_version,
                    created_at,
                    decrypt_count
                FROM encrypted_messages
                WHERE id = :id AND user_id = :user_id
                LIMIT 1"
            : "SELECT
                    ciphertext,
                    iv_nonce,
                    auth_tag,
                    algorithm,
                    crypto_version,
                    created_at,
                    0 AS decrypt_count
                FROM encrypted_messages
                WHERE id = :id AND user_id = :user_id
                LIMIT 1";

        $stmt = $db->prepare($sql);

        $stmt->execute([
            ':id' => $messageId,
            ':user_id' => $userId
        ]);

        $message = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$message) {
            throw new RuntimeException(
                'Pesan tidak ditemukan atau tidak memiliki akses.'
            );
        }

        $plaintext = self::decryptRecord($message, $userId, $vigenereKey);

        $archive = self::storeDecryptedResult(
            $db,
            $messageId,
            $userId,
            (string) $message['algorithm'],
            $plaintext,
            $message['created_at'] ?? null,
            (int) ($message['decrypt_count'] ?? 0)
        );

        return [
            'id'            => $messageId,
            'algorithm'     => (string) $message['algorithm'],
            'plaintext'     => $plaintext,
            'storage_dir'   => $archive['storage_dir'],
            'file_name'     => $archive['file_name'],
            'relative_path' => $archive['relative_path'],
            'file_hash'     => $archive['file_hash'],
            'decrypted_at'  => $archive['decrypted_at'],
            'decrypt_count' => $archive['decrypt_count'],
        ];
    }

    public static function decryptById(
        int $messageId,
        int $userId,
        string $vigenereKey = ''
    ): string {
        $result = self::decryptAndArchiveById($messageId, $userId, $vigenereKey);
        return $result['plaintext'];
    }

    /**
     * Dekripsi pesan berdasarkan ciphertext yang tersimpan di database,
     * simpan hasilnya ke folder storage/private/decrypted-messages/{ownerId}/,
     * dan perbarui metadata pelacakan di database.
     *
     * Admin dapat mendekripsi ciphertext yang tersimpan di database (termasuk
     * milik akun lain untuk keperluan audit/penggunaan ulang); user non-admin
     * hanya dapat mendekripsi ciphertext miliknya sendiri.
     */
    public static function decryptAndArchiveByCiphertext(
        string $ciphertext,
        int $userId,
        string $vigenereKey = '',
        bool $isAdmin = false
    ): array {
        $ciphertext = trim($ciphertext);

        if ($ciphertext === '' || $userId <= 0) {
            throw new InvalidArgumentException('Ciphertext tidak boleh kosong.');
        }

        $db = getDB();
        $hasTracking = self::hasDecryptedTrackingColumns($db);
        $trackingCols = $hasTracking ? 'decrypt_count' : '0 AS decrypt_count';

        if ($isAdmin) {
            $sql = "SELECT
                        id,
                        user_id,
                        ciphertext,
                        iv_nonce,
                        auth_tag,
                        algorithm,
                        crypto_version,
                        created_at,
                        {$trackingCols}
                    FROM encrypted_messages
                    WHERE ciphertext = :ciphertext
                    ORDER BY (user_id = :user_id) DESC, id DESC
                    LIMIT 1";
        } else {
            $sql = "SELECT
                        id,
                        user_id,
                        ciphertext,
                        iv_nonce,
                        auth_tag,
                        algorithm,
                        crypto_version,
                        created_at,
                        {$trackingCols}
                    FROM encrypted_messages
                    WHERE ciphertext = :ciphertext AND user_id = :user_id
                    ORDER BY id DESC
                    LIMIT 1";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':ciphertext' => $ciphertext,
            ':user_id'    => $userId,
        ]);

        $message = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$message) {
            throw new RuntimeException(
                'Ciphertext tidak ditemukan di database atau tidak memiliki akses.'
            );
        }

        $messageId = (int) $message['id'];
        $ownerId   = (int) $message['user_id'];
        $plaintext = self::decryptRecord($message, $ownerId, $vigenereKey);

        $archive = self::storeDecryptedResult(
            $db,
            $messageId,
            $ownerId,
            (string) $message['algorithm'],
            $plaintext,
            $message['created_at'] ?? null,
            (int) ($message['decrypt_count'] ?? 0)
        );

        return [
            'id'            => $messageId,
            'owner_id'      => $ownerId,
            'algorithm'     => (string) $message['algorithm'],
            'ciphertext'    => (string) $message['ciphertext'],
            'plaintext'     => $plaintext,
            'storage_dir'   => $archive['storage_dir'],
            'file_name'     => $archive['file_name'],
            'relative_path' => $archive['relative_path'],
            'file_hash'     => $archive['file_hash'],
            'decrypted_at'  => $archive['decrypted_at'],
            'decrypt_count' => $archive['decrypt_count'],
        ];
    }

    /**
     * Daftar hasil enkripsi yang tersimpan di database beserta status arsip
     * hasil dekripsinya. Admin melihat seluruh pesan terdata; non-admin hanya miliknya.
     */
    public static function listByUser(int $userId, bool $isAdmin = false): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        $db = getDB();
        $hasTracking = self::hasDecryptedTrackingColumns($db);

        $trackingCols = $hasTracking
            ? "em.decrypted_storage_dir,
               em.decrypted_file_name,
               em.last_decrypted_at,
               em.decrypt_count"
            : "NULL AS decrypted_storage_dir,
               NULL AS decrypted_file_name,
               NULL AS last_decrypted_at,
               0 AS decrypt_count";

        if ($isAdmin) {
            $sql = "SELECT
                        em.id,
                        em.user_id,
                        u.username,
                        em.algorithm,
                        em.ciphertext,
                        em.created_at,
                        {$trackingCols}
                    FROM encrypted_messages em
                    LEFT JOIN users u ON u.id = em.user_id
                    ORDER BY em.id DESC
                    LIMIT 100";
            $stmt = $db->prepare($sql);
            $stmt->execute();
        } else {
            $sql = "SELECT
                        em.id,
                        em.user_id,
                        u.username,
                        em.algorithm,
                        em.ciphertext,
                        em.created_at,
                        {$trackingCols}
                    FROM encrypted_messages em
                    LEFT JOIN users u ON u.id = em.user_id
                    WHERE em.user_id = :user_id
                    ORDER BY em.id DESC
                    LIMIT 100";
            $stmt = $db->prepare($sql);
            $stmt->execute([':user_id' => $userId]);
        }

        $items = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id         = (int) $row['id'];
            $ownerId    = (int) $row['user_id'];
            $storageDir = $row['decrypted_storage_dir'] ?: null;
            $fileName   = $row['decrypted_file_name'] ?: null;

            $localFileExists = false;
            if ($storageDir !== null && $fileName !== null) {
                $resolved = self::resolveDecryptedFilePath($ownerId, $storageDir, $fileName);
                $localFileExists = $resolved !== null && is_file($resolved);
            }

            $items[] = [
                'id'                      => $id,
                'user_id'                 => $ownerId,
                'username'                => $row['username'] ?? null,
                'algorithm'               => (string) $row['algorithm'],
                'ciphertext'              => (string) $row['ciphertext'],
                'created_at'              => $row['created_at'],
                'decrypted_storage_dir'   => $storageDir,
                'decrypted_file_name'     => $fileName,
                'decrypted_relative_path' => ($storageDir && $fileName)
                    ? 'private/' . $storageDir . '/' . $fileName
                    : null,
                'has_decrypted_file'      => $localFileExists,
                'last_decrypted_at'       => $row['last_decrypted_at'],
                'decrypt_count'           => (int) ($row['decrypt_count'] ?? 0),
            ];
        }

        return $items;
    }

    private static function decryptRecord(
        array $message,
        int $userId,
        string $vigenereKey
    ): string {
        // Vigenere tidak menggunakan nonce, tag, maupun AAD.
        if ($message['algorithm'] === 'vigenere') {
            if ((int) $message['crypto_version'] !== 0) {
                throw new RuntimeException(
                    'Versi enkripsi Vigenere tidak didukung.'
                );
            }

            return VigenereCipherService::decrypt(
                $message['ciphertext'],
                $vigenereKey
            );
        }

        // Validasi khusus AES dan ChaCha.
        if (
            empty($message['iv_nonce']) ||
            empty($message['auth_tag']) ||
            !isset($message['crypto_version'])
        ) {
            throw new RuntimeException('Data enkripsi tidak lengkap.');
        }

        $cryptoVersion = (int) $message['crypto_version'];

        switch ($cryptoVersion) {
            case 0:
                $aad = '';
                break;

            case self::CRYPTO_VERSION:
                $aad = self::buildAAD($userId);
                break;

            default:
                throw new RuntimeException(
                    'Versi enkripsi tidak didukung.'
                );
        }

        switch ($message['algorithm']) {
            case 'aes256gcm':
                return AESGCMService::decrypt(
                    $message['ciphertext'],
                    $message['iv_nonce'],
                    $message['auth_tag'],
                    $aad
                );

            case 'chacha20':
                return ChaCha20Poly1305Service::decrypt(
                    $message['ciphertext'],
                    $message['iv_nonce'],
                    $message['auth_tag'],
                    $aad
                );

            default:
                throw new RuntimeException(
                    'Algoritma enkripsi tidak didukung.'
                );
        }
    }
}
