<?php

/**
 * Audio Obfuscation Service
 * TrueCount - Cryptography Module
 *
 * Mengenkripsi/mengobfuscate file audio agar tetap valid dibuka oleh media
 * player eksternal (header container dipertahankan), namun saat diputar di luar
 * aplikasi terdengar tidak jelas / seperti radio rusak (garbled static, crackle,
 * carrier sputter) dan tidak dapat dipahami.
 *
 * Ketika diputar melalui aplikasi TrueCount, de-obfuscation membalik seluruh
 * transformasi secara lossless (bit-for-bit) sehingga suara asli kembali jernih.
 *
 * Mode v2 (default, 'radio_v2'):
 *   - 16-bit PCM WAV:
 *       1. Parse chunk RIFF/WAVE hingga subchunk 'data' (mendukung chunk ekstra).
 *       2. Keystream AES-256-CTR per file (HMAC-SHA256 key derivation dari
 *          CHACHA20_KEY_B64 + nonce 128-bit) — tanpa repeating key.
 *       3. Transformasi bijective 3-tahap pada samples 16-bit:
 *          - Stage 1: Intra-frame Fisher-Yates permutation (~45 ms) untuk
 *                     menghancurkan struktur waktu & formant ucapan.
 *          - Stage 2: Polarity flip acak + XOR 11-bit bawah per sample untuk
 *                     meratakan spektrum (unintelligible broadband burst).
 *          - Stage 3: Penambahan sinyal interferensi radio rusak (filtered
 *                     static, AM sputter envelope, crackle pops, carrier drift)
 *                     modulo 2^16 — 100% dapat dibalik tepat tanpa loss.
 *   - Format lain (MP3/OGG/WebM/MP4/AAC/FLAC/WAV non-16bit):
 *       Header signature dipertahankan, payload di-XOR dengan AES-256-CTR.
 *
 * Mode v1 (legacy, 'v1' / auth_tag = 'obfuscated'):
 *   Dipertahankan hanya untuk kompatibilitas dekripsi file lama.
 */

require_once __DIR__ . '/../../config/env.php';

class AudioObfuscationService
{
    public const MODE_V2 = 'radio_v2';
    public const MODE_V1 = 'v1';

    /**
     * Offset (byte) header yang dipertahankan apa adanya per MIME type
     * untuk format non-PCM atau mode legacy v1.
     */
    private const HEADER_OFFSETS = [
        'audio/wav'   => 44,
        'audio/x-wav' => 44,
        'audio/webm'  => 4,
        'video/webm'  => 4,
        'audio/ogg'   => 4,
        'audio/mpeg'  => 3,
        'audio/mp4'   => 8,
        'video/mp4'   => 8,
        'audio/aac'   => 2,
        'audio/flac'  => 4,
    ];

    private const DEFAULT_OFFSET = 4;
    private const NONCE_LENGTH   = 16; // bytes -> 32 hex chars

    /** Ukuran chunk pemrosesan (jumlah sample 16-bit) untuk menjaga pemakaian RAM tetap kecil. */
    private const CHUNK_FRAMES = 16;

    /**
     * Lookup table sinus 256 entri [-1.0, 1.0] untuk generator heterodyne radio.
     *
     * @var float[]|null
     */
    private static ?array $sineLut = null;

    // ------------------------------------------------------------------ //
    //  Public API                                                          //
    // ------------------------------------------------------------------ //

    /**
     * Obfuscate audio bytes menggunakan cipher v2 (broken-radio untuk 16-bit PCM WAV,
     * AES-256-CTR untuk format lainnya).
     *
     * @param  string $audioBytes  Plaintext audio (raw bytes)
     * @param  string $mimeType    MIME type (mis. 'audio/wav', 'audio/x-wav')
     * @return array{data: string, nonce: string, mode: string}
     */
    public static function obfuscate(string $audioBytes, string $mimeType): array
    {
        $nonce     = bin2hex(random_bytes(self::NONCE_LENGTH)); // 32 hex chars
        $masterKey = self::getKey();

        if ($mimeType === 'audio/wav' || $mimeType === 'audio/x-wav') {
            $wavInfo = self::parseWavPcm($audioBytes);

            if ($wavInfo !== null && $wavInfo['audioFormat'] === 1 && $wavInfo['bitsPerSample'] === 16 && $wavInfo['dataSize'] >= 4) {
                $dataOffset = $wavInfo['dataOffset'];
                $pcmLen     = $wavInfo['dataSize'] - ($wavInfo['dataSize'] % 2);

                $prefix  = substr($audioBytes, 0, $dataOffset);
                $pcmData = substr($audioBytes, $dataOffset, $pcmLen);
                $suffix  = substr($audioBytes, $dataOffset + $pcmLen);

                $scrambledPcm = self::transformWavPcm16(
                    $pcmData,
                    $masterKey,
                    $nonce,
                    $wavInfo['sampleRate'],
                    $wavInfo['channels'],
                    true
                );

                return [
                    'data'  => $prefix . $scrambledPcm . ($suffix !== false ? $suffix : ''),
                    'nonce' => $nonce,
                    'mode'  => self::MODE_V2,
                ];
            }

            // WAV format lain (mis. 8-bit/24-bit/float): pertahankan sampai header 'data' jika ketemu.
            $offset = $wavInfo !== null ? $wavInfo['dataOffset'] : self::getOffset($mimeType);
        } else {
            $offset = self::getSafeNonWavOffset($audioBytes, $mimeType);
        }

        $header  = substr($audioBytes, 0, $offset);
        $payload = (string) substr($audioBytes, $offset);

        $obfuscated = $header . self::xorCtr($payload, $masterKey, $nonce);

        return [
            'data'  => $obfuscated,
            'nonce' => $nonce,
            'mode'  => self::MODE_V2,
        ];
    }

    /**
     * Kembalikan audio ter-obfuscate ke bentuk plaintext asli secara lossless.
     *
     * @param  string $obfuscatedBytes  Bytes audio ter-obfuscate
     * @param  string $mimeType         MIME type audio
     * @param  string $nonce            32 hex chars nonce
     * @param  string $mode             MODE_V2 ('radio_v2') atau MODE_V1 ('v1' untuk file lama)
     * @return string Plaintext audio asli
     */
    public static function deobfuscate(
        string $obfuscatedBytes,
        string $mimeType,
        string $nonce,
        string $mode = self::MODE_V2
    ): string {
        $masterKey = self::getKey();

        // Kompatibilitas mundur untuk file lama yang memakai repeating XOR v1.
        if ($mode === self::MODE_V1) {
            $offset  = self::getOffset($mimeType);
            $key     = hash_hmac('sha256', $nonce, $masterKey, true);
            $header  = substr($obfuscatedBytes, 0, $offset);
            $payload = (string) substr($obfuscatedBytes, $offset);

            return $header . self::xorRepeating($payload, $key);
        }

        if ($mimeType === 'audio/wav' || $mimeType === 'audio/x-wav') {
            $wavInfo = self::parseWavPcm($obfuscatedBytes);

            if ($wavInfo !== null && $wavInfo['audioFormat'] === 1 && $wavInfo['bitsPerSample'] === 16 && $wavInfo['dataSize'] >= 4) {
                $dataOffset = $wavInfo['dataOffset'];
                $pcmLen     = $wavInfo['dataSize'] - ($wavInfo['dataSize'] % 2);

                $prefix  = substr($obfuscatedBytes, 0, $dataOffset);
                $pcmData = substr($obfuscatedBytes, $dataOffset, $pcmLen);
                $suffix  = substr($obfuscatedBytes, $dataOffset + $pcmLen);

                $restoredPcm = self::transformWavPcm16(
                    $pcmData,
                    $masterKey,
                    $nonce,
                    $wavInfo['sampleRate'],
                    $wavInfo['channels'],
                    false
                );

                return $prefix . $restoredPcm . ($suffix !== false ? $suffix : '');
            }

            $offset = $wavInfo !== null ? $wavInfo['dataOffset'] : self::getOffset($mimeType);
        } else {
            $offset = self::getSafeNonWavOffset($obfuscatedBytes, $mimeType);
        }

        $header  = substr($obfuscatedBytes, 0, $offset);
        $payload = (string) substr($obfuscatedBytes, $offset);

        return $header . self::xorCtr($payload, $masterKey, $nonce);
    }

    /**
     * Apakah MIME type ini didukung obfuscation?
     */
    public static function supports(string $mimeType): bool
    {
        return isset(self::HEADER_OFFSETS[$mimeType]);
    }

    // ------------------------------------------------------------------ //
    //  WAV Parsing & Broken-Radio PCM Cipher (v2)                          //
    // ------------------------------------------------------------------ //

    /**
     * Parse struktur chunk RIFF/WAVE secara aman.
     * Menemukan subchunk 'fmt ' dan 'data' meski ada chunk tambahan (LIST/JUNK/fact).
     *
     * @return array{audioFormat: int, channels: int, sampleRate: int, bitsPerSample: int, dataOffset: int, dataSize: int}|null
     */
    private static function parseWavPcm(string $bytes): ?array
    {
        $totalLen = strlen($bytes);

        if ($totalLen < 44) {
            return null;
        }

        if (substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WAVE') {
            return null;
        }

        $fmt        = null;
        $dataOffset = null;
        $dataSize   = 0;
        $pos        = 12;

        while ($pos + 8 <= $totalLen) {
            $chunkId   = substr($bytes, $pos, 4);
            $sizeData  = unpack('Vsize', substr($bytes, $pos + 4, 4));
            $chunkSize = (int) ($sizeData['size'] ?? 0);
            $payload   = $pos + 8;

            if ($chunkId === 'fmt ' && $chunkSize >= 16 && $payload + 16 <= $totalLen) {
                $parsed = unpack(
                    'vaudioFormat/vchannels/VsampleRate/VbyteRate/vblockAlign/vbitsPerSample',
                    substr($bytes, $payload, 16)
                );
                if (is_array($parsed)) {
                    $fmt = $parsed;
                }
            } elseif ($chunkId === 'data') {
                $dataOffset = $payload;
                $available  = $totalLen - $dataOffset;
                $dataSize   = max(0, min($chunkSize, $available));
                break;
            }

            // RIFF chunk padding: ukuran ganjil ditambah 1 pad byte.
            $step = 8 + $chunkSize + ($chunkSize & 1);
            if ($step <= 8 || $chunkSize > $totalLen) {
                break;
            }

            $pos += $step;
        }

        if ($fmt === null || $dataOffset === null) {
            return null;
        }

        return [
            'audioFormat'   => (int) $fmt['audioFormat'],
            'channels'      => max(1, (int) $fmt['channels']),
            'sampleRate'    => max(8000, min(192000, (int) $fmt['sampleRate'])),
            'bitsPerSample' => (int) $fmt['bitsPerSample'],
            'dataOffset'    => $dataOffset,
            'dataSize'      => $dataSize,
        ];
    }

    /**
     * Transformasi bijective 3-tahap pada sample 16-bit signed PCM little-endian.
     *
     * Saat encrypt ($encrypt = true):
     *   Stage 1 -> Stage 2 -> Stage 3 (suara menjadi static/crackle radio rusak)
     * Saat decrypt ($encrypt = false):
     *   Inv Stage 3 -> Inv Stage 2 -> Inv Stage 1 (kembali bit-for-bit ke PCM asli)
     */
    private static function transformWavPcm16(
        string $pcmBytes,
        string $masterKey,
        string $nonce,
        int $sampleRate,
        int $channels,
        bool $encrypt
    ): string {
        $totalBytes   = strlen($pcmBytes);
        $totalSamples = intdiv($totalBytes, 2);

        if ($totalSamples === 0) {
            return $pcmBytes;
        }

        // Frame ~45 ms agar formant & suku kata hancur total saat diacak.
        $frameSamples = (int) round($sampleRate * $channels * 0.045);
        $frameSamples = max(128, min(1024, $frameSamples));
        if ($channels > 1) {
            $frameSamples = max($channels, $frameSamples - ($frameSamples % $channels));
        }

        $chunkSamples = $frameSamples * self::CHUNK_FRAMES;

        // Turunkan 3 subkey independen dari masterKey + nonce.
        $permKey  = hash_hmac('sha256', 'truecount:radio-v2:perm:' . $nonce, $masterKey, true);
        $maskKey  = hash_hmac('sha256', 'truecount:radio-v2:mask:' . $nonce, $masterKey, true);
        $radioKey = hash_hmac('sha256', 'truecount:radio-v2:radio:' . $nonce, $masterKey, true);

        $sineLut = self::getSineLut();

        // State generator interferensi radio rusak (hanya bergantung pada key + nonce).
        $envHoldSamples = max(256, intdiv($sampleRate * $channels, 22)); // ~45 ms per perubahan sinyal
        $envCounter     = 0;
        $env            = 0.65;
        $envTarget      = 0.65;
        $lpStatic       = 0.0;
        $crackle        = 0.0;
        $carrierPhase   = 0;
        $carrierStep    = (int) round((920.0 / max(8000, $sampleRate)) * 65536.0);

        $outputChunks = [];
        $chunkIndex   = 0;

        for ($sampleOffset = 0; $sampleOffset < $totalSamples; $sampleOffset += $chunkSamples) {
            $n = min($chunkSamples, $totalSamples - $sampleOffset);

            $rawSlice = substr($pcmBytes, $sampleOffset * 2, $n * 2);
            $u        = array_values(unpack('v*', $rawSlice));

            $permIv  = substr(hash_hmac('sha256', 'iv:perm:' . $nonce . ':' . $chunkIndex, $masterKey, true), 0, 16);
            $maskIv  = substr(hash_hmac('sha256', 'iv:mask:' . $nonce . ':' . $chunkIndex, $masterKey, true), 0, 16);
            $radioIv = substr(hash_hmac('sha256', 'iv:radio:' . $nonce . ':' . $chunkIndex, $masterKey, true), 0, 16);

            $permStream  = self::ctrBytes($permKey, $permIv, $n * 3);
            $maskStream  = self::ctrBytes($maskKey, $maskIv, $n * 2);
            $radioStream = self::ctrBytes($radioKey, $radioIv, $n * 4);

            // Bangkitkan sinyal interferensi radio rusak R[0..n-1] secara deterministik.
            $radioOffsets = [];
            for ($i = 0; $i < $n; $i++) {
                $rPos = $i * 4;
                $b0   = ord($radioStream[$rPos]);
                $b1   = ord($radioStream[$rPos + 1]);
                $b2   = ord($radioStream[$rPos + 2]);
                $b3   = ord($radioStream[$rPos + 3]);

                if ($envCounter <= 0) {
                    $envCounter = $envHoldSamples;
                    // Dropout sesekali (sinyal putus-putus) atau static naik turun.
                    if ($b2 < 34) {
                        $envTarget = 0.14;
                    } else {
                        $envTarget = 0.35 + ($b2 / 255.0) * 0.80;
                    }
                    // Geser frekuensi heterodyne tuner radio (380 Hz .. 1750 Hz).
                    $freqHz       = 380.0 + ($b3 / 255.0) * 1370.0;
                    $carrierStep  = (int) round(($freqHz / max(8000, $sampleRate)) * 65536.0);
                }
                $envCounter--;
                $env += ($envTarget - $env) * 0.018;

                // Signed 16-bit white noise -> low-pass agar terdengar seperti static analog.
                $w16 = ($b0 | ($b1 << 8));
                if ($w16 >= 32768) {
                    $w16 -= 65536;
                }
                $white    = $w16 * 0.15; // maks +-4915
                $lpStatic = $lpStatic * 0.58 + $white * 0.42;

                // Crackle / letupan radio rusak (~0.4% per sample).
                if ($b2 === 0) {
                    $sign    = ($b3 & 1) ? 1.0 : -1.0;
                    $crackle = $sign * (10500.0 + $b3 * 45.0);
                } else {
                    $crackle *= 0.72;
                }

                // Carrier whine tipis seperti radio salah gelombang.
                $carrierPhase = ($carrierPhase + $carrierStep) & 0xFFFF;
                $tone         = $sineLut[$carrierPhase >> 8] * 820.0 * $env;

                $rVal = (int) round($lpStatic * $env + $crackle + $tone);
                if ($rVal > 28000) {
                    $rVal = 28000;
                } elseif ($rVal < -28000) {
                    $rVal = -28000;
                }

                $radioOffsets[$i] = $rVal & 0xFFFF;
            }

            if ($encrypt) {
                // Stage 1: Intra-frame Fisher-Yates permutation.
                $pPos = 0;
                for ($fStart = 0; $fStart < $n; $fStart += $frameSamples) {
                    $fLen = min($frameSamples, $n - $fStart);
                    for ($j = $fLen - 1; $j >= 1; $j--) {
                        $rnd = ord($permStream[$pPos])
                            | (ord($permStream[$pPos + 1]) << 8)
                            | (ord($permStream[$pPos + 2]) << 16);
                        $pPos += 3;
                        $k = $rnd % ($j + 1);

                        $tmp              = $u[$fStart + $j];
                        $u[$fStart + $j]  = $u[$fStart + $k];
                        $u[$fStart + $k]  = $tmp;
                    }
                }

                // Stage 2 + Stage 3: Polarity flip + 11-bit mask + radio static mod 2^16.
                for ($i = 0; $i < $n; $i++) {
                    $mPos    = $i * 2;
                    $m0      = ord($maskStream[$mPos]);
                    $m1      = ord($maskStream[$mPos + 1]);
                    $flip    = ($m0 & 1) === 1;
                    $bitMask = (($m1 << 7) | ($m0 >> 1)) & 0x07FF;

                    $val = $u[$i];
                    if ($flip) {
                        $val = (~$val + 1) & 0xFFFF;
                    }
                    $val   = $val ^ $bitMask;
                    $u[$i] = ($val + $radioOffsets[$i]) & 0xFFFF;
                }
            } else {
                // Inverse Stage 3 + Inverse Stage 2.
                for ($i = 0; $i < $n; $i++) {
                    $mPos    = $i * 2;
                    $m0      = ord($maskStream[$mPos]);
                    $m1      = ord($maskStream[$mPos + 1]);
                    $flip    = ($m0 & 1) === 1;
                    $bitMask = (($m1 << 7) | ($m0 >> 1)) & 0x07FF;

                    $val = ($u[$i] - $radioOffsets[$i]) & 0xFFFF;
                    $val = $val ^ $bitMask;
                    if ($flip) {
                        $val = (~$val + 1) & 0xFFFF;
                    }
                    $u[$i] = $val;
                }

                // Inverse Stage 1: Undo Fisher-Yates swaps dalam urutan terbalik.
                $pPos = 0;
                for ($fStart = 0; $fStart < $n; $fStart += $frameSamples) {
                    $fLen  = min($frameSamples, $n - $fStart);
                    $swaps = [];
                    for ($j = $fLen - 1; $j >= 1; $j--) {
                        $rnd = ord($permStream[$pPos])
                            | (ord($permStream[$pPos + 1]) << 8)
                            | (ord($permStream[$pPos + 2]) << 16);
                        $pPos += 3;
                        $swaps[$j] = $rnd % ($j + 1);
                    }

                    for ($j = 1; $j < $fLen; $j++) {
                        $k                = $swaps[$j];
                        $tmp              = $u[$fStart + $j];
                        $u[$fStart + $j]  = $u[$fStart + $k];
                        $u[$fStart + $k]  = $tmp;
                    }
                }
            }

            $outputChunks[] = pack('v*', ...$u);
            $chunkIndex++;
        }

        return implode('', $outputChunks);
    }

    /**
     * @return float[]
     */
    private static function getSineLut(): array
    {
        if (self::$sineLut === null) {
            $lut = [];
            for ($i = 0; $i < 256; $i++) {
                $lut[$i] = sin(($i / 256.0) * 2.0 * M_PI);
            }
            self::$sineLut = $lut;
        }

        return self::$sineLut;
    }

    // ------------------------------------------------------------------ //
    //  Non-WAV & Legacy Helpers                                            //
    // ------------------------------------------------------------------ //

    /**
     * Untuk MP3 yang punya ID3v2 tag, lewati ID3v2 header agar metadata
     * tetap terbaca oleh player; format lain pakai HEADER_OFFSETS.
     */
    private static function getSafeNonWavOffset(string $bytes, string $mimeType): int
    {
        if ($mimeType === 'audio/mpeg' && strlen($bytes) >= 10 && substr($bytes, 0, 3) === 'ID3') {
            $tagSize = ((ord($bytes[6]) & 0x7F) << 21)
                | ((ord($bytes[7]) & 0x7F) << 14)
                | ((ord($bytes[8]) & 0x7F) << 7)
                | (ord($bytes[9]) & 0x7F);
            $offset = 10 + $tagSize;
            if ($offset < strlen($bytes)) {
                return $offset;
            }
        }

        return self::getOffset($mimeType);
    }

    private static function ctrBytes(string $key, string $iv, int $length): string
    {
        if ($length <= 0) {
            return '';
        }

        $stream = openssl_encrypt(
            str_repeat("\x00", $length),
            'aes-256-ctr',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($stream === false) {
            throw new RuntimeException('Gagal membangkitkan keystream audio.');
        }

        return $stream;
    }

    private static function xorCtr(string $data, string $masterKey, string $nonce): string
    {
        $len = strlen($data);
        if ($len === 0) {
            return '';
        }

        $key    = hash_hmac('sha256', 'truecount:audio-ctr:v2:' . $nonce, $masterKey, true);
        $iv     = substr(hash_hmac('sha256', 'truecount:audio-ctr-iv:v2:' . $nonce, $masterKey, true), 0, 16);
        $result = openssl_encrypt($data, 'aes-256-ctr', $key, OPENSSL_RAW_DATA, $iv);

        if ($result === false) {
            throw new RuntimeException('Gagal memproses enkripsi stream audio.');
        }

        return $result;
    }

    private static function getKey(): string
    {
        $encoded = getenv('CHACHA20_KEY_B64');

        if ($encoded === false || $encoded === '') {
            throw new RuntimeException('ChaCha20 encryption key tidak ditemukan.');
        }

        $key = base64_decode($encoded, true);

        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('ChaCha20 key harus berukuran 32 byte.');
        }

        return $key;
    }

    private static function getOffset(string $mimeType): int
    {
        return self::HEADER_OFFSETS[$mimeType] ?? self::DEFAULT_OFFSET;
    }

    /**
     * Legacy v1 repeating XOR (dipertahankan hanya untuk dekripsi file lama).
     */
    private static function xorRepeating(string $data, string $key): string
    {
        $dataLen = strlen($data);
        $keyLen  = strlen($key);

        if ($dataLen === 0 || $keyLen === 0) {
            return $data;
        }

        $result = '';
        for ($i = 0; $i < $dataLen; $i++) {
            $result .= $data[$i] ^ $key[$i % $keyLen];
        }

        return $result;
    }
}
