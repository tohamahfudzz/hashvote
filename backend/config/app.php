<?php
/**
 * HashVote - backend/config/app.php
 *
 * Pengaturan umum aplikasi. Tidak berisi password atau rahasia.
 */

declare(strict_types=1);

// Zona waktu aplikasi. Harus sama dengan zona waktu server MySQL
// (XAMPP di laptop sendiri otomatis sama dengan zona waktu Windows).
date_default_timezone_set('Asia/Jakarta');

// Mode debug: true menampilkan detail error di respons API.
// WAJIB false saat dikumpulkan/dipresentasikan sebagai versi final.
// Bisa diubah dari luar: set variabel lingkungan HASHVOTE_DEBUG=1
define('APP_DEBUG', getenv('HASHVOTE_DEBUG') === '1');

// Sesi
const SESSION_NAME     = 'HASHVOTE_SID';
const SESSION_LIFETIME = 3600; // detik; sesi berakhir jika tidak aktif 1 jam

// Pembatasan percobaan login (anti brute force)
const LOGIN_MAX_ATTEMPTS   = 5;   // gagal berturut-turut dari satu IP
const LOGIN_WINDOW_MINUTES = 15;  // dalam rentang menit ini

// Aturan password
const PASSWORD_MIN_LENGTH = 8;
const PASSWORD_MAX_LENGTH = 128;

// Ukuran maksimum body JSON yang diterima (byte)
const MAX_JSON_BODY_BYTES = 65536;

// Registrasi mandiri: true = pengguna boleh daftar sendiri sebagai pemilih.
// Akun baru TIDAK otomatis berhak memilih; hak diberikan admin (issue #1).
const SELF_REGISTRATION_ENABLED = true;
