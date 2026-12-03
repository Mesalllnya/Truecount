<?php

/**
 * Test: Audio Obfuscation Service (Broken-Radio Cipher v2)
 *
 * Memverifikasi bahwa:
 *   1. Header RIFF/WAVE ('fmt ', 'data', dan chunk tambahan) tetap valid untuk player eksternal.
 *   2. Payload audio terenkripsi memiliki karakteristik radio rusak (korelasi ~0, static di jeda hening).
 *   3. Dekripsi (deobfuscate) mengembalikan audio asli secara lossless (bit-for-bit identik).
 *   4. Setiap enkripsi memakai nonce unik dan menghasilkan ciphertext berbeda.
 *   5. Nonce salah tidak dapat mengembalikan audio asli.
 *   6. Mode legacy v1 tetap dapat didekripsi.
 *   7. Format non-WAV (MP3 ID3v2) mempertahankan tag dan round-trip lossless.
 *
 * Jalankan: php tests/crypto/test-audio-radio-obfuscation.php
 */

require_once __DIR__ . '/../../backend/services/crypto/AudioObfuscationService.php';
require_once __DIR__ . '/../../backend/services/crypto/FileEncryptionService.php';

$pass = 0;
$fail = 0;

function ok(string $label): void
{
    global $pass;
    $pass++;
    echo "[PASS] {$label}\n";
}

function fail(string $label, string $reason = ''): void
{
    global $fail;
    $fail++;
    echo "[FAIL] {$label}" . ($reason !== '' ? " — {$reason}" : '') . "\n";
}

function buildWav(string $pcmBytes, int $sampleRate = 16000, int $channels = 1, string $extraChunk = ''): string
{
    $blockAlign = $channels * 2;
    $byteRate   = $sampleRate * $blockAlign;
    $fmtChunk   = 'fmt ' . pack('VvvVVvv', 16, 1, $channels, $sampleRate, $byteRate, $blockAlign, 16);
    $dataChunk  = 'data' . pack('V', strlen($pcmBytes)) . $pcmBytes;
    $riffSize   = 4 + strlen($extraChunk) + strlen($fmtChunk) + strlen($dataChunk);

    return 'RIFF' . pack('V', $riffSize) . 'WAVE' . $extraChunk . $fmtChunk . $dataChunk;
}

// 1. WAV mono dengan jeda hening + nada bicara simulasi + chunk JUNK ekstra
$sampleRate = 16000;
$pcm        = '';
for ($i = 0; $i < 32000; $i++) {
    $amp = ($i % 16000 < 8000) ? 14000 : 0;
    $val = (int) round($amp * sin(2 * M_PI * 440 * $i / $sampleRate));
    $pcm .= pack('v', $val & 0xFFFF);
}
$junkChunk  = 'JUNK' . pack('V', 6) . 'TRUECT';
$wav        = buildWav($pcm, $sampleRate, 1, $junkChunk);
$dataOffset = 12 + strlen($junkChunk) + 24 + 8;

$obf1 = AudioObfuscationService::obfuscate($wav, 'audio/x-wav');
$obf2 = AudioObfuscationService::obfuscate($wav, 'audio/x-wav');

if (substr($obf1['data'], 0, $dataOffset) === substr($wav, 0, $dataOffset)) {
    ok('Header RIFF/WAVE + extra chunk + data header dipertahankan utuh');
} else {
    fail('Header WAV tidak dipertahankan utuh');
}

if (strlen($obf1['data']) === strlen($wav)) {
    ok('Ukuran file WAV terenkripsi sama persis dengan plaintext');
} else {
    fail('Ukuran file WAV berubah');
}

if ($obf1['nonce'] !== $obf2['nonce'] && $obf1['data'] !== $obf2['data']) {
    ok('Setiap enkripsi menghasilkan nonce dan audio radio-rusak yang unik');
} else {
    fail('Nonce atau ciphertext identik antar enkripsi');
}

$obfSamples  = array_values(unpack('s*', substr($obf1['data'], $dataOffset)));
$origSamples = array_values(unpack('s*', $pcm));
$n           = count($obfSamples);
$sumSq       = 0.0;
$origSq      = 0.0;
$cross       = 0.0;
$quietSq     = 0.0;
$quietCount  = 0;

for ($i = 0; $i < $n; $i++) {
    $sumSq  += $obfSamples[$i] * $obfSamples[$i];
    $origSq += $origSamples[$i] * $origSamples[$i];
    $cross  += $obfSamples[$i] * $origSamples[$i];
    if (($i % 16000) >= 8000) {
        $quietSq += $obfSamples[$i] * $obfSamples[$i];
        $quietCount++;
    }
}

$corr     = abs($cross / sqrt($sumSq * $origSq));
$quietRms = sqrt($quietSq / $quietCount) / 32768.0;

if ($corr < 0.05) {
    ok(sprintf('Korelasi gelombang dengan suara asli sangat rendah (r=%.5f)', $corr));
} else {
    fail('Korelasi dengan plaintext terlalu tinggi', sprintf('r=%.5f', $corr));
}

if ($quietRms > 0.02 && $quietRms < 0.45) {
    ok(sprintf('Jeda hening berisi static radio rusak yang wajar (RMS=%.4f)', $quietRms));
} else {
    fail('Level static di jeda hening di luar rentang wajar', sprintf('RMS=%.4f', $quietRms));
}

$restored = AudioObfuscationService::deobfuscate($obf1['data'], 'audio/x-wav', $obf1['nonce']);
if ($restored === $wav) {
    ok('De-obfuscation mengembalikan WAV asli secara lossless (bit-for-bit)');
} else {
    fail('Hasil de-obfuscation tidak identik dengan WAV asli');
}

$wrongRestore = AudioObfuscationService::deobfuscate($obf1['data'], 'audio/x-wav', $obf2['nonce']);
if ($wrongRestore !== $wav) {
    ok('De-obfuscation dengan nonce salah tidak mengembalikan audio asli');
} else {
    fail('De-obfuscation dengan nonce salah justru cocok');
}

// 2. WAV Stereo 44.1kHz
$stereoPcm = '';
for ($i = 0; $i < 4410; $i++) {
    $l = (int) round(9000 * sin(2 * M_PI * 330 * $i / 44100));
    $r = (int) round(9000 * cos(2 * M_PI * 550 * $i / 44100));
    $stereoPcm .= pack('vv', $l & 0xFFFF, $r & 0xFFFF);
}
$stereoWav = buildWav($stereoPcm, 44100, 2);
$obfStereo = AudioObfuscationService::obfuscate($stereoWav, 'audio/wav');
$decStereo = AudioObfuscationService::deobfuscate($obfStereo['data'], 'audio/wav', $obfStereo['nonce']);
if ($decStereo === $stereoWav) {
    ok('WAV stereo 44.1kHz round-trip lossless');
} else {
    fail('WAV stereo 44.1kHz round-trip gagal');
}

// 3. Non-WAV MP3 dengan ID3v2
$mp3    = "ID3\x03\x00\x00\x00\x00\x00\x0a" . str_repeat("\x22", 10) . str_repeat("\xFF\xFB\x90\x00" . random_bytes(64), 8);
$obfMp3 = AudioObfuscationService::obfuscate($mp3, 'audio/mpeg');
$decMp3 = AudioObfuscationService::deobfuscate($obfMp3['data'], 'audio/mpeg', $obfMp3['nonce']);
if (substr($obfMp3['data'], 0, 20) === substr($mp3, 0, 20) && $decMp3 === $mp3) {
    ok('MP3 dengan ID3v2 mempertahankan tag dan round-trip lossless');
} else {
    fail('MP3 ID3v2 round-trip gagal');
}

// 4. Kompatibilitas legacy mode v1
$reflection = new ReflectionClass(AudioObfuscationService::class);
$getKey     = $reflection->getMethod('getKey');
$getKey->setAccessible(true);
$xorRep     = $reflection->getMethod('xorRepeating');
$xorRep->setAccessible(true);

$legacyNonce   = bin2hex(random_bytes(16));
$legacyKey     = hash_hmac('sha256', $legacyNonce, $getKey->invoke(null), true);
$legacyData    = substr($wav, 0, 44) . $xorRep->invoke(null, substr($wav, 44), $legacyKey);
$legacyRestored = AudioObfuscationService::deobfuscate($legacyData, 'audio/wav', $legacyNonce, AudioObfuscationService::MODE_V1);

if ($legacyRestored === $wav) {
    ok('Kompatibilitas mundur legacy MODE_V1 tetap bekerja');
} else {
    fail('Legacy MODE_V1 gagal didekripsi');
}

echo "\n================================\n";
echo "Hasil: {$pass} PASS, {$fail} FAIL\n";
echo "================================\n";
exit($fail > 0 ? 1 : 0);
