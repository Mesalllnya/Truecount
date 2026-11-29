<?php

/**
 * Global CORS + JSON headers.
 * Di-include sekali di index.php / setiap entry-point API.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/storage.php';

header('Content-Type: application/json; charset=UTF-8');

// CORS: izinkan origin frontend (browser dev) + origin webview Tauri (desktop)
$allowedOrigins = [
    FRONTEND_ORIGIN,
    'http://tauri.localhost',   // Windows WebView2
    'tauri://localhost',        // macOS / Linux WebKitGTK
];
$origin = rtrim($_SERVER['HTTP_ORIGIN'] ?? '', '/');

// Origin lokal (localhost / 127.0.0.1 / [::1]) diizinkan dengan PORT BERAPA PUN -
// Vite dev server pakai host 127.0.0.1:5173, jangan diblokir hanya karena
// port/host penulisannya beda dari FRONTEND_ORIGIN.
$isLocalOrigin = (bool) preg_match(
    '#^https?://(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$#i',
    $origin
);

// Origin dari perangkat di jaringan lokal (IP privat, mis. http://192.168.2.102:5173)
// juga diizinkan - client demo membuka frontend lewat IP LAN laptop server,
// dan tanpa ini browser menolak respons API (CORS) walau request-nya sampai.
$isPrivateOrigin = (bool) preg_match(
    '#^https?://(10\.\d{1,3}\.\d{1,3}\.\d{1,3}|192\.168\.\d{1,3}\.\d{1,3}|172\.(1[6-9]|2\d|3[01])\.\d{1,3}\.\d{1,3})(:\d+)?$#i',
    $origin
);

// Origin dari Cloudflare Tunnel (trycloudflare.com) - untuk demo external
$isCloudflareTunnel = (bool) preg_match(
    '#^https?://([a-z0-9-]+\.)*trycloudflare\.com/?$#i',
    $origin
);

$allowOrigin = (in_array($origin, $allowedOrigins, true) || $isLocalOrigin || $isPrivateOrigin || $isCloudflareTunnel)
    ? $origin
    : FRONTEND_ORIGIN;

error_log("[CORS DEBUG] origin='$origin', local=$isLocalOrigin, private=$isPrivateOrigin, cf=$isCloudflareTunnel, allow=$allowOrigin");

header('Access-Control-Allow-Origin: ' . $allowOrigin);
header('Vary: Origin');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Vigenere-Key');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Private-Network: true');

// Pre-flight: browser mengirim OPTIONS sebelum request utama
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Mengembalikan response JSON dan menghentikan eksekusi.
 *
 * @param mixed $data    Data yang akan di-encode.
 * @param int   $status  HTTP status code.
 */
function jsonResponse(mixed $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
