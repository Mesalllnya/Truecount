<?php

/**
 * Blockchain Service
 * TrueCount - Cryptography Module
 *
 * Hash-chain audit trail untuk integritas ballot.
 * Tidak menyimpan plaintext pilihan kandidat.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/near_anchor.php';

/**
 * Dilempar saat gerbang integritas pre-anchor menolak publikasi.
 *
 * Dipetakan endpoint ke HTTP 409 Conflict supaya UI bisa membedakan
 * "data korup" dari kegagalan jaringan/sidecar.
 */
class BlockchainIntegrityException extends RuntimeException
{
}

class BlockchainService
{
    private const GENESIS_PREVIOUS_HASH =
        '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Menghitung hash sebuah block.
     */
    private static function calculateBlockHash(
        int $electionId,
        int $index,
        string $data,
        string $previousHash,
        string $timestamp
    ): string {
        $payload = json_encode([
            'election_id' => $electionId,
            'block_index' => $index,
            'data' => $data,
            'previous_hash' => $previousHash,
            'timestamp' => $timestamp
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $payload);
    }

    /**
     * Menghitung Merkle Root dari kumpulan hash ballot.
     */
    private static function calculateMerkleRoot(array $leaves): string
    {
        if (count($leaves) === 0) {
            return hash('sha256', 'EMPTY_ELECTION');
        }

        while (count($leaves) > 1) {
            $nextLevel = [];

            for ($i = 0; $i < count($leaves); $i += 2) {
                $left = $leaves[$i];
                $right = $leaves[$i + 1] ?? $left;

                $nextLevel[] = hash('sha256', $left . $right);
            }

            $leaves = $nextLevel;
        }

        return $leaves[0];
    }

    /**
     * Commitment satu ballot: sha256(domain-separator | ciphertext | nonce | tag).
     * Dipakai oleh seal, verify, dan perbandingan on-chain — satu sumber
     * supaya ketiganya tidak mungkin berbeda rumus.
     */
    private static function ballotLeaf(array $ballot): string
    {
        return hash(
            'sha256',
            "TrueCount-Ballot-v1|" .
            $ballot['encrypted_vote'] . "|" .
            $ballot['nonce'] . "|" .
            $ballot['auth_tag']
        );
    }

    /**
     * Hitung ulang Merkle root dari ballot yang ada di DB sekarang.
     *
     * @return array{root: string, count: int}
     */
    private static function computeBallotRoot(PDO $db, int $electionId): array
    {
        $stmt = $db->prepare(
            "SELECT encrypted_vote, nonce, auth_tag
             FROM ballots
             WHERE election_id = :election_id
             ORDER BY id ASC"
        );

        $stmt->execute([':election_id' => $electionId]);
        $ballots = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $leaves = array_map(
            [self::class, 'ballotLeaf'],
            $ballots
        );

        return [
            'root'  => self::calculateMerkleRoot($leaves),
            'count' => count($ballots),
        ];
    }

    /**
     * Membuat format hasil kegagalan verifikasi.
     */
    private static function verificationFailure(
        string $message,
        int $blocksChecked = 0,
        ?int $failedBlock = null
    ): array {
        $result = [
            'valid' => false,
            'message' => $message,
            'blocks_checked' => $blocksChecked
        ];

        if ($failedBlock !== null) {
            $result['failed_block'] = $failedBlock;
        }

        return $result;
    }

    /**
     * Memverifikasi hash chain dan commitment ballot.
     *
     * $requireSealed:
     * - true: wajib memiliki tepat satu election_sealed di block terakhir.
     * - false: mengizinkan chain yang belum diseal, untuk proses sealing.
     */
    private static function verifyChainInternal(
        PDO $db,
        int $electionId,
        bool $requireSealed
    ): array {
        $stmt = $db->prepare(
            "SELECT block_index, data, previous_hash,
                    current_hash, timestamp
             FROM blocks
             WHERE election_id = :election_id
             ORDER BY block_index ASC"
        );

        $stmt->execute([':election_id' => $electionId]);
        $blocks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($blocks) === 0) {
            return self::verificationFailure(
                'Blockchain belum tersedia.'
            );
        }

        $expectedPreviousHash = self::GENESIS_PREVIOUS_HASH;
        $expectedIndex = 0;
        $sealedData = null;
        $sealedBlockIndex = null;
        $sealedCount = 0;

        foreach ($blocks as $block) {
            $index = (int) $block['block_index'];

            // Pastikan urutan block berurutan.
            if ($index !== $expectedIndex) {
                return self::verificationFailure(
                    'Urutan block tidak valid.',
                    $expectedIndex,
                    $index
                );
            }

            // Pastikan previous hash mengarah ke block sebelumnya.
            if (!hash_equals(
                $expectedPreviousHash,
                (string) $block['previous_hash']
            )) {
                return self::verificationFailure(
                    'Previous hash tidak cocok.',
                    $expectedIndex + 1,
                    $index
                );
            }

            // Hitung ulang current hash.
            try {
                $calculatedHash = self::calculateBlockHash(
                    $electionId,
                    $index,
                    (string) $block['data'],
                    (string) $block['previous_hash'],
                    (string) $block['timestamp']
                );
            } catch (Throwable $e) {
                return self::verificationFailure(
                    'Data block tidak dapat dihitung hash-nya.',
                    $expectedIndex + 1,
                    $index
                );
            }

            if (!hash_equals(
                (string) $block['current_hash'],
                $calculatedHash
            )) {
                return self::verificationFailure(
                    'Current hash tidak cocok.',
                    $expectedIndex + 1,
                    $index
                );
            }

            // Genesis block wajib berada pada index 0.
            if ($index === 0) {
                $genesis = json_decode(
                    (string) $block['data'],
                    true
                );

                if (
                    !is_array($genesis) ||
                    ($genesis['type'] ?? '') !== 'genesis' ||
                    (int) ($genesis['election_id'] ?? 0) !== $electionId
                ) {
                    return self::verificationFailure(
                        'Genesis block tidak valid.',
                        $expectedIndex + 1,
                        0
                    );
                }
            }

            // Identifikasi election_sealed block.
            $decoded = json_decode((string) $block['data'], true);

            if (
                is_array($decoded) &&
                ($decoded['type'] ?? '') === 'election_sealed'
            ) {
                $sealedCount++;

                if ($sealedCount > 1) {
                    return self::verificationFailure(
                        'Ditemukan lebih dari satu election_sealed block.',
                        $expectedIndex + 1,
                        $index
                    );
                }

                $sealedData = $decoded;
                $sealedBlockIndex = $index;
            }

            $expectedPreviousHash = $calculatedHash;
            $expectedIndex++;
        }

        // Election yang sudah ditutup wajib memiliki sealed block.
        if ($requireSealed && $sealedData === null) {
            return self::verificationFailure(
                'Election belum memiliki election_sealed block.',
                count($blocks)
            );
        }

        if ($sealedData !== null) {
            // Sealed block harus menjadi block terakhir.
            $lastBlock = $blocks[count($blocks) - 1];
            $lastIndex = (int) $lastBlock['block_index'];

            if ($sealedBlockIndex !== $lastIndex) {
                return self::verificationFailure(
                    'Election sealed block bukan block terakhir.',
                    count($blocks),
                    $sealedBlockIndex
                );
            }

            // Validasi struktur data sealed block.
            if (
                (int) ($sealedData['election_id'] ?? 0) !== $electionId ||
                !isset($sealedData['ballot_count']) ||
                !is_int($sealedData['ballot_count']) ||
                $sealedData['ballot_count'] < 0 ||
                !isset($sealedData['merkle_root']) ||
                !is_string($sealedData['merkle_root']) ||
                !preg_match('/^[a-f0-9]{64}$/', $sealedData['merkle_root'])
            ) {
                return self::verificationFailure(
                    'Struktur election_sealed block tidak valid.',
                    count($blocks),
                    $sealedBlockIndex
                );
            }

            // Ambil ballot yang tersimpan untuk memverifikasi Merkle Root.
            $current = self::computeBallotRoot($db, $electionId);
            $currentRoot = $current['root'];

            if (
                !hash_equals(
                    $sealedData['merkle_root'],
                    $currentRoot
                ) ||
                $sealedData['ballot_count'] !== $current['count']
            ) {
                return self::verificationFailure(
                    'Merkle root tidak cocok dengan ballot saat ini.',
                    count($blocks)
                );
            }
        }

        return [
            'valid' => true,
            'message' => 'Blockchain valid.',
            'blocks_checked' => count($blocks),
            'last_hash' => $expectedPreviousHash
        ];
    }

    /**
     * Menutup kumpulan ballot ke dalam blockchain.
     * Hanya dapat dilakukan setelah election berstatus closed.
     */
    public static function sealElection(int $electionId): array
    {
        if ($electionId <= 0) {
            throw new InvalidArgumentException(
                'Election ID tidak valid.'
            );
        }

        $db = getDB();

        try {
            $db->beginTransaction();

            // Kunci election agar tidak ada proses sealing bersamaan.
            $stmt = $db->prepare(
                "SELECT id, status
                 FROM elections
                 WHERE id = :id
                 FOR UPDATE"
            );

            $stmt->execute([':id' => $electionId]);
            $election = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$election) {
                throw new RuntimeException(
                    'Election tidak ditemukan.'
                );
            }

            if ($election['status'] !== 'closed') {
                throw new RuntimeException(
                    'Election harus ditutup sebelum sealing.'
                );
            }

            // Ambil seluruh block yang sudah ada.
            $stmt = $db->prepare(
                "SELECT block_index, data, previous_hash,
                        current_hash, timestamp
                 FROM blocks
                 WHERE election_id = :election_id
                 ORDER BY block_index ASC"
            );

            $stmt->execute([':election_id' => $electionId]);
            $existingBlocks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Jika chain sudah ada, verifikasi sebelum melanjutkan.
            // Pada tahap ini chain boleh belum memiliki sealed block.
            if (count($existingBlocks) > 0) {
                $verification = self::verifyChainInternal(
                    $db,
                    $electionId,
                    false
                );

                if (!$verification['valid']) {
                    throw new RuntimeException(
                        'Blockchain tidak valid. Sealing dibatalkan: ' .
                        $verification['message']
                    );
                }

                // Tolak jika election sudah pernah diseal.
                foreach ($existingBlocks as $block) {
                    $decoded = json_decode($block['data'], true);

                    if (
                        is_array($decoded) &&
                        ($decoded['type'] ?? '') === 'election_sealed'
                    ) {
                        throw new RuntimeException(
                            'Election sudah pernah di-seal.'
                        );
                    }
                }
            }

            // Ambil dan verifikasi seluruh ballot.
            $stmt = $db->prepare(
                "SELECT encrypted_vote, nonce, auth_tag, integrity_hash
                 FROM ballots
                 WHERE election_id = :election_id
                 ORDER BY id ASC"
            );

            $stmt->execute([':election_id' => $electionId]);
            $ballots = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $leaves = [];

            foreach ($ballots as $ballot) {
                $expectedHash = hash(
                    'sha256',
                    $ballot['encrypted_vote'] .
                    $ballot['nonce'] .
                    $ballot['auth_tag']
                );

                if (!hash_equals(
                    (string) $ballot['integrity_hash'],
                    $expectedHash
                )) {
                    throw new RuntimeException(
                        'Ballot gagal verifikasi integritas.'
                    );
                }

                // Commitment berasal dari data terenkripsi.
                $leaves[] = self::ballotLeaf($ballot);
            }

            $merkleRoot = self::calculateMerkleRoot($leaves);

            $previousHash = self::GENESIS_PREVIOUS_HASH;
            $nextIndex = 0;

            // Buat Genesis Block jika blockchain belum tersedia.
            if (count($existingBlocks) === 0) {
                $genesisData = json_encode([
                    'type' => 'genesis',
                    'election_id' => $electionId
                ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

                $timestamp = gmdate('Y-m-d H:i:s');

                $genesisHash = self::calculateBlockHash(
                    $electionId,
                    0,
                    $genesisData,
                    $previousHash,
                    $timestamp
                );

                $stmt = $db->prepare(
                    "INSERT INTO blocks
                     (election_id, block_index, data,
                      previous_hash, current_hash, timestamp)
                     VALUES
                     (:election_id, 0, :data,
                      :previous_hash, :current_hash, :timestamp)"
                );

                $stmt->execute([
                    ':election_id' => $electionId,
                    ':data' => $genesisData,
                    ':previous_hash' => $previousHash,
                    ':current_hash' => $genesisHash,
                    ':timestamp' => $timestamp
                ]);

                $previousHash = $genesisHash;
                $nextIndex = 1;
            } else {
                // Lanjutkan dari block terakhir yang telah diverifikasi.
                $lastBlock = end($existingBlocks);

                $previousHash = $lastBlock['current_hash'];
                $nextIndex = (int) $lastBlock['block_index'] + 1;
            }

            // Buat election_sealed block.
            $blockData = json_encode([
                'type' => 'election_sealed',
                'election_id' => $electionId,
                'ballot_count' => count($ballots),
                'merkle_root' => $merkleRoot
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $timestamp = gmdate('Y-m-d H:i:s');

            $currentHash = self::calculateBlockHash(
                $electionId,
                $nextIndex,
                $blockData,
                $previousHash,
                $timestamp
            );

            $stmt = $db->prepare(
                "INSERT INTO blocks
                 (election_id, block_index, data,
                  previous_hash, current_hash, timestamp)
                 VALUES
                 (:election_id, :block_index, :data,
                  :previous_hash, :current_hash, :timestamp)"
            );

            $stmt->execute([
                ':election_id' => $electionId,
                ':block_index' => $nextIndex,
                ':data' => $blockData,
                ':previous_hash' => $previousHash,
                ':current_hash' => $currentHash,
                ':timestamp' => $timestamp
            ]);

            // Wajib diambil SEBELUM commit: lastInsertId() mengembalikan 0
            // setelah commit pada driver ini, sehingga UPDATE anchor menjadi
            // WHERE id = 0 (tidak kena baris apa pun).
            $sealedBlockId = (int) $db->lastInsertId();

            $db->commit();

            // ── Anchor on-chain (setelah commit) ──────────────────
            // Dipanggil SETELAH transaksi lokal sukses: kegagalan
            // jaringan/sidecar TIDAK boleh membatalkan seal. Status
            // anchor disimpan terpisah (kolom di luar payload hash).
            $anchor = self::publishAnchor(
                $db,
                $electionId,
                $merkleRoot,
                count($ballots),
                $sealedBlockId
            );

            return [
                'election_id' => $electionId,
                'ballot_count' => count($ballots),
                'merkle_root' => $merkleRoot,
                'block_index' => $nextIndex,
                'block_hash' => $currentHash,
                'anchor_status' => $anchor['anchor_status'],
                'tx_hash' => $anchor['tx_hash'],
                'near_account' => $anchor['near_account'],
                'near_network' => $anchor['near_network'],
                'explorer_url' => $anchor['explorer_url'],
                'anchor_error' => $anchor['anchor_error'],
            ];

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Verifikasi seluruh hash chain suatu election.
     */
    public static function verifyChain(int $electionId): array
    {
        if ($electionId <= 0) {
            throw new InvalidArgumentException(
                'Election ID tidak valid.'
            );
        }

        $db = getDB();

        // Periksa status election.
        $stmt = $db->prepare(
            "SELECT id, status
             FROM elections
             WHERE id = :id"
        );

        $stmt->execute([':id' => $electionId]);
        $election = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$election) {
            return self::verificationFailure(
                'Election tidak ditemukan.'
            );
        }

        // Election closed wajib memiliki sealed block.
        $requireSealed = ($election['status'] === 'closed');

        $result = self::verifyChainInternal(
            $db,
            $electionId,
            $requireSealed
        );

        // ── Langkah on-chain (Issue #79) ─────────────────────────
        // Bandingkan root yang dihitung ulang dari ballot di DB
        // dengan root yang tercatat di NEAR testnet. Berjalan bahkan
        // ketika verifikasi lokal gagal — justru di situ perbandingan
        // on-chain harus tetap jujur menunjukkan ketidakcocokan.
        return self::attachOnChainCheck($db, $electionId, $result);
    }

    /**
     * Gerbang integritas WAJIB sebelum backend memanggil sidecar
     * `POST /anchor` — berlaku untuk seal saat penutupan pemilihan
     * maupun tombol re-anchor.
     *
     * Dua syarat, keduanya harus lolos 100%:
     *   1. Hash-chain lokal valid: urutan `block_index` utuh,
     *      `previous_hash` menunjuk block sebelumnya, `current_hash`
     *      sama dengan hasil hitung ulang, genesis valid, dan
     *      `election_sealed` berada di block terakhir.
     *   2. Merkle root dihitung ulang langsung dari baris `ballots`
     *      SAAT INI dan harus sama persis dengan `merkle_root` yang
     *      tercatat di block `election_sealed` (beserta `ballot_count`).
     *
     * Bila salah satu gagal → BlockchainIntegrityException. Pemanggil
     * TIDAK boleh melanjutkan ke sidecar, supaya data yang sudah korup
     * tidak pernah terkunci permanen ke blockchain.
     */
    private static function assertAnchorIntegrity(
        PDO $db,
        int $electionId
    ): void {
        // 1) Rantai hash lokal harus valid 100%.
        $verification = self::verifyChainInternal($db, $electionId, true);

        if (!$verification['valid']) {
            throw new BlockchainIntegrityException(
                'Integritas blockchain gagal — anchoring dibatalkan: ' .
                $verification['message']
            );
        }

        // 2) Merkle root hasil hitung ulang dari ballots harus sama
        //    dengan yang tercatat di block election_sealed.
        //    (verifyChainInternal sudah memeriksa ini; diulang eksplisit
        //    agar pesan galatnya spesifik dan mudah diaudit.)
        $sealed = self::findSealedBlock($db, $electionId);

        if ($sealed === null || $sealed['merkle_root'] === null) {
            throw new BlockchainIntegrityException(
                'Integritas blockchain gagal — anchoring dibatalkan: ' .
                'block election_sealed tidak memiliki merkle_root.'
            );
        }

        $local = self::computeBallotRoot($db, $electionId);

        if (
            !hash_equals($sealed['merkle_root'], $local['root']) ||
            $sealed['ballot_count'] !== $local['count']
        ) {
            throw new BlockchainIntegrityException(
                'Integritas blockchain gagal — anchoring dibatalkan: ' .
                'merkle_root di block election_sealed tidak cocok dengan ' .
                'ballots saat ini (' . $local['count'] . ' ballot).'
            );
        }
    }

    /**
     * Terbitkan Merkle root ke NEAR testnet lewat sidecar.
     *
     * Selalu aman dipanggil setelah commit seal lokal:
     * - Sidecar/RPC down  → status 'pending'  (bisa di-retry).
     * - Sidecar error      → status 'failed'   (bisa di-retry).
     * - Sukses             → status 'anchored' + tx_hash tersimpan.
     * - Anchor dimatikan   → status 'none'.
     *
     * PENTING: sebelum sidecar dipanggil, rantai hash lokal dan
     * merkle_root divalidasi ulang lewat assertAnchorIntegrity().
     * Bila gagal, BlockchainIntegrityException dilempar dan anchor
     * TIDAK dikirim. Selain kasus integritas di atas, method ini tidak
     * pernah melempar exception — seal lokal sudah ter-commit.
     *
     * @return array{anchor_status: string, tx_hash: ?string,
     *               near_account: ?string, near_network: ?string,
     *               explorer_url: ?string, anchor_error: ?string}
     */
    private static function publishAnchor(
        PDO $db,
        int $electionId,
        string $merkleRoot,
        int $ballotCount,
        int $blockId
    ): array {
        $empty = [
            'anchor_status' => 'none',
            'tx_hash'       => null,
            'near_account'  => null,
            'near_network'  => null,
            'explorer_url'  => null,
            'anchor_error'  => null,
        ];

        if (!nearAnchorConfig()['enabled']) {
            return $empty;
        }

        // ── Gerbang integritas (WAJIB, sebelum POST /anchor) ────
        // Sengaja di luar try/catch: kegagalan integritas harus
        // menggagalkan anchoring, bukan ditelan menjadi 'pending'.
        self::assertAnchorIntegrity($db, $electionId);

        try {
            $resp = nearAnchorPublish(
                (string) $electionId,
                $merkleRoot,
                $ballotCount
            );

            if ($resp['ok']) {
                $txHash   = $resp['data']['tx_hash'] ?? null;
                $account  = $resp['data']['near_account'] ?? null;
                $network  = $resp['data']['near_network'] ?? 'testnet';
                $explorer = $resp['data']['explorer_url']
                    ?? nearExplorerUrl($txHash, (string) $network);

                self::updateAnchorColumns($db, $blockId, [
                    'anchor_status' => 'anchored',
                    'tx_hash'       => $txHash,
                    'near_account'  => $account,
                    'near_network'  => $network,
                    'anchor_error'  => null,
                ]);

                return [
                    'anchor_status' => 'anchored',
                    'tx_hash'       => $txHash,
                    'near_account'  => $account,
                    'near_network'  => $network,
                    'explorer_url'  => $explorer,
                    'anchor_error'  => null,
                ];
            }

            // Gagal: bedakan "belum terjangkau" (pending) vs
            // "merespons tapi error" (failed). Keduanya bisa di-retry.
            $status  = $resp['reachable'] ? 'failed' : 'pending';
            $message = $resp['error'] ?? 'Anchor gagal';

            self::updateAnchorColumns($db, $blockId, [
                'anchor_status' => $status,
                'anchor_error'  => mb_substr($message, 0, 255),
            ]);

            return [
                'anchor_status' => $status,
                'tx_hash'       => null,
                'near_account'  => null,
                'near_network'  => null,
                'explorer_url'  => null,
                'anchor_error'  => $message,
            ];
        } catch (Throwable $e) {
            // Terakhir: coba catat status gagal, tapi jangan pernah
            // menggagalkan seal yang sudah ter-commit.
            try {
                self::updateAnchorColumns($db, $blockId, [
                    'anchor_status' => 'pending',
                    'anchor_error'  => mb_substr($e->getMessage(), 0, 255),
                ]);
            } catch (Throwable $ignored) {
                // DB juga tidak bisa dicatat — tetap tidak fatal.
            }

            return [
                'anchor_status' => 'pending',
                'tx_hash'       => null,
                'near_account'  => null,
                'near_network'  => null,
                'explorer_url'  => null,
                'anchor_error'  => $e->getMessage(),
            ];
        }
    }

    /**
     * Tulis kolom anchor sebuah block (di luar payload yang di-hash,
     * sehingga verifikasi hash-chain tidak terpengaruh).
     */
    private static function updateAnchorColumns(
        PDO $db,
        int $blockId,
        array $fields
    ): void {
        if ($blockId <= 0) {
            // Gagal senyap = status anchor hilang tanpa jejak. Lempar supaya
            // publishAnchor menangkapnya dan mencatat 'pending' + error.
            throw new RuntimeException(
                'ID block anchor tidak valid (' . $blockId . ').'
            );
        }

        $allowed = [
            'anchor_status', 'tx_hash', 'near_account',
            'near_network', 'anchor_error',
        ];

        $sets = [];
        $params = [':id' => $blockId];

        foreach ($fields as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }
            $sets[] = "{$column} = :{$column}";
            $params[":{$column}"] = $value;
        }

        if ($sets === []) {
            return;
        }

        $sets[] = 'anchor_updated_at = UTC_TIMESTAMP()';

        $stmt = $db->prepare(
            "UPDATE blocks SET " . implode(', ', $sets) . " WHERE id = :id"
        );
        $stmt->execute($params);
    }

    /**
     * Cari block `election_sealed` terakhir beserta data anchornya.
     *
     * @return ?array{id: int, merkle_root: ?string, ballot_count: ?int,
     *                anchor_status: string, tx_hash: ?string,
     *                near_account: ?string, near_network: ?string,
     *                anchor_error: ?string}
     */
    private static function findSealedBlock(
        PDO $db,
        int $electionId
    ): ?array {
        $stmt = $db->prepare(
            "SELECT id, data, anchor_status, tx_hash,
                    near_account, near_network, anchor_error
             FROM blocks
             WHERE election_id = :election_id
             ORDER BY block_index DESC"
        );
        $stmt->execute([':election_id' => $electionId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $block) {
            $decoded = json_decode((string) $block['data'], true);

            if (
                is_array($decoded) &&
                ($decoded['type'] ?? '') === 'election_sealed'
            ) {
                return [
                    'id'            => (int) $block['id'],
                    'merkle_root'   => isset($decoded['merkle_root'])
                        && is_string($decoded['merkle_root'])
                        ? $decoded['merkle_root'] : null,
                    'ballot_count'  => isset($decoded['ballot_count'])
                        && is_int($decoded['ballot_count'])
                        ? $decoded['ballot_count'] : null,
                    'anchor_status' => (string) ($block['anchor_status'] ?? 'none'),
                    'tx_hash'       => $block['tx_hash'] !== null
                        ? (string) $block['tx_hash'] : null,
                    'near_account'  => $block['near_account'] !== null
                        ? (string) $block['near_account'] : null,
                    'near_network'  => $block['near_network'] !== null
                        ? (string) $block['near_network'] : null,
                    'anchor_error'  => $block['anchor_error'] !== null
                        ? (string) $block['anchor_error'] : null,
                ];
            }
        }

        return null;
    }

    /**
     * Retry anchor untuk election yang sudah di-seal (tombol di UI).
     *
     * Idempotent: kalau sudah 'anchored' tidak memanggil sidecar lagi.
     */
    public static function retryAnchor(int $electionId): array
    {
        if ($electionId <= 0) {
            throw new InvalidArgumentException(
                'Election ID tidak valid.'
            );
        }

        $db = getDB();

        $stmt = $db->prepare(
            "SELECT id FROM elections WHERE id = :id"
        );
        $stmt->execute([':id' => $electionId]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Election tidak ditemukan.');
        }

        $sealed = self::findSealedBlock($db, $electionId);

        if ($sealed === null) {
            throw new RuntimeException(
                'Election belum di-seal — tidak ada yang bisa di-anchor.'
            );
        }

        if ($sealed['anchor_status'] === 'anchored') {
            return [
                'election_id'   => $electionId,
                'anchor_status' => 'anchored',
                'tx_hash'       => $sealed['tx_hash'],
                'near_account'  => $sealed['near_account'],
                'near_network'  => $sealed['near_network'],
                'explorer_url'  => nearExplorerUrl(
                    $sealed['tx_hash'],
                    $sealed['near_network'] ?? 'testnet'
                ),
                'anchor_error'  => null,
                'already'       => true,
            ];
        }

        if ($sealed['merkle_root'] === null) {
            throw new RuntimeException(
                'Block sealed tidak memiliki merkle_root.'
            );
        }

        $anchor = self::publishAnchor(
            $db,
            $electionId,
            $sealed['merkle_root'],
            $sealed['ballot_count'] ?? 0,
            $sealed['id']
        );

        return ['election_id' => $electionId] + $anchor;
    }

    /**
     * Lampirkan hasil perbandingan on-chain ke hasil verifikasi lokal.
     *
     * Field (additive, tidak mengubah `valid` lokal):
     *   onchain_valid        true/false/null (null = belum bisa dicek)
     *   onchain_status       match | mismatch | not_anchored |
     *                        unreachable | disabled | not_sealed
     *   onchain_merkle_root  root dari NEAR (null jika tidak ada)
     *   merkle_root          root lokal hasil hitung ulang dari ballot
     *   tx_hash              tx anchor tersimpan (null jika belum)
     *   anchor_status        none | pending | anchored | failed
     */
    private static function attachOnChainCheck(
        PDO $db,
        int $electionId,
        array $result
    ): array {
        $result += [
            'onchain_valid'       => null,
            'onchain_status'      => 'not_sealed',
            'onchain_merkle_root' => null,
            'onchain_error'       => null,
            'merkle_root'         => null,
            'tx_hash'             => null,
            'anchor_status'       => 'none',
            'anchor_error'        => null,
        ];

        $sealed = self::findSealedBlock($db, $electionId);

        if ($sealed === null) {
            $result['onchain_status'] = 'not_sealed';
            return $result;
        }

        $result['anchor_status'] = $sealed['anchor_status'];
        $result['tx_hash']       = $sealed['tx_hash'];
        $result['anchor_error']  = $sealed['anchor_error'];

        // Root lokal = dihitung ulang dari ballot di DB sekarang.
        $local = self::computeBallotRoot($db, $electionId);
        $result['merkle_root'] = $local['root'];

        if (!nearAnchorConfig()['enabled']) {
            $result['onchain_status'] = 'disabled';
            return $result;
        }

        $read = nearAnchorRead((string) $electionId);

        if (!$read['reachable']) {
            // Sidecar/RPC tidak terjangkau — jujur: belum bisa dicek.
            $result['onchain_status'] = 'unreachable';
            $result['onchain_error']  = $read['error'] ?? null;
            return $result;
        }

        if (!$read['ok']) {
            // Sidecar merespons tapi view call gagal (mis. RPC node
            // sedang tidak sinkron) — bedakan dari "belum di-anchor".
            $result['onchain_status'] = 'read_failed';
            $result['onchain_error']  = $read['error'] ?? null;
            return $result;
        }

        if (!$read['found']) {
            $result['onchain_status'] = 'not_anchored';
            return $result;
        }

        $result['onchain_merkle_root'] = $read['merkle_root'];

        // Bandingkan root on-chain dengan root lokal (bukan dengan
        // isi kolom `data` — kolom itu bisa diedit attacker).
        $result['onchain_valid']  = hash_equals(
            (string) $read['merkle_root'],
            $local['root']
        );
        $result['onchain_status'] = $result['onchain_valid']
            ? 'match'
            : 'mismatch';

        return $result;
    }
}