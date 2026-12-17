<?php
/**
 * HashVote - backend/api/pemilih/pemilihan/list.php
 *
 * GET -> pemilihan yang boleh dilihat pemilih yang sedang login.
 *
 *   (tanpa parameter) -> daftar pemilihan tempat ia terdaftar
 *   ?election_id=1    -> detail satu pemilihan beserta daftar kandidat
 *
 * Aturan (issue #1): hanya pemilihan tempat pemilih TERDAFTAR yang
 * terlihat, dan pemilihan 'draft' disembunyikan. Pemilihan yang tidak
 * ada dan yang tidak diikuti dijawab sama (403) agar ID tidak bisa
 * ditebak. Perolehan suara tidak pernah ditampilkan di sini.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$user = requireAuth('pemilih');
$pdo  = getDatabaseConnection();

function formatElectionForVoter(array $row): array
{
    $phase    = electionPhase($row);
    $hasVoted = (int) $row['has_voted'] === 1;

    return [
        'id'               => (int) $row['id'],
        'election_name'    => $row['election_name'],
        'description'      => $row['description'],
        'start_date'       => $row['start_date'],
        'end_date'         => $row['end_date'],
        'phase'            => $phase,
        'has_voted'        => $hasVoted,
        'can_vote'         => $phase === 'berlangsung' && !$hasVoted,
        'result_published' => (int) $row['result_published'] === 1 && $phase === 'selesai',
    ];
}

$baseSql =
    "SELECT e.id, e.election_name, e.description, e.status, e.start_date, e.end_date,
            e.result_published, ev.has_voted
       FROM election_voters ev
       JOIN elections e ON e.id = ev.election_id
      WHERE ev.user_id = ? AND e.status <> 'draft'";

// ---- Detail satu pemilihan + kandidat ---------------------------------
if (isset($_GET['election_id'])) {
    $electionId = queryInt('election_id');
    if ($electionId === null) {
        jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Harus berupa bilangan bulat positif']);
    }

    $stmt = $pdo->prepare($baseSql . ' AND e.id = ?');
    $stmt->execute([$user['id'], $electionId]);
    $row = $stmt->fetch();
    if ($row === false) {
        jsonError('Anda tidak terdaftar sebagai pemilih pada pemilihan ini', 403);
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

    jsonSuccess('Detail pemilihan', formatElectionForVoter($row) + ['candidates' => $candidates]);
}

// ---- Daftar pemilihan ---------------------------------------------------
$stmt = $pdo->prepare($baseSql . ' ORDER BY e.start_date DESC, e.id DESC');
$stmt->execute([$user['id']]);

jsonSuccess('Daftar pemilihan', [
    'elections' => array_map('formatElectionForVoter', $stmt->fetchAll()),
]);
