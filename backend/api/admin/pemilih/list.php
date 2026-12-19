<?php
/**
 * HashVote - backend/api/admin/pemilih/list.php
 *
 * GET ?election_id=1 -> untuk halaman pengelolaan pemilih (hanya admin
 * pemilik pemilihan):
 *   data.voters     : pemilih yang sudah berhak di pemilihan ini
 *   data.editable   : true hanya saat draft (daftar terkunci setelah diaktifkan)
 *   data.voter_list : total, fingerprint, locked_hash, intact
 *
 * has_voted per pemilih bernilai null selama pemilihan berlangsung, agar admin
 * tidak bisa mengaitkan seseorang dengan waktu ia memilih. Pencarian akun untuk
 * diundang memakai search.php dan invite.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$admin = requireAuth('admin');

$electionId = queryInt('election_id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Wajib diisi (bilangan bulat positif)']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare('SELECT id, election_name, status, start_date, end_date, voter_list_hash FROM elections WHERE id = ? AND created_by = ?');
$stmt->execute([$electionId, $admin['id']]);
$election = $stmt->fetch();
if ($election === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$stmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.username_unik, ev.has_voted
       FROM election_voters ev
       JOIN users u ON u.id = ev.user_id
      WHERE ev.election_id = ?
      ORDER BY u.full_name ASC'
);
$stmt->execute([$electionId]);

$phase       = electionPhase($election);
$hideVoted   = $phase === 'berlangsung';
$fingerprint = voterListFingerprint($pdo, $electionId);

$voters = array_map(static fn (array $u): array => [
    'id'            => (int) $u['id'],
    'full_name'     => $u['full_name'],
    'username_unik' => $u['username_unik'],
    // Selama pemilihan berlangsung admin tidak boleh tahu siapa yang sudah memilih
    'has_voted'     => $hideVoted ? null : (int) $u['has_voted'] === 1,
], $stmt->fetchAll());

jsonSuccess('Daftar pemilih', [
    'election' => [
        'id'            => (int) $election['id'],
        'election_name' => $election['election_name'],
        'phase'         => $phase,
    ],
    'editable'   => $phase === 'draft',
    'voter_list' => [
        'total'       => count($voters),
        'fingerprint' => $fingerprint,
        'locked_hash' => $election['voter_list_hash'],
        'intact'      => voterListIntact($election['voter_list_hash'], $fingerprint),
    ],
    'voters'     => $voters,
]);