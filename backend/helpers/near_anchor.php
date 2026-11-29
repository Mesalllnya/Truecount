<?php

/**
 * NEAR Anchor Client - TrueCount
 *
 * HTTP client ke sidecar Node (sidecar/src/server.js) yang memegang
 * kunci NEAR. Backend PHP TIDAK pernah memegang kunci privat — hanya
 * memanggil sidecar lewat HTTP lokal.
 *
 * Config (.env):
 *   NEAR_ANCHOR_URL=http://127.0.0.1:8787   (default)
 *   NEAR_ANCHOR_ENABLED=true                (default)
 *   NEAR_ANCHOR_TIMEOUT=30                  (detik, untuk anchor)
 *
 * Sengaja memakai file_get_contents + stream context (bukan curl)
 * agar tidak bergantung pada ekstensi curl — image Docker php:apche
 * tidak selalu menyertakannya.
 */

function nearAnchorConfig(): array
{
    return [
        'enabled' => filter_var(
            $_ENV['NEAR_ANCHOR_ENABLED'] ?? 'true',
            FILTER_VALIDATE_BOOLEAN
        ),
        'url' => rtrim(
            $_ENV['NEAR_ANCHOR_URL'] ?? 'http://127.0.0.1:8787',
            '/'
        ),
        'timeout' => (int) ($_ENV['NEAR_ANCHOR_TIMEOUT'] ?? 30),
    ];
}

/**
 * Panggil endpoint sidecar.
 *
 * @param string $method  GET atau POST
 * @param string $path    mis. '/anchor' atau '/read/3'
 * @param ?array $payload Body JSON (untuk POST)
 * @param ?int   $timeout Detik; null = pakai NEAR_ANCHOR_TIMEOUT
 *
 * @return array{
 *   ok: bool,          // true kalau HTTP 2xx DAN (kalau ada) success=true
 *   reachable: bool,   // true kalau sidecar merespons (apa pun statusnya)
 *   status: int,       // HTTP status; 0 = koneksi gagal
 *   data: ?array,      // decoded JSON response
 *   error: ?string     // pesan kesalahan manusiawi
 * }
 */
function nearAnchorRequest(
    string $method,
    string $path,
    ?array $payload = null,
    ?int $timeout = null
): array {
    $cfg = nearAnchorConfig();
    $timeout = $timeout ?? $cfg['timeout'];

    $headers = "Content-Type: application/json\r\n"
             . "Accept: application/json\r\n";

    $options = [
        'http' => [
            'method'        => $method,
            'header'        => $headers,
            'timeout'       => $timeout,
            'ignore_errors' => true,   // baca body utk 4xx/5xx juga
            'content'       => $payload !== null
                ? json_encode($payload, JSON_UNESCAPED_SLASHES)
                : '',
        ],
    ];

    $context = stream_context_create($options);
    $body = @file_get_contents($cfg['url'] . $path, false, $context);

    // Koneksi gagal (sidecar mati / port salah) — TANPA response header.
    if ($body === false && empty($http_response_header)) {
        return [
            'ok'        => false,
            'reachable' => false,
            'status'    => 0,
            'data'      => null,
            'error'     => 'Sidecar NEAR anchor tidak terjangkau di ' . $cfg['url'],
        ];
    }

    $status = 0;
    if (!empty($http_response_header[0])
        && preg_match('#\s(\d{3})\s#', $http_response_header[0] . ' ', $m)
    ) {
        $status = (int) $m[1];
    }

    $decoded = json_decode((string) $body, true);

    $ok = $status >= 200 && $status < 300
        && is_array($decoded)
        && ($decoded['success'] ?? true) === true;

    $error = null;
    if (!$ok) {
        $error = $decoded['error']
            ?? ('Sidecar merespons HTTP ' . $status);
    }

    return [
        'ok'        => $ok,
        'reachable' => true,
        'status'    => $status,
        'data'      => is_array($decoded) ? $decoded : null,
        'error'     => $error,
    ];
}

/**
 * Terbitkan Merkle root ke NEAR testnet (function call `set`).
 *
 * @return array hasil nearAnchorRequest() + explorer_url jika sukses
 */
function nearAnchorPublish(
    string $electionId,
    string $merkleRoot,
    int $ballotCount
): array {
    return nearAnchorRequest('POST', '/anchor', [
        'election_id'  => (string) $electionId,
        'merkle_root'  => $merkleRoot,
        'ballot_count' => $ballotCount,
    ]);
}

/**
 * Baca root on-chain untuk sebuah election (view call `get`, gratis).
 *
 * @return array{found: bool, merkle_root: ?string} + field nearAnchorRequest
 */
function nearAnchorRead(string $electionId): array
{
    $result = nearAnchorRequest('GET', '/read/' . rawurlencode($electionId), null, 15);

    $found = $result['ok']
        && !empty($result['data']['found'])
        && is_string($result['data']['merkle_root'] ?? null);

    return $result + [
        'found'        => $found,
        'merkle_root'  => $found ? $result['data']['merkle_root'] : null,
    ];
}

/**
 * Bangun URL explorer untuk sebuah tx hash.
 */
function nearExplorerUrl(?string $txHash, string $network = 'testnet'): ?string
{
    if ($txHash === null || $txHash === '') {
        return null;
    }
    $host = $network === 'mainnet' ? 'nearblocks.io' : 'testnet.nearblocks.io';
    return "https://{$host}/txns/{$txHash}";
}
