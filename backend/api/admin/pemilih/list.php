<?php
/**
 * HashVote - backend/api/admin/pemilih/list.php
 *
 * GET ?election_id=1 -> untuk halaman pengelolaan pemilih (hanya admin):
 *   data.voters    : pemilih yang SUDAH berhak di pemilihan ini,
 *                    beserta has_voted (sudah/belum memberikan suara)
 *   data.available : akun pemilih aktif yang BELUM terdaftar di pemilihan ini
 *                    (kandidat untuk ditambahkan lewat assign.php)
 *   data.editable  : false jika pemilihan sudah selesai
 *
 * Yang ditampilkan hanya APAKAH seseorang sudah memilih, tidak pernah
 * pilihannya (data itu tidak tersimpan terhubung dengan identitas).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
requireAuth('admin');

$electionId = queryInt('election_id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Wajib diisi (bilangan bulat positif)']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare('SELECT id, election_name, status, start_date, end_date FROM elections WHERE id = ?');
$stmt->execute([$electionId]);
$election = $stmt->fetch();
if ($election === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$stmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.username, u.email, ev.has_voted
       FROM election_voters ev
       JOIN users u ON u.id = ev.user_id
      WHERE ev.election_id = ?
      ORDER BY u.full_name ASC'
);
$stmt->execute([$electionId]);
$voters = array_map(static fn (array $u): array => [
    'id'        => (int) $u['id'],
    'full_name' => $u['full_name'],
    'username'  => $u['username'],
    'email'     => $u['email'],
    'has_voted' => (int) $u['has_voted'] === 1,
], $stmt->fetchAll());

$stmt = $pdo->prepare(
    "SELECT u.id, u.full_name, u.username, u.email
       FROM users u
      WHERE u.role = 'pemilih' AND u.is_active = 1
        AND NOT EXISTS (
              SELECT 1 FROM election_voters ev
               WHERE ev.election_id = ? AND ev.user_id = u.id
            )
      ORDER BY u.full_name ASC"
);
$stmt->execute([$electionId]);
$available = array_map(static fn (array $u): array => [
    'id'        => (int) $u['id'],
    'full_name' => $u['full_name'],
    'username'  => $u['username'],
    'email'     => $u['email'],
], $stmt->fetchAll());

$phase = electionPhase($election);

jsonSuccess('Daftar pemilih', [
    'election' => [
        'id'            => (int) $election['id'],
        'election_name' => $election['election_name'],
        'phase'         => $phase,
    ],
    'editable'  => $phase !== 'selesai',
    'voters'    => $voters,
    'available' => $available,
]);
