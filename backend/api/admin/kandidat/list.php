<?php
/**
 * HashVote - backend/api/admin/kandidat/list.php
 *
 * GET ?election_id=1 -> daftar kandidat sebuah pemilihan (hanya admin).
 * Tidak menampilkan perolehan suara (lihat admin/hasil/list.php).
 *
 * data.editable = true jika kandidat masih boleh ditambah/diubah/dihapus
 * (pemilihan belum dimulai dan belum ada suara). Frontend memakainya
 * untuk menampilkan atau menyembunyikan tombol ubah/hapus.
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

$stmt = $pdo->prepare('SELECT id, election_name, status, start_date, end_date FROM elections WHERE id = ? AND created_by = ?');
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

jsonSuccess('Daftar kandidat', [
    'election' => [
        'id'            => (int) $election['id'],
        'election_name' => $election['election_name'],
        'phase'         => electionPhase($election),
    ],
    'editable'   => candidatesEditable($pdo, $election),
    'candidates' => $candidates,
]);
