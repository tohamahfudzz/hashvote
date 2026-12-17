<?php
/**
 * HashVote - backend/api/pemilih/voting/status.php
 *
 * GET -> status voting milik pemilih yang sedang login.
 *
 *   ?election_id=1  -> status satu pemilihan
 *   (tanpa parameter) -> daftar semua pemilihan tempat pemilih terdaftar
 *
 * Yang dikembalikan hanya APAKAH pemilih sudah memberikan suara
 * (has_voted), tidak pernah kandidat apa yang dipilih. Data itu memang
 * tidak tersimpan terhubung dengan identitas pemilih.
 *
 * Pemilihan hanya terlihat jika pemilih terdaftar di dalamnya (issue #1)
 * dan pemilihannya bukan draft. Pemilihan yang tidak ada dan pemilihan
 * yang tidak diikuti dijawab sama (403) agar ID tidak bisa ditebak-tebak.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$user = requireAuth('pemilih');
$pdo  = getDatabaseConnection();

/**
 * Mengubah baris database menjadi bentuk respons.
 */
function formatVoteStatus(array $row): array
{
    $phase    = electionPhase($row);
    $hasVoted = (int) $row['has_voted'] === 1;

    return [
        'election_id'   => (int) $row['election_id'],
        'election_name' => $row['election_name'],
        'start_date'    => $row['start_date'],
        'end_date'      => $row['end_date'],
        'phase'         => $phase,
        'has_voted'     => $hasVoted,
        'can_vote'      => $phase === 'berlangsung' && !$hasVoted,
    ];
}

$baseSql =
    "SELECT e.id AS election_id, e.election_name, e.status, e.start_date, e.end_date,
            ev.has_voted
       FROM election_voters ev
       JOIN elections e ON e.id = ev.election_id
      WHERE ev.user_id = ? AND e.status <> 'draft'";

// ---- Satu pemilihan --------------------------------------------------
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

    jsonSuccess('Status voting', formatVoteStatus($row));
}

// ---- Semua pemilihan milik pemilih ----------------------------------
$stmt = $pdo->prepare($baseSql . ' ORDER BY e.start_date DESC, e.id DESC');
$stmt->execute([$user['id']]);

$elections = array_map('formatVoteStatus', $stmt->fetchAll());

jsonSuccess('Daftar status voting', ['elections' => $elections]);
