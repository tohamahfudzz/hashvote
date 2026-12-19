<?php
/**
 * HashVote - backend/api/auth/register.php
 *
 * GET  -> token CSRF dan status pendaftaran mandiri.
 * POST -> registrasi akun baru. Header X-CSRF-Token wajib.
 *         Body JSON: full_name, username_unik, email, password,
 *                    password_confirm, role ("pemilih" atau "admin")
 *
 * Aturan:
 *  - Role dipilih saat mendaftar dan tidak bisa diubah setelahnya. Admin hanya
 *    mengelola pemilihan miliknya sendiri (lihat created_by di elections).
 *  - username_unik: ID publik (5-30 karakter a-z, 0-9, _) untuk undangan
 *    pemilih. Nilainya juga dipakai sebagai username login.
 *  - Akun pemilih TIDAK otomatis berhak memilih. Hak suara hanya diberikan
 *    admin pemilik pemilihan lewat admin/pemilih/invite.php.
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
$usernameUnik    = strtolower(inputString($input, 'username_unik'));
$email           = strtolower(inputString($input, 'email'));
$role            = inputString($input, 'role');
$password        = is_string($input['password'] ?? null) ? $input['password'] : '';
$passwordConfirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : '';

// Validasi semua kolom, kumpulkan semua kesalahan sekaligus
$errors = array_filter([
    'full_name'     => validateFullName($fullName),
    'username_unik' => validateUsernameUnik($usernameUnik),
    'email'         => validateEmail($email),
    'password'      => validatePassword($password),
    'role'          => in_array($role, ['pemilih', 'admin'], true) ? null : 'Pilih daftar sebagai pemilih atau admin',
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

// Cek username/email sudah dipakai (username login lama ikut diperiksa)
$exists = $pdo->prepare(
    'SELECT username, username_unik, email FROM users
      WHERE username = ? OR username_unik = ? OR email = ?'
);
$exists->execute([$usernameUnik, $usernameUnik, $email]);
foreach ($exists->fetchAll() as $row) {
    if ($row['username'] === $usernameUnik || $row['username_unik'] === $usernameUnik) {
        $errors['username_unik'] = 'Username unik sudah dipakai';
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
        'INSERT INTO users (full_name, username, username_unik, email, password_hash, role)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([$fullName, $usernameUnik, $usernameUnik, $email, hashPassword($password), $role]);
} catch (PDOException $e) {
    // Dua pendaftaran bersamaan dengan data sama: UNIQUE di database menolak yang kedua
    if ($e->getCode() === '23000') {
        jsonError('Username unik atau email sudah dipakai', 422);
    }
    throw $e;
}

$newId = (int) $pdo->lastInsertId();
writeAuditLog($pdo, $newId, 'register', 'user', $newId, 'Registrasi ' . $role . ' baru');

jsonSuccess(
    $role === 'admin'
        ? 'Registrasi berhasil. Silakan login untuk membuat dan mengelola pemilihan.'
        : 'Registrasi berhasil. Silakan login. Hak memilih akan diberikan oleh admin pemilihan.',
    ['id' => $newId, 'username_unik' => $usernameUnik, 'role' => $role],
    201
);