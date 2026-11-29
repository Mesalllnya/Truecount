<?php
/**
 * Uji fallback offline Issue #79: sidecar mati → seal TETAP sukses
 * dengan anchor_status 'pending', dan verify melaporkan 'unreachable'
 * secara jujur tanpa menggagalkan verifikasi lokal.
 *
 * Pastikan sidecar SEDANG MATI sebelum menjalankan skrip ini.
 */

require_once 'D:/3_Coding/3_Project/trueCount/Truecount/backend/config/database.php';
require_once 'D:/3_Coding/3_Project/trueCount/Truecount/backend/services/crypto/BlockchainService.php';

$db = getDB();
$fail = 0;
function check(string $label, bool $ok, string $extra = ''): void
{
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . ": {$label}" . ($extra !== '' ? " — {$extra}" : '') . "\n";
    if (!$ok) $fail++;
}

// Pastikan sidecar benar-benar mati.
$cfg = nearAnchorConfig();
$ctx = stream_context_create(['http' => ['timeout' => 2]]);
$alive = @file_get_contents($cfg['url'] . '/health', false, $ctx) !== false;
if ($alive) {
    echo "ABORT: sidecar masih hidup. Matikan dulu (npm start di background).\n";
    exit(2);
}
echo "Sidecar dipastikan MATI. Config url={$cfg['url']} enabled=" . var_export($cfg['enabled'], true) . "\n\n";

try {
    $adminId = (int) $db->query("SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1")->fetchColumn();

    $db->beginTransaction();
    $s = $db->prepare("INSERT INTO elections (title, description, status, start_time, end_time, created_by) VALUES ('TEST79 OFFLINE','auto','closed',UTC_TIMESTAMP()-INTERVAL 2 DAY,UTC_TIMESTAMP()-INTERVAL 1 DAY,:a)");
    $s->execute([':a' => $adminId]);
    $eid = (int) $db->lastInsertId();
    for ($i = 1; $i <= 2; $i++) {
        $ct = base64_encode("of$i" . random_bytes(8));
        $n  = base64_encode(random_bytes(12));
        $t  = base64_encode(random_bytes(16));
        $x  = $db->prepare("INSERT INTO ballots (election_id,encrypted_vote,nonce,auth_tag,crypto_version,integrity_hash) VALUES(:e,:c,:n,:t,1,:h)");
        $x->execute([':e' => $eid, ':c' => $ct, ':n' => $n, ':t' => $t, ':h' => hash('sha256', $ct . $n . $t)]);
    }
    $db->commit();
    echo "Election test #{$eid} dibuat.\n\n";

    // ── Seal tanpa sidecar ─────────────────────────────────────
    echo "--- sealElection (sidecar mati) ---\n";
    $t0 = microtime(true);
    $seal = BlockchainService::sealElection($eid);
    $dt = round(microtime(true) - $t0, 2);

    check('seal TETAP sukses (tidak exception)', !empty($seal['merkle_root']), $seal['merkle_root']);
    check('anchor_status = pending', ($seal['anchor_status'] ?? '') === 'pending', 'status=' . ($seal['anchor_status'] ?? '-'));
    check('tx_hash kosong (jujur)', empty($seal['tx_hash']));
    check('anchor_error terisi', !empty($seal['anchor_error']), $seal['anchor_error'] ?? '-');
    echo "  (seal total {$dt}s — tidak hang menunggu timeout lama)\n";

    // ── Verify lokal harus tetap jalan ─────────────────────────
    echo "\n--- verifyChain (sidecar mati) ---\n";
    $v = BlockchainService::verifyChain($eid);

    check('verifikasi lokal TETAP valid', ($v['valid'] ?? false) === true, $v['message'] ?? '-');
    check('onchain_status = unreachable', ($v['onchain_status'] ?? '') === 'unreachable', 'status=' . ($v['onchain_status'] ?? '-'));
    check('onchain_valid = null (belum bisa dicek)', array_key_exists('onchain_valid', $v) && $v['onchain_valid'] === null);
    check('anchor_status ikut dilaporkan', ($v['anchor_status'] ?? '') === 'pending');

    // ── Retry saat sidecar mati juga tidak boleh melempar ──────
    echo "\n--- retryAnchor (sidecar mati) ---\n";
    $r = BlockchainService::retryAnchor($eid);
    check('retry tidak exception, status pending', ($r['anchor_status'] ?? '') === 'pending', 'err=' . ($r['anchor_error'] ?? '-'));

    $s = $db->prepare("DELETE FROM elections WHERE id=:id");
    $s->execute([':id' => $eid]);
    echo "\nElection test #{$eid} dihapus.\n";

    echo "\n=== HASIL: " . ($fail === 0 ? 'SEMUA LULUS' : "{$fail} GAGAL") . " ===\n";
    exit($fail === 0 ? 0 : 1);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    echo "\nERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
