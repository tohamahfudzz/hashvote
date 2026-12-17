<?php
/**
 * HashVote - backend/api/auth/login.php
 *
 * GET  -> mengembalikan token CSRF dan data pengguna jika sudah login.
 *         Frontend memanggil ini dulu saat halaman login dibuka.
 * POST -> login. Header X-CSRF-Token wajib.
 *         Body JSON: {"username": "...", "password": "..."}
 *         Kolom "username" boleh berisi username ATAU email.
 *
 * Respons berhasil: data.user (id, full_name, username, role) dan data.csrf_token.
 * Frontend mengarahkan ke dashboard sesuai data.user.role.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/validation.php';
require_once __DIR__ . '/../../security/password.php';

requireMethod(['GET', 'POST']);

// ---- GET: token CSRF + status login --------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = currentUser();

    jsonSuccess('OK', [
        'csrf_token' => getCsrfToken(),
        'user'       => $user,
    ]);
}

// ---- POST: login ----------------------------------------------------
requireCsrf();

$input      = getJsonInput();
$identifier = strtolower(inputString($input, 'username'));
$password   = is_string($input['password'] ?? null) ? $input['password'] : '';

$errors = [];
if ($identifier === '') {
    $errors['username'] = 'Wajib diisi';
}
if ($password === '') {
    $errors['password'] = 'Wajib diisi';
}
if ($errors !== []) {
    jsonError('Data login belum lengkap', 422, $errors);
}

$pdo = getDatabaseConnection();

// Pembatasan percobaan login (anti brute force)
if (isLoginThrottled($pdo, clientIp())) {
    jsonError('Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.', 429);
}

$stmt = $pdo->prepare(
    'SELECT id, full_name, username, email, password_hash, role, is_active
       FROM users
      WHERE username = ? OR email = ?
      LIMIT 1'
);
$stmt->execute([$identifier, $identifier]);
$user = $stmt->fetch();

// Pesan kegagalan selalu sama agar penyerang tidak bisa menebak
// username mana yang terdaftar.
$credentialsValid = false;

if ($user === false || strlen($password) > PASSWORD_MAX_LENGTH) {
    dummyPasswordVerify($password); // samakan waktu respons
} elseif (verifyPassword($password, $user['password_hash']) && (int) $user['is_active'] === 1) {
    $credentialsValid = true;
}

if (!$credentialsValid) {
    // Password tidak pernah ditulis ke log
    writeAuditLog($pdo, null, 'login_failed', 'user', null, 'Login gagal untuk: ' . substr($identifier, 0, 60));
    jsonError('Username atau password salah', 401);
}

// Hash lama dengan parameter usang diperbarui diam-diam setelah login berhasil
if (passwordNeedsRehash($user['password_hash'])) {
    $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $update->execute([hashPassword($password), $user['id']]);
}

loginUser($user);
writeAuditLog($pdo, (int) $user['id'], 'login_success', 'user', (int) $user['id'], 'Login berhasil');

jsonSuccess('Login berhasil', [
    'user' => [
        'id'        => (int) $user['id'],
        'full_name' => $user['full_name'],
        'username'  => $user['username'],
        'role'      => $user['role'],
    ],
    'csrf_token' => getCsrfToken(),
]);
