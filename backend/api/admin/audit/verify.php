<?php
/**
 * HashVote - backend/api/admin/audit/verify.php
 *
 * GET ?election_id=1[&expected_hash=...] -> admin memeriksa integritas
 * rantai hash suara sebuah pemilihan (hanya admin).
 *
 * Memanggil verifyVoteChain() yang menghitung ulang SHA-256 setiap
 * catatan, memeriksa hubungan previous_hash, kecocokan payload dengan
 * tabel votes, kepala rantai, dan jumlah suara.
 *
 * expected_hash (opsional): hash akhir yang dicatat di tempat terpisah
 * (misalnya dicetak atau disimpan di luar database). Jika dikirim, hash
 * akhir rantai dibandingkan dengannya. Ini menutup kelemahan yang
 * disebut README: pihak yang bisa mengubah seluruh database masih dapat
 * menghitung ulang semua hash, tetapi tidak dapat mengubah catatan
 * pembanding yang disimpan di luar.
 *
 * Status VALID hanya berarti data cocok dengan rantai yang diperiksa,
 * bukan bukti mutlak bahwa seluruh proses bebas manipulasi.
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

$expectedHash = null;
if (isset($_GET['expected_hash'])) {
    $value = $_GET['expected_hash'];
    if (!is_string($value) || preg_match('/^[0-9a-fA-F]{64}$/', $value) !== 1) {
        jsonError('expected_hash tidak valid', 422, ['expected_hash' => 'Harus 64 karakter heksadesimal']);
    }
    $expectedHash = strtolower($value);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare('SELECT id, election_name, status, start_date, end_date FROM elections WHERE id = ?');
$stmt->execute([$electionId]);
$election = $stmt->fetch();
if ($election === false) {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$result = verifyVoteChain($pdo, $electionId);

$anchorMatch = null;
if ($expectedHash !== null) {
    $anchorMatch = hashEquals($result['last_hash'], $expectedHash);
}

$overallValid = $result['valid'] && $anchorMatch !== false;

writeAuditLog(
    $pdo, $admin['id'], 'audit_verify', 'election', $electionId,
    'Verifikasi hash: ' . ($overallValid ? 'VALID' : 'INVALID') . ' (' . $result['total_records'] . ' catatan)'
);

jsonSuccess($overallValid ? 'Rantai hash VALID' : 'Rantai hash INVALID', [
    'election' => [
        'id'            => (int) $election['id'],
        'election_name' => $election['election_name'],
        'phase'         => electionPhase($election),
    ],
    'status'         => $overallValid ? 'VALID' : 'INVALID',
    'chain_valid'    => $result['valid'],
    'anchor_match'   => $anchorMatch,        // null jika expected_hash tidak dikirim
    'total_records'  => $result['total_records'],
    'last_sequence'  => $result['last_sequence'],
    'last_hash'      => $result['last_hash'], // catat hash ini di tempat terpisah
    'genesis_hash'   => GENESIS_HASH,
    'errors'         => $result['errors'],
    'checked_at'     => date('Y-m-d H:i:s'),
]);
