<?php
/**
 * Gerbang integritas pre-anchor (BlockchainService::assertAnchorIntegrity).
 *
 * Membuktikan bahwa backend TIDAK memanggil sidecar `POST /anchor` bila:
 *   1. merkle_root di block election_sealed tidak cocok dengan ballots
 *      yang ada di DB saat ini; atau
 *   2. hash-chain lokal rusak (current_hash tidak cocok).
 *
 * Selain itu, saat chain valid, gate harus meloloskan anchoring
 * (di sini sidecar diarahkan ke port mati sehingga hasilnya 'pending',
 * bukan exception).
 *
 * PERILAKU DATA:
 * - Membuat SATU election uji berstatus closed + 2 ballot.
 * - Election uji (beserta blocks/ballots via ON DELETE CASCADE) dihapus
 *   di blok finally, termasuk bila tes gagal.
 * - Tidak menyentuh election lain (mis. pemilu yang sedang aktif).
 *
 * Jalankan: php tests/blockchain/test-anchor-integrity-gate.php
 */

require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/services/crypto/BlockchainService.php';

$db = getDB();
$fail = 0;

function check(string $label, bool $ok, string $extra = ''): void
{
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . ": {$label}"
        . ($extra !== '' ? " — {$extra}" : '') . "\n";
    if (!$ok) {
        $fail++;
    }
}

function insertBallot(PDO $db, int $electionId, string $seed): int
{
    $ct = base64_encode($seed . random_bytes(8));
    $n  = base64_encode(random_bytes(12));
    $t  = base64_encode(random_bytes(16));

    $stmt = $db->prepare(
        "INSERT INTO ballots
         (election_id, encrypted_vote, nonce, auth_tag,
          crypto_version, integrity_hash)
         VALUES (:e, :c, :n, :t, 1, :h)"
    );
    $stmt->execute([
        ':e' => $electionId,
        ':c' => $ct,
        ':n' => $n,
        ':t' => $t,
        ':h' => hash('sha256', $ct . $n . $t),
    ]);

    return (int) $db->lastInsertId();
}

function sealedBlock(PDO $db, int $electionId): array
{
    $stmt = $db->prepare(
        "SELECT id, data
         FROM blocks
         WHERE election_id = :e
         ORDER BY block_index DESC
         LIMIT 1"
    );
    $stmt->execute([':e' => $electionId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException('Block terakhir tidak ditemukan.');
    }

    return $row;
}

function anchorColumns(PDO $db, int $blockId): array
{
    $stmt = $db->prepare(
        "SELECT anchor_status, anchor_error
         FROM blocks
         WHERE id = :id"
    );
    $stmt->execute([':id' => $blockId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: ['anchor_status' => null, 'anchor_error' => null];
}

echo "=== ANCHOR INTEGRITY GATE TEST ===\n\n";

$electionId = null;
$extraBallotId = null;

try {
    $adminId = (int) $db->query(
        "SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1"
    )->fetchColumn();

    if ($adminId <= 0) {
        throw new RuntimeException('Tidak ada user admin untuk created_by.');
    }

    // ── Fixture: 1 election closed + 2 ballot ──────────────────
    $db->beginTransaction();

    $stmt = $db->prepare(
        "INSERT INTO elections
         (title, description, status, start_time, end_time, created_by)
         VALUES
         (:t, 'auto test anchor integrity gate', 'closed',
          UTC_TIMESTAMP() - INTERVAL 2 DAY,
          UTC_TIMESTAMP() - INTERVAL 1 DAY, :a)"
    );
    $stmt->execute([
        ':t' => 'TEST-ANCHOR-GATE-' . strtoupper(bin2hex(random_bytes(3))),
        ':a' => $adminId,
    ]);
    $electionId = (int) $db->lastInsertId();

    insertBallot($db, $electionId, 'gate-a');
    insertBallot($db, $electionId, 'gate-b');

    $db->commit();

    echo "Election uji #{$electionId} dibuat (closed, 2 ballot).\n\n";

    // ── 1) Seal TANPA anchor (tidak menyentuh jaringan) ────────
    echo "--- 1. Seal lokal (anchor dimatikan) ---\n";
    $_ENV['NEAR_ANCHOR_ENABLED'] = 'false';

    $seal = BlockchainService::sealElection($electionId);

    check(
        'seal lokal sukses',
        !empty($seal['merkle_root']),
        $seal['merkle_root'] ?? '-'
    );
    check(
        'anchor_status = none (anchor dimatikan)',
        ($seal['anchor_status'] ?? '') === 'none',
        'status=' . ($seal['anchor_status'] ?? '-')
    );

    $verify = BlockchainService::verifyChain($electionId);
    check(
        'verifyChain valid setelah seal',
        ($verify['valid'] ?? false) === true,
        $verify['message'] ?? '-'
    );

    // ── 2) Chain valid → gate meloloskan (sidecar tak terjangkau) ─
    echo "\n--- 2. Gate lolos untuk chain valid ---\n";

    // Anchor diaktifkan, tetapi diarahkan ke port mati supaya tes tidak
    // pernah benar-benar menulis ke NEAR. Gate harus lolos, lalu
    // kegagalan jaringan dicatat sebagai 'pending' (bukan exception).
    $_ENV['NEAR_ANCHOR_ENABLED'] = 'true';
    $_ENV['NEAR_ANCHOR_URL'] = 'http://127.0.0.1:9';
    $_ENV['NEAR_ANCHOR_TIMEOUT'] = '1';

    $retry = BlockchainService::retryAnchor($electionId);
    check(
        'retryAnchor tidak melempar untuk chain valid',
        true
    );
    check(
        'status pending karena sidecar tidak terjangkau',
        ($retry['anchor_status'] ?? '') === 'pending',
        'status=' . ($retry['anchor_status'] ?? '-')
            . ' err=' . ($retry['anchor_error'] ?? '-')
    );

    $block = sealedBlock($db, $electionId);
    $before = anchorColumns($db, (int) $block['id']);

    // ── 3) Ballot bertambah → merkle_root tidak cocok ──────────
    echo "\n--- 3. Ballot berubah setelah seal (merkle mismatch) ---\n";

    $extraBallotId = insertBallot($db, $electionId, 'gate-c');

    $caught = null;
    try {
        BlockchainService::retryAnchor($electionId);
    } catch (BlockchainIntegrityException $e) {
        $caught = $e;
    } catch (Throwable $e) {
        // Tipe salah → tetap dihitung gagal di bawah.
        $caught = $e;
    }

    check(
        'retryAnchor ditolak dengan BlockchainIntegrityException',
        $caught instanceof BlockchainIntegrityException,
        $caught ? get_class($caught) . ': ' . $caught->getMessage() : 'tidak ada exception'
    );
    check(
        'pesan menyebut merkle_root / ballot',
        $caught instanceof BlockchainIntegrityException
            && (stripos($caught->getMessage(), 'merkle_root') !== false
                || stripos($caught->getMessage(), 'Merkle root') !== false
                || stripos($caught->getMessage(), 'ballot') !== false),
        $caught ? $caught->getMessage() : '-'
    );

    $after = anchorColumns($db, (int) $block['id']);
    check(
        'kolom anchor tidak berubah (sidecar tidak dipanggil)',
        $after['anchor_status'] === $before['anchor_status']
            && $after['anchor_error'] === $before['anchor_error'],
        'status=' . ($after['anchor_status'] ?? '-')
    );

    // ── 4) Hash chain dirusak → current_hash tidak cocok ───────
    echo "\n--- 4. Block data dirusak (hash chain putus) ---\n";

    if ($extraBallotId !== null) {
        $stmt = $db->prepare("DELETE FROM ballots WHERE id = :id");
        $stmt->execute([':id' => $extraBallotId]);
        $extraBallotId = null;
    }

    $block = sealedBlock($db, $electionId);
    $decoded = json_decode($block['data'], true);

    if (!is_array($decoded) || !isset($decoded['merkle_root'])) {
        throw new RuntimeException('Data sealed block tidak valid.');
    }

    // Ubah 1 karakter hex root tetapi JANGAN hitung ulang current_hash.
    $root = $decoded['merkle_root'];
    $root[0] = $root[0] === '0' ? '1' : '0';
    $decoded['merkle_root'] = $root;

    $stmt = $db->prepare(
        "UPDATE blocks SET data = :data WHERE id = :id"
    );
    $stmt->execute([
        ':data' => json_encode(
            $decoded,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ),
        ':id' => (int) $block['id'],
    ]);

    $caught = null;
    try {
        BlockchainService::retryAnchor($electionId);
    } catch (BlockchainIntegrityException $e) {
        $caught = $e;
    } catch (Throwable $e) {
        $caught = $e;
    }

    check(
        'retryAnchor ditolak dengan BlockchainIntegrityException',
        $caught instanceof BlockchainIntegrityException,
        $caught ? get_class($caught) . ': ' . $caught->getMessage() : 'tidak ada exception'
    );
    check(
        'pesan menyebut current hash tidak cocok',
        $caught instanceof BlockchainIntegrityException
            && stripos($caught->getMessage(), 'hash') !== false,
        $caught ? $caught->getMessage() : '-'
    );

    $after = anchorColumns($db, (int) $block['id']);
    check(
        'kolom anchor tetap tidak berubah (sidecar tidak dipanggil)',
        $after['anchor_status'] === $before['anchor_status']
            && $after['anchor_error'] === $before['anchor_error'],
        'status=' . ($after['anchor_status'] ?? '-')
    );

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . "\n"
        . $e->getTraceAsString() . "\n";
    $fail++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    if ($extraBallotId !== null) {
        try {
            $stmt = $db->prepare("DELETE FROM ballots WHERE id = :id");
            $stmt->execute([':id' => $extraBallotId]);
        } catch (Throwable $ignored) {
        }
    }

    if ($electionId !== null) {
        try {
            // blocks + ballots ikut terhapus via ON DELETE CASCADE.
            $stmt = $db->prepare("DELETE FROM elections WHERE id = :id");
            $stmt->execute([':id' => $electionId]);
            echo "\nElection uji #{$electionId} dihapus.\n";
        } catch (Throwable $cleanupError) {
            echo "\n[CRITICAL] Gagal menghapus election uji #{$electionId}: "
                . $cleanupError->getMessage() . "\n";
            $fail++;
        }
    }
}

echo "\n=== HASIL: " . ($fail === 0 ? 'SEMUA LULUS' : "{$fail} GAGAL") . " ===\n";
exit($fail === 0 ? 0 : 1);
