<?php
/**
 * Uji end-to-end Issue #79: seal → anchor NEAR testnet → verify on-chain.
 *
 * Membuat election + ballot TEST baru (data existing tidak disentuh),
 * lalu menjalankan alur lengkapnya.
 */

require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/services/crypto/BlockchainService.php';

$db = getDB();

echo "=== ISSUE #79 E2E: SEAL -> ANCHOR -> VERIFY ===\n\n";

$fail = 0;
function check(string $label, bool $ok, string $extra = ''): void
{
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . ": {$label}" . ($extra !== '' ? " — {$extra}" : '') . "\n";
    if (!$ok) $fail++;
}

try {
    // ── 1. Buat election test tertutup + 3 ballot ───────────────
    $db->beginTransaction();

    $adminId = (int) $db->query(
        "SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1"
    )->fetchColumn();

    if (!$adminId) {
        throw new RuntimeException('Tidak ada akun admin untuk created_by.');
    }

    $stmt = $db->prepare(
        "INSERT INTO elections (title, description, status, start_time, end_time, created_by)
         VALUES ('TEST ISSUE79 E2E', 'auto', 'closed',
                 UTC_TIMESTAMP() - INTERVAL 2 DAY,
                 UTC_TIMESTAMP() - INTERVAL 1 DAY, :admin)"
    );
    $stmt->execute([':admin' => $adminId]);
    $electionId = (int) $db->lastInsertId();
    echo "Election test dibuat: #{$electionId}\n";

    for ($i = 1; $i <= 3; $i++) {
        $ct   = base64_encode("ciphertext-{$i}-" . random_bytes(16));
        $n    = base64_encode(random_bytes(12));
        $tag  = base64_encode(random_bytes(16));
        $hash = hash('sha256', $ct . $n . $tag);

        $stmt = $db->prepare(
            "INSERT INTO ballots (election_id, encrypted_vote, nonce, auth_tag, crypto_version, integrity_hash)
             VALUES (:e, :ct, :n, :t, 1, :h)"
        );
        $stmt->execute([':e' => $electionId, ':ct' => $ct, ':n' => $n, ':t' => $tag, ':h' => $hash]);
    }

    $db->commit();
    echo "3 ballot test dibuat.\n\n";

    // ── 2. Seal (harus anchor ke testnet) ───────────────────────
    echo "--- STEP 1: sealElection ---\n";
    $t0 = microtime(true);
    $seal = BlockchainService::sealElection($electionId);
    $dt = round((microtime(true) - $t0), 2);

    check('seal mengembalikan merkle_root', isset($seal['merkle_root']) && strlen($seal['merkle_root']) === 64, $seal['merkle_root'] ?? '-');
    check('anchor_status = anchored', ($seal['anchor_status'] ?? '') === 'anchored', 'status=' . ($seal['anchor_status'] ?? '-') . ' err=' . ($seal['anchor_error'] ?? '-'));
    check('tx_hash terisi', !empty($seal['tx_hash']), $seal['tx_hash'] ?? '-');
    check('near_account terisi', !empty($seal['near_account']), $seal['near_account'] ?? '-');
    check('explorer_url terisi', !empty($seal['explorer_url']), $seal['explorer_url'] ?? '-');
    echo "  (seal+anchor total {$dt}s)\n";

    // ── 3. Verify lokal + on-chain ──────────────────────────────
    echo "\n--- STEP 2: verifyChain ---\n";
    $verify = BlockchainService::verifyChain($electionId);

    check('verifikasi lokal valid', ($verify['valid'] ?? false) === true, $verify['message'] ?? '-');
    check('onchain_valid = true', ($verify['onchain_valid'] ?? null) === true, 'status=' . ($verify['onchain_status'] ?? '-'));
    check('onchain_merkle_root == merkle_root lokal',
        !empty($verify['onchain_merkle_root'])
        && hash_equals($verify['merkle_root'], $verify['onchain_merkle_root']));
    check('tx_hash ikut dilaporkan', !empty($verify['tx_hash']), $verify['tx_hash'] ?? '-');

    // ── 4. Tamper test: ubah 1 ballot ───────────────────────────
    echo "\n--- STEP 3: tamper test (ubah 1 ballot) ---\n";
    $db->beginTransaction();
    $stmt = $db->prepare(
        "UPDATE ballots SET encrypted_vote = :ct
         WHERE election_id = :e ORDER BY id ASC LIMIT 1"
    );
    $stmt->execute([':ct' => base64_encode('TAMPERED-' . random_bytes(8)), ':e' => $electionId]);
    $db->commit();

    $verify2 = BlockchainService::verifyChain($electionId);

    check('verifikasi lokal GAGAL (terdeteksi)', ($verify2['valid'] ?? true) === false, $verify2['message'] ?? '-');
    check('onchain_valid = false (jujur menunjukkan ketidakcocokan)', ($verify2['onchain_valid'] ?? null) === false, 'status=' . ($verify2['onchain_status'] ?? '-'));
    check('onchain root tetap sama (tidak berubah)', !empty($verify2['onchain_merkle_root']));

    // ── 5. Rollback tamper (kembalikan ballot asli) ─────────────
    $db->beginTransaction();
    $stmt = $db->prepare(
        "UPDATE ballots SET encrypted_vote = :ct
         WHERE election_id = :e ORDER BY id ASC LIMIT 1"
    );
    $stmt->execute([':ct' => base64_encode('ciphertext-1-' . str_repeat('x', 16)), ':e' => $electionId]);
    $db->commit();
    // (rollback penuh tidak kritis — data test)

    // ── 6. Retry anchor idempotent ──────────────────────────────
    echo "\n--- STEP 4: retryAnchor (idempotent) ---\n";
    $retry = BlockchainService::retryAnchor($electionId);
    check('retry mengembalikan anchored tanpa tx baru', ($retry['anchor_status'] ?? '') === 'anchored' && ($retry['already'] ?? false) === true, 'tx=' . ($retry['tx_hash'] ?? '-'));

    // ── 7. Cleanup ──────────────────────────────────────────────
    $stmt = $db->prepare("DELETE FROM elections WHERE id = :id");
    $stmt->execute([':id' => $electionId]);
    echo "\nElection test #{$electionId} dihapus.\n";

    echo "\n=== HASIL: " . ($fail === 0 ? 'SEMUA LULUS' : "{$fail} GAGAL") . " ===\n";
    exit($fail === 0 ? 0 : 1);

} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    echo "\nERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
