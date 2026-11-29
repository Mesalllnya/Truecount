<?php

/**
 * Auth middleware - verifikasi JWT dari header Authorization.
 *
 * Cara pakai di endpoint yang butuh auth:
 *
 *   require_once __DIR__ . '/../../middleware/auth.php';
 *   $authUser = requireAuth();   // returns payload array, atau exit 401
 */

require_once __DIR__ . '/../helpers/jwt.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Ambil token dari header Authorization: Bearer <token>
 */
function getBearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION']
           ?? $_SERVER['HTTP_AUTHORIZATION'] // Apache
           ?? getallheaders()['Authorization']
           ?? getallheaders()['authorization']
           ?? '';

    if (str_starts_with($header, 'Bearer ')) {
        return substr($header, 7);
    }

    return null;
}

/**
 * Validasi sesi di database berdasarkan session ID (sid).
 * Mengembalikan true jika sesi valid dan aktif.
 */
function validateSession(string $sid, int $userId): bool
{
    $db = getDB();
    
    // Bersihkan sesi kedaluwarsa (lazy cleanup)
    $db->exec('DELETE FROM `user_sessions` WHERE `expires_at` < NOW()');
    
    $stmt = $db->prepare(
        'SELECT 1 FROM `user_sessions` 
         WHERE `id` = ? AND `user_id` = ? AND `revoked_at` IS NULL AND `expires_at` > NOW() 
         LIMIT 1'
    );
    $stmt->execute([$sid, $userId]);
    return (bool)$stmt->fetch();
}

/**
 * Paksa autentikasi. Jika token tidak valid / tidak ada, langsung 401 dan exit.
 *
 * @return array  JWT payload (sub, username, email, role, iat, exp, sid)
 */
function requireAuth(): array
{
    $token = getBearerToken();

    if ($token === null) {
        jsonResponse(['error' => 'Token tidak ditemukan. Silakan login terlebih dahulu.'], 401);
    }

    $payload = verifyJwt($token);

    if ($payload === false) {
        jsonResponse(['error' => 'Token tidak valid atau sudah kedaluwarsa.'], 401);
    }

    // Validasi session ID (sid) - token lama tanpa sid dianggap tidak valid
    $sid = $payload['sid'] ?? null;
    $userId = $payload['sub'] ?? null;

    if ($sid === null || $userId === null) {
        jsonResponse(['error' => 'Sesi tidak valid atau sudah berakhir. Silakan login kembali.'], 401);
    }

    // Cek sesi di database
    if (!validateSession($sid, (int)$userId)) {
        jsonResponse(['error' => 'Sesi tidak valid atau sudah berakhir. Silakan login kembali.'], 401);
    }

    return $payload;
}

/**
 * Paksa autentikasi + role admin. Jika bukan admin, langsung 403 dan exit.
 *
 * @return array  JWT payload (sub, username, email, role, iat, exp)
 */
function requireAdmin(): array
{
    $user = requireAuth();

    if (($user['role'] ?? '') !== 'admin') {
        jsonResponse(['error' => 'Akses ditolak. Hanya admin yang diizinkan.'], 403);
    }

    return $user;
}

/**
 * Paksa autentikasi + role admin atau dev.
 * Jika bukan admin/dev, langsung 403 dan exit.
 *
 * @return array  JWT payload (sub, username, email, role, iat, exp)
 */
function requireDevOrAdmin(): array
{
    $user = requireAuth();

    $role = $user['role'] ?? '';
    if ($role !== 'admin' && $role !== 'dev') {
        jsonResponse(['error' => 'Akses ditolak. Hanya admin atau developer yang diizinkan.'], 403);
    }

    return $user;
}
