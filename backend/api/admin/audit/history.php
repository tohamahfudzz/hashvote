<?php
/**
 * HashVote - backend/api/admin/audit/history.php
 *
 * GET -> laporan audit (hanya admin), dengan halaman (pagination).
 *
 * ?type=logs  (bawaan) : catatan aktivitas sistem (tabel audit_logs)
 *     opsional: election_id, action, page, per_page
 * ?type=chain          : catatan rantai hash suara satu pemilihan
 *     wajib   : election_id ; opsional: page, per_page
 *
 * type=chain hanya menampilkan nomor urut dan nilai hash
 * (previous_hash, record_hash), tidak menampilkan payload.
 *
 * page mulai dari 1; per_page 1-100 (bawaan 20).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';

requireMethod('GET');
$admin = requireAuth('admin');
$pdo = getDatabaseConnection();

// ---- parameter umum ----
$type = $_GET['type'] ?? 'logs';
if (!is_string($type) || !in_array($type, ['logs', 'chain'], true)) {
    jsonError('type tidak valid', 422, ['type' => 'Harus logs atau chain']);
}

$page    = isset($_GET['page']) ? queryInt('page') : 1;
$perPage = isset($_GET['per_page']) ? queryInt('per_page') : 20;
if ($page === null) {
    jsonError('page tidak valid', 422, ['page' => 'Harus bilangan bulat positif']);
}
if ($perPage === null || $perPage > 100) {
    jsonError('per_page tidak valid', 422, ['per_page' => 'Harus 1-100']);
}
$offset = ($page - 1) * $perPage;

$electionId = null;
if (isset($_GET['election_id'])) {
    $electionId = queryInt('election_id');
    if ($electionId === null) {
        jsonError('election_id tidak valid', 422, ['election_id' => 'Harus bilangan bulat positif']);
    }
}

// ---- type = chain ----
// Pemilihan yang diminta harus milik admin ini.
if ($electionId !== null) {
    $own = $pdo->prepare('SELECT 1 FROM elections WHERE id = ? AND created_by = ?');
    $own->execute([$electionId, $admin['id']]);
    if ($own->fetchColumn() === false) {
        jsonError('Pemilihan tidak ditemukan', 404);
    }
}

if ($type === 'chain') {
    if ($electionId === null) {
        jsonError('election_id wajib untuk type=chain', 422, ['election_id' => 'Wajib diisi']);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vote_hash_chain WHERE election_id = ?');
    $stmt->execute([$electionId]);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT sequence_no, previous_hash, record_hash
           FROM vote_hash_chain WHERE election_id = ?
          ORDER BY sequence_no ASC LIMIT ? OFFSET ?'
    );
    $stmt->bindValue(1, $electionId, PDO::PARAM_INT);
    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();

    $records = array_map(static fn (array $r): array => [
        'sequence_no'   => (int) $r['sequence_no'],
        'previous_hash' => $r['previous_hash'],
        'record_hash'   => $r['record_hash'],
    ], $stmt->fetchAll());

    jsonSuccess('Catatan rantai hash', [
        'election_id' => $electionId,
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => (int) ceil($total / $perPage),
        'records'     => $records,
    ]);
}

// ---- type = logs ----
// Log aktivitas: hanya tindakan admin ini sendiri.
$where  = ['a.user_id = ?'];
$params = [$admin['id']];

if ($electionId !== null) {
    $where[]  = "a.entity_type = 'election' AND a.entity_id = ?";
    $params[] = $electionId;
}
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    if (!is_string($action) || preg_match('/^[a-z_]{1,50}$/', $action) !== 1) {
        jsonError('action tidak valid', 422, ['action' => 'Hanya huruf kecil dan underscore']);
    }
    $where[]  = 'a.action = ?';
    $params[] = $action;
}
$whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT a.id, a.user_id, u.full_name, u.username, a.action, a.entity_type,
            a.entity_id, a.description, a.ip_address, a.created_at
       FROM audit_logs a
       LEFT JOIN users u ON u.id = a.user_id
       $whereSql
      ORDER BY a.id DESC
      LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $p) {
    $stmt->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($i, $offset, PDO::PARAM_INT);
$stmt->execute();

$logs = array_map(static fn (array $r): array => [
    'id'          => (int) $r['id'],
    'user_id'     => $r['user_id'] !== null ? (int) $r['user_id'] : null,
    'full_name'   => $r['full_name'],
    'username'    => $r['username'],
    'action'      => $r['action'],
    'entity_type' => $r['entity_type'],
    'entity_id'   => $r['entity_id'] !== null ? (int) $r['entity_id'] : null,
    'description' => $r['description'],
    'ip_address'  => $r['ip_address'],
    'created_at'  => $r['created_at'],
], $stmt->fetchAll());

jsonSuccess('Catatan aktivitas', [
    'page'        => $page,
    'per_page'    => $perPage,
    'total'       => $total,
    'total_pages' => (int) ceil($total / $perPage),
    'logs'        => $logs,
]);
