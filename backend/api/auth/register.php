<?php
/**
 * HashVote - backend/api/auth/register.php
 *
 * GET  -> token CSRF dan status pendaftaran mandiri.
 * POST -> registrasi pemilih baru. Header X-CSRF-Token wajib.
 *         Body JSON: full_name, username, email, password, password_confirm
 *
 * Aturan keamanan:
 *  - Role SELALU 'pemilih'. Kolom "role" dari frontend diabaikan, jadi
 *    tidak ada cara mendaftar sebagai admin lewat endpoint ini.
 *  - Akun baru TIDAK otomatis berhak memilih. Hak suara hanya diberikan
 *    admin lewat admin/pemilih/assign.php (issue #1).
 *  - Password disimpan sebagai hash Argon2id.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/validation.php';
require_once __DIR__ . '/../../security/password.php';

const REGISTER_MAX_PER_HOUR = 10; // per alamat IP

requireMethod(['GET', 'POST']);

// ---- GET: token CSRF + status pendaftaran ---------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonSuccess('OK', [
        'csrf_token'           => getCsrfToken(),
        'registration_enabled' => SELF_REGISTRATION_ENABLED,
    ]);
}

// ---- POST: registrasi -----------------------------------------------
if (!SELF_REGISTRATION_ENABLED) {
    jsonError('Pendaftaran mandiri dinonaktifkan. Hubungi admin.', 403);
}

requireCsrf();

$input = getJsonInput();

$fullName        = inputString($input, 'full_name');
$username        = strtolower(inputString($input, 'username'));
$email           = strtolower(inputString($input, 'email'));
$password        = is_string($input['password'] ?? null) ? $input['password'] : '';
$passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';

// Validasi semua kolom, kumpulkan semua kesalahan sekaligus
$errors = array_filter([
    'full_name' => validateFullName($fullName),
    'username'  => validateUsername($username),
    'email'     => validateEmail($email),
    'password'  => validatePassword($password),
]);
if (!isset($errors['password']) && !hash_equals($password, $passwordConfirm)) {
    $errors['password_confirm'] = 'Konfirmasi password tidak sama';
}
if ($errors !== []) {
    jsonError('Data registrasi tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();

// Batasi jumlah pendaftaran per IP agar tidak dipakai membanjiri tabel users
$count = $pdo->prepare(
    "SELECT COUNT(*) FROM audit_logs
      WHERE action = 'register' AND ip_address = ?
        AND created_at >= (NOW() - INTERVAL 60 MINUTE)"
);
$count->execute([clientIp()]);
if ((int) $count->fetchColumn() >= REGISTER_MAX_PER_HOUR) {
    jsonError('Terlalu banyak pendaftaran dari alamat ini. Coba lagi nanti.', 429);
}

// Cek username/email sudah dipakai
$exists = $pdo->prepare('SELECT username, email FROM users WHERE username = ? OR email = ?');
$exists->execute([$username, $email]);
foreach ($exists->fetchAll() as $row) {
    if ($row['username'] === $username) {
        $errors['username'] = 'Username sudah dipakai';
    }
    if ($row['email'] === $email) {
        $errors['email'] = 'Email sudah terdaftar';
    }
}
if ($errors !== []) {
    jsonError('Data registrasi tidak valid', 422, $errors);
}

try {
    $insert = $pdo->prepare(
        "INSERT INTO users (full_name, username, email, password_hash, role)
         VALUES (?, ?, ?, ?, 'pemilih')"
    );
    $insert->execute([$fullName, $username, $email, hashPassword($password)]);
} catch (PDOException $e) {
    // Dua pendaftaran bersamaan dengan username/email sama: UNIQUE di database menolak yang kedua
    if ($e->getCode() === '23000') {
        jsonError('Username atau email sudah dipakai', 422);
    }
    throw $e;
}

$newId = (int) $pdo->lastInsertId();
writeAuditLog($pdo, $newId, 'register', 'user', $newId, 'Registrasi pemilih baru');

jsonSuccess(
    'Registrasi berhasil. Silakan login. Hak memilih akan diberikan oleh admin.',
    ['id' => $newId, 'username' => $username],
    201
);
