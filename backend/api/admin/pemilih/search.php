<?php
/**
 * HashVote - backend/api/admin/pemilih/search.php
 *
 * GET ?election_id=1&q=budi -> mencari akun pemilih berdasarkan username_unik.
 *
 * Aturan:
 *  - q: 3-32 karakter a-z, 0-9, _ (awalan "@" diabaikan). Pencocokan AWALAN.
 *  - Hanya akun ber-role pemilih yang aktif. Maksimal 10 hasil.
 *  - Yang dikembalikan hanya username_unik (tanpa nama lengkap atau email).
 *  - Pemilihan harus milik admin ini; dibatasi 60 pencarian per menit.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

const SEARCH_MAX_RESULTS = 10;

requireMethod('GET');
$admin = requireAuth('admin');

$electionId = queryInt('election_id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Wajib diisi (bilangan bulat positif)']);
}

$q = is_string($_GET['q'] ?? null) ? strtolower(trim($_GET['q'])) : '';
$q = ltrim($q, '@');
if (preg_match('/^[a-z0-9_]{3,32}$/', $q) !== 1) {
    jsonError('Kata kunci tidak valid', 422, ['q' => 'Isi minimal 3 karakter: huruf kecil, angka, atau underscore']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare('SELECT id FROM elections WHERE id = ? AND created_by = ?');
$stmt->execute([$electionId, $admin['id']]);
if ($stmt->fetchColumn() === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

throttleUserLookup(1);

// "_" adalah karakter khusus di LIKE, jadi di-escape agar dicocokkan apa adanya
$like = str_replace('_', '\\_', $q) . '%';

$stmt = $pdo->prepare(
    "SELECT u.username_unik,
            EXISTS (SELECT 1 FROM election_voters ev
                     WHERE ev.election_id = ? AND ev.user_id = u.id) AS already_registered
       FROM users u
      WHERE u.role = 'pemilih' AND u.is_active = 1
        AND u.username_unik LIKE ? ESCAPE '\\\\'
      ORDER BY (u.username_unik = ?) DESC, u.username_unik ASC
      LIMIT " . SEARCH_MAX_RESULTS
);
$stmt->execute([$electionId, $like, $q]);

$results = array_map(static fn (array $r): array => [
    'username_unik'      => $r['username_unik'],
    'already_registered' => (int) $r['already_registered'] === 1,
], $stmt->fetchAll());

jsonSuccess('Hasil pencarian', ['query' => $q, 'results' => $results]);