<?php
/**
 * HashVote - backend/api/pemilih/hasil/list.php
 *
 * GET -> hasil pemilihan untuk pemilih.
 *   (tanpa parameter) -> daftar pemilihan yang hasilnya sudah bisa dilihat
 *   ?election_id=1    -> hasil lengkap satu pemilihan
 *
 * Hasil hanya tampil jika SEMUA syarat terpenuhi:
 *   1. pemilih terdaftar di pemilihan itu (issue #1),
 *   2. pemilihan sudah selesai,
 *   3. admin sudah mempublikasikan hasil (result_published = 1).
 * Jika tidak, dijawab sama (403) agar status pemilihan tidak bisa
 * ditebak-tebak.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../security/hash_chain.php';

requireMethod('GET');
$user = requireAuth('pemilih');
$pdo  = getDatabaseConnection();

$baseSql =
    "SELECT e.id, e.election_name, e.status, e.start_date, e.end_date
       FROM election_voters ev
       JOIN elections e ON e.id = ev.election_id
      WHERE ev.user_id = ? AND e.result_published = 1 AND e.status <> 'draft'";

// ---- Hasil satu pemilihan -----------------------------------------------
if (isset($_GET['election_id'])) {
    $electionId = queryInt('election_id');
    if ($electionId === null) {
        jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Harus berupa bilangan bulat positif']);
    }

    $stmt = $pdo->prepare($baseSql . ' AND e.id = ?');
    $stmt->execute([$user['id'], $electionId]);
    $election = $stmt->fetch();

    if ($election === false || electionPhase($election) !== 'selesai') {
        jsonError('Hasil pemilihan ini belum tersedia', 403);
    }

    $tally = getElectionTally($pdo, $electionId);
    $chain = verifyVoteChain($pdo, $electionId);

    jsonSuccess('Hasil pemilihan', [
        'election' => [
            'id'            => (int) $election['id'],
            'election_name' => $election['election_name'],
            'start_date'    => $election['start_date'],
            'end_date'      => $election['end_date'],
        ],
        'results'               => $tally['candidates'],
        'total_votes'           => $tally['total_votes'],
        'leaders'               => $tally['leaders'],
        'is_tie'                => $tally['is_tie'],
        'voter_count'           => $tally['voter_count'],
        'voted_count'           => $tally['voted_count'],
        'participation_percent' => $tally['participation_percent'],
        'integrity'             => [
            'chain_status'  => $chain['status'],
            'total_records' => $chain['total_records'],
            'last_hash'     => $chain['last_hash'],
        ],
    ]);
}

// ---- Daftar pemilihan yang hasilnya tersedia ------------------------------
$stmt = $pdo->prepare($baseSql . ' ORDER BY e.end_date DESC, e.id DESC');
$stmt->execute([$user['id']]);

$elections = [];
foreach ($stmt->fetchAll() as $row) {
    if (electionPhase($row) === 'selesai') {
        $elections[] = [
            'id'            => (int) $row['id'],
            'election_name' => $row['election_name'],
            'start_date'    => $row['start_date'],
            'end_date'      => $row['end_date'],
        ];
    }
}

jsonSuccess('Daftar hasil pemilihan', ['elections' => $elections]);
