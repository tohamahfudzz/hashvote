<?php
/**
 * HashVote - backend/api/admin/pemilihan/detail.php
 *
 * GET ?id=1 -> detail satu pemilihan (hanya admin): informasi, daftar
 *              kandidat, jumlah pemilih, dan posisi rantai hash.
 *
 * Tidak menampilkan perolehan suara per kandidat (lihat admin/hasil/list.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$admin = requireAuth('admin');

$electionId = queryInt('id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['id' => 'Harus berupa bilangan bulat positif']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare(
    'SELECT id, election_name, description, start_date, end_date, status,
            result_published, created_by, created_at, updated_at
       FROM elections WHERE id = ? AND created_by = ?'
);
$stmt->execute([$electionId, $admin['id']]);
$election = $stmt->fetch();

if ($election === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$stmt = $pdo->prepare(
    'SELECT id, candidate_number, candidate_name, vision, mission, photo_path
       FROM candidates WHERE election_id = ? ORDER BY candidate_number ASC'
);
$stmt->execute([$electionId]);
$candidates = array_map(static fn (array $c): array => [
    'id'               => (int) $c['id'],
    'candidate_number' => (int) $c['candidate_number'],
    'candidate_name'   => $c['candidate_name'],
    'vision'           => $c['vision'],
    'mission'          => $c['mission'],
    'photo_path'       => $c['photo_path'],
], $stmt->fetchAll());

$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS voter_count, COALESCE(SUM(has_voted), 0) AS voted_count
       FROM election_voters WHERE election_id = ?'
);
$stmt->execute([$electionId]);
$counts = $stmt->fetch();

$stmt = $pdo->prepare(
    'SELECT last_sequence, last_hash FROM election_audit_heads WHERE election_id = ?'
);
$stmt->execute([$electionId]);
$head = $stmt->fetch();

jsonSuccess('Detail pemilihan', [
    'id'               => (int) $election['id'],
    'election_name'    => $election['election_name'],
    'description'      => $election['description'],
    'start_date'       => $election['start_date'],
    'end_date'         => $election['end_date'],
    'status'           => $election['status'],
    'phase'            => electionPhase($election),
    'result_published' => (int) $election['result_published'] === 1,
    'created_at'       => $election['created_at'],
    'updated_at'       => $election['updated_at'],
    'candidates'       => $candidates,
    'voter_count'      => (int) $counts['voter_count'],
    'voted_count'      => (int) $counts['voted_count'],
    'hash_chain'       => [
        'last_sequence' => $head !== false ? (int) $head['last_sequence'] : 0,
        'last_hash'     => $head !== false ? $head['last_hash'] : null,
    ],
]);
