<?php
/**
 * HashVote - backend/api/admin/hasil/list.php
 *
 * GET ?election_id=1 -> hasil pemilihan untuk admin.
 *
 * Aturan: hasil hanya bisa dilihat SETELAH pemilihan selesai. Selama
 * pemilihan berlangsung, perolehan sementara tidak ditampilkan kepada
 * siapa pun (termasuk admin) agar tidak mempengaruhi pemilih. Selama itu
 * admin cukup memantau partisipasi lewat admin/pemilihan/detail.php.
 *
 * Hasil disertai ringkasan pemeriksaan integritas (rantai hash dan
 * kecocokan jumlah suara). Admin bisa melihat hasil walau belum
 * dipublikasikan; publikasi hanya mengatur apa yang dilihat pemilih.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../security/hash_chain.php';

requireMethod('GET');
$admin = requireAuth('admin');

$electionId = queryInt('election_id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Wajib diisi (bilangan bulat positif)']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare(
    'SELECT id, election_name, status, start_date, end_date, result_published
       FROM elections WHERE id = ? AND created_by = ?'
);
$stmt->execute([$electionId, $admin['id']]);
$election = $stmt->fetch();
if ($election === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$phase = electionPhase($election);
if ($phase !== 'selesai') {
    jsonError('Hasil baru dapat dilihat setelah pemilihan selesai', 403);
}

$tally = getElectionTally($pdo, $electionId);
$chain = verifyVoteChain($pdo, $electionId);

jsonSuccess('Hasil pemilihan', [
    'election' => [
        'id'               => (int) $election['id'],
        'election_name'    => $election['election_name'],
        'start_date'       => $election['start_date'],
        'end_date'         => $election['end_date'],
        'phase'            => $phase,
        'result_published' => (int) $election['result_published'] === 1,
    ],
    'results'               => $tally['candidates'],
    'total_votes'           => $tally['total_votes'],
    'leaders'               => $tally['leaders'],
    'is_tie'                => $tally['is_tie'],
    'voter_count'           => $tally['voter_count'],
    'voted_count'           => $tally['voted_count'],
    'participation_percent' => $tally['participation_percent'],
    'integrity'             => [
        'chain_status'      => $chain['status'],
        'total_records'     => $chain['total_records'],
        'last_hash'         => $chain['last_hash'],
        'votes_match_voted' => $tally['votes_match_voted'],
    ],
]);
