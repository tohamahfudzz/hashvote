<?php
/**
 * HashVote - backend/api/auth/logout.php
 *
 * POST -> logout. Header X-CSRF-Token wajib (mencegah situs lain
 * memaksa pengguna keluar). Jika pengguna memang sudah tidak login,
 * tetap membalas sukses.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireMethod('POST');

$user = currentUser();

if ($user === null) {
    jsonSuccess('Anda sudah keluar');
}

requireCsrf();

writeAuditLog(getDatabaseConnection(), $user['id'], 'logout', 'user', $user['id'], 'Logout');
logoutUser();

jsonSuccess('Logout berhasil');
