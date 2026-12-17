<?php
/**
 * HashVote - backend/security/hash.php
 *
 * SHA-256 untuk pemeriksaan integritas catatan suara.
 * File ini hanya berisi fungsi dasar; rantai hash ada di hash_chain.php.
 *
 * Catatan: SHA-256 TIDAK dipakai untuk password (lihat password.php).
 */

declare(strict_types=1);

/**
 * Nilai awal rantai hash: SHA-256 dari teks "GENESIS".
 * Harus sama dengan last_hash awal di database/seed.sql.
 * = 901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a
 */
const GENESIS_HASH = '901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a';

/**
 * SHA-256 dari teks, hasilnya 64 karakter heksadesimal huruf kecil.
 */
function sha256(string $data): string
{
    return hash('sha256', $data);
}

/**
 * Mengubah data menjadi JSON dengan format yang SELALU sama
 * (kunci diurut, tanpa spasi). Format yang konsisten wajib ada agar
 * hash yang dihitung ulang saat verifikasi sama dengan saat penyimpanan.
 */
function canonicalJson(array $data): string
{
    $data = sortKeysRecursive($data);

    return json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
}

/**
 * Mengurutkan kunci array secara rekursif (untuk canonicalJson).
 */
function sortKeysRecursive(array $data): array
{
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $data[$key] = sortKeysRecursive($value);
        }
    }

    // Hanya array asosiatif yang diurut; daftar biasa dibiarkan.
    if (array_keys($data) !== range(0, count($data) - 1)) {
        ksort($data);
    }

    return $data;
}

/**
 * Membandingkan dua hash dengan aman (tahan serangan timing).
 */
function hashEquals(string $knownHash, string $userHash): bool
{
    return hash_equals($knownHash, $userHash);
}
