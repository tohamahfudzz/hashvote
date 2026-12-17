<?php
/**
 * HashVote - backend/config/database.php
 *
 * Koneksi database memakai PDO (MySQL/MariaDB).
 *
 * Pengaturan bawaan cocok dengan XAMPP: user root, password kosong.
 * Untuk mengganti tanpa mengubah file ini (dan tanpa mengunggah
 * password ke GitHub), pilih salah satu:
 *   1. Variabel lingkungan: HASHVOTE_DB_HOST, HASHVOTE_DB_PORT,
 *      HASHVOTE_DB_NAME, HASHVOTE_DB_USER, HASHVOTE_DB_PASS
 *   2. File backend/config/database.local.php yang me-return array
 *      ['host' => ..., 'port' => ..., 'name' => ..., 'user' => ..., 'pass' => ...]
 *      (file ini harus masuk .gitignore)
 *
 * Pemakaian:
 *   require_once __DIR__ . '/../config/database.php';
 *   $pdo = getDatabaseConnection();
 */

declare(strict_types=1);

const DB_DEFAULT_HOST = '127.0.0.1';
const DB_DEFAULT_PORT = '3306';
const DB_DEFAULT_NAME = 'hashvote_db';
const DB_DEFAULT_USER = 'root';
const DB_DEFAULT_PASS = '';
const DB_CHARSET      = 'utf8mb4';

/**
 * Membaca pengaturan database: default -> database.local.php -> env.
 */
function getDatabaseConfig(): array
{
    $config = [
        'host' => DB_DEFAULT_HOST,
        'port' => DB_DEFAULT_PORT,
        'name' => DB_DEFAULT_NAME,
        'user' => DB_DEFAULT_USER,
        'pass' => DB_DEFAULT_PASS,
    ];

    $localFile = __DIR__ . '/database.local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            $config = array_merge($config, array_intersect_key($local, $config));
        }
    }

    $env = [
        'host' => 'HASHVOTE_DB_HOST',
        'port' => 'HASHVOTE_DB_PORT',
        'name' => 'HASHVOTE_DB_NAME',
        'user' => 'HASHVOTE_DB_USER',
        'pass' => 'HASHVOTE_DB_PASS',
    ];
    foreach ($env as $key => $envName) {
        $value = getenv($envName);
        if ($value !== false) {
            $config[$key] = $value;
        }
    }

    return $config;
}

/**
 * Mengembalikan koneksi PDO (satu koneksi dipakai ulang selama request).
 *
 * @throws RuntimeException jika koneksi gagal. Pesan aslinya hanya
 *         ditulis ke error log server, tidak dikirim ke pengguna.
 */
function getDatabaseConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = getDatabaseConfig();

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['name'],
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, $config['user'], $config['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // error jadi exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,                   // prepared statement asli (anti SQL injection)
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        error_log('[HashVote] Koneksi database gagal: ' . $e->getMessage());
        throw new RuntimeException('Koneksi database gagal');
    }

    return $pdo;
}
