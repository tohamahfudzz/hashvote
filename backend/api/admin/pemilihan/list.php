<?php
/**
 * HashVote - backend/api/admin/pemilihan/list.php
 *
 * GET -> daftar semua pemilihan (hanya admin), beserta jumlah kandidat,
 *        pemilih terdaftar, dan pemilih yang sudah memberikan suara.
 *
 * Opsional: ?status=draft|active|closed untuk menyaring.
 * Tidak menampilkan perolehan suara per kandidat (lihat admin/hasil/list.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$admin = requireAuth('admin');
$pdo = getDatabaseConnection();

$sql = 'SELECT e.id, e.election_name, e.description, e.start_date, e.end_date,
               e.status, e.result_published, e.created_at,
               (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count,
               (SELECT COUNT(*) FROM election_voters ev WHERE ev.election_id = e.id) AS voter_count,
               (SELECT COUNT(*) FROM election_voters ev
                 WHERE ev.election_id = e.id AND ev.has_voted = 1) AS voted_count
          FROM elections e';
$sql .= ' WHERE e.created_by = ?';
$params = [$admin['id']];

if (isset($_GET['status'])) {
    $status = $_GET['status'];
    if (!is_string($status) || !in_array($status, ['draft', 'active', 'closed'], true)) {
        jsonError('Filter status tidak valid', 422, ['status' => 'Harus draft, active, atau closed']);
    }
    $sql .= ' AND e.status = ?';
    $params[] = $status;
}

$sql .= ' ORDER BY e.start_date DESC, e.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$elections = array_map(static function (array $row): array {
    return [
        'id'               => (int) $row['id'],
        'election_name'    => $row['election_name'],
        'description'      => $row['description'],
        'start_date'       => $row['start_date'],
        'end_date'         => $row['end_date'],
        'status'           => $row['status'],
        'phase'            => electionPhase($row),
        'result_published' => (int) $row['result_published'] === 1,
        'candidate_count'  => (int) $row['candidate_count'],
        'voter_count'      => (int) $row['voter_count'],
        'voted_count'      => (int) $row['voted_count'],
        'created_at'       => $row['created_at'],
    ];
}, $stmt->fetchAll());

jsonSuccess('Daftar pemilihan', ['elections' => $elections]);
