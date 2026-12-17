<?php
/**
 * HashVote - backend/security/password.php
 *
 * Password hashing memakai Argon2id (fungsi bawaan PHP).
 * Password asli tidak pernah disimpan; yang disimpan di kolom
 * users.password_hash hanya hasil hash-nya.
 *
 * Aturan (README): jangan pakai MD5/SHA-1 untuk password dan jangan
 * membuat algoritma hashing sendiri. Garam (salt) dibuat otomatis oleh
 * password_hash() dan sudah tersimpan di dalam string hash.
 *
 * Pemakaian:
 *   $hash = hashPassword($password);               // saat registrasi
 *   if (verifyPassword($password, $user['password_hash'])) { ... } // login
 */

declare(strict_types=1);

// Parameter Argon2id (sama dengan hash di database/seed.sql)
const PASSWORD_MEMORY_COST = 65536; // 64 MB
const PASSWORD_TIME_COST   = 4;     // jumlah iterasi
const PASSWORD_THREADS     = 1;

/**
 * Parameter yang dipakai saat membuat hash.
 */
function getPasswordOptions(): array
{
    return [
        'memory_cost' => PASSWORD_MEMORY_COST,
        'time_cost'   => PASSWORD_TIME_COST,
        'threads'     => PASSWORD_THREADS,
    ];
}

/**
 * Membuat hash Argon2id dari password.
 *
 * @throws RuntimeException jika PHP tidak mendukung Argon2id.
 */
function hashPassword(string $password): string
{
    if (!defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException('PHP ini tidak mendukung Argon2id');
    }

    $hash = password_hash($password, PASSWORD_ARGON2ID, getPasswordOptions());

    if ($hash === false) {
        throw new RuntimeException('Gagal membuat hash password');
    }

    return $hash;
}

/**
 * Memeriksa password terhadap hash yang tersimpan.
 */
function verifyPassword(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/**
 * True jika hash lama perlu dibuat ulang (misal parameter dinaikkan).
 * Pakai setelah login berhasil: jika true, simpan hashPassword($password)
 * yang baru ke database.
 */
function passwordNeedsRehash(string $hash): bool
{
    return password_needs_rehash($hash, PASSWORD_ARGON2ID, getPasswordOptions());
}

/**
 * Menjalankan verifikasi palsu agar waktu respons login tetap sama
 * ketika username tidak ditemukan. Tanpa ini, penyerang dapat menebak
 * username yang terdaftar dari respons yang lebih cepat.
 *
 * Pakai di login.php saat pengguna tidak ada:
 *   dummyPasswordVerify($password);
 *   // lalu balas "Username atau password salah" (pesan yang sama)
 */
function dummyPasswordVerify(string $password): void
{
    static $dummyHash = null;

    if ($dummyHash === null) {
        $dummyHash = hashPassword('dummy-password-hashvote');
    }

    password_verify($password, $dummyHash);
}
