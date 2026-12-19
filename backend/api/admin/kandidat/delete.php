<?php
/**
 * HashVote - backend/api/admin/kandidat/delete.php
 *
 * POST {"id": 5} -> admin menghapus kandidat.
 *
 * Hanya boleh selama pemilihan belum dimulai dan belum ada suara.
 * Jika pemilihan sudah berstatus 'active' (menunggu waktu mulai), jumlah
 * kandidat tidak boleh turun di bawah 2.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$candidateId = toPositiveInt($input['id'] ?? null);
if ($candidateId === null) {
    jsonError('ID kandidat tidak valid', 422, ['id' => 'Harus berupa bilangan bulat positif']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare(
    'SELECT c.election_id FROM candidates c
       JOIN elections e ON e.id = c.election_id
      WHERE c.id = ? AND e.created_by = ?'
);
$stmt->execute([$candidateId, $admin['id']]);
$electionId = $stmt->fetchColumn();
if ($electionId === false) {
    jsonError('Kandidat tidak ditemukan', 404);
}
$electionId = (int) $electionId;

$pdo->beginTransaction();

try {
    $election = lockElection($pdo, $electionId, $admin['id']);
    if ($election === null) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }
    if (!candidatesEditable($pdo, $election)) {
        $pdo->rollBack();
        jsonError('Kandidat hanya bisa dihapus sebelum pemilihan dimulai', 409);
    }

    $stmt = $pdo->prepare('SELECT candidate_name FROM candidates WHERE id = ? FOR UPDATE');
    $stmt->execute([$candidateId]);
    $candidate = $stmt->fetch();
    if ($candidate === false) {
        $pdo->rollBack();
        jsonError('Kandidat tidak ditemukan', 404);
    }

    if ($election['status'] === 'active') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM candidates WHERE election_id = ?');
        $stmt->execute([$electionId]);
        if ((int) $stmt->fetchColumn() <= 2) {
            $pdo->rollBack();
            jsonError('Pemilihan yang sudah dibuka butuh minimal 2 kandidat', 409);
        }
    }

    $pdo->prepare('DELETE FROM candidates WHERE id = ?')->execute([$candidateId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog($pdo, $admin['id'], 'candidate_delete', 'candidate', $candidateId, 'Menghapus kandidat: ' . $candidate['candidate_name']);

jsonSuccess('Kandidat berhasil dihapus', ['id' => $candidateId]);
