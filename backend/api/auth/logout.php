<?php

/**
 * POST /auth/logout
 *
 * Hapus sesi aktif di server (user_sessions) berdasarkan sid dari JWT.
 *
 * Response 200:
 *   { "message": "Logout berhasil." }
 */

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/jwt.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method tidak diizinkan.'], 405);
}

// Ambil token dari header Authorization
$header = $_SERVER['HTTP_AUTHORIZATION']
       ?? $_SERVER['HTTP_AUTHORIZATION'] // Apache
       ?? getallheaders()['Authorization']
       ?? getallheaders()['authorization']
       ?? '';

$sid = null;
if (str_starts_with($header, 'Bearer ')) {
    $token = substr($header, 7);
    $payload = verifyJwt($token);
    if ($payload !== false) {
        $sid = $payload['sid'] ?? null;
    }
}

// Hapus sesi di database jika sid valid
if ($sid !== null) {
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM `user_sessions` WHERE `id` = ?');
    $stmt->execute([$sid]);
}

jsonResponse(['message' => 'Logout berhasil.']);
