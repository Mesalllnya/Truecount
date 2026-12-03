<?php

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/crypto/BlockchainService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

// Hanya admin yang boleh menerbitkan anchor.
$authUser = requireAdmin();

$electionId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$electionId || $electionId <= 0) {
    jsonResponse(['error' => 'Election ID tidak valid.'], 400);
}

try {
    $result = BlockchainService::retryAnchor($electionId);

    jsonResponse([
        'success' => $result['anchor_status'] === 'anchored',
        'message' => $result['anchor_status'] === 'anchored'
            ? 'Anchor on-chain berhasil.'
            : 'Anchor on-chain gagal: ' . ($result['anchor_error'] ?? 'tidak diketahui'),
        'data' => $result,
    ], $result['anchor_status'] === 'anchored' ? 200 : 502);

} catch (BlockchainIntegrityException $e) {
    // 409 Conflict: data lokal korup / tidak konsisten. Anchor TIDAK
    // dikirim ke sidecar, jadi UI harus menampilkannya sebagai error
    // integritas (bukan sekadar "belum bisa di-anchor").
    jsonResponse([
        'error' => $e->getMessage(),
        'code'  => 'blockchain_integrity_failed',
    ], 409);

} catch (InvalidArgumentException $e) {
    jsonResponse(['error' => $e->getMessage()], 400);

} catch (RuntimeException $e) {
    jsonResponse(['error' => $e->getMessage()], 422);
}
