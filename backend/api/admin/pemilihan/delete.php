<?php
/**
 * HashVote - backend/api/admin/pemilihan/delete.php
 *
 * POST {"id": 1} -> admin menghapus pemilihan.
 *
 * Hanya boleh jika pemilihan BELUM memiliki suara sama sekali. Pemilihan
 * yang sudah punya suara tidak boleh dihapus karena akan menghilangkan
 * catatan dan rantai hash; tutup saja dengan status 'closed'.
 * (Database juga menolak lewat foreign key RESTRICT.)
 *
 * Kandidat dan daftar pemilih ikut terhapus (CASCADE). Kepala rantai
 * hash yang masih kosong dihapus lebih dulu di transaksi yang sama.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$electionId = toPositiveInt($input['id'] ?? null);
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['id' => 'Harus berupa bilangan bulat positif']);
}

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare('SELECT election_name FROM elections WHERE id = ? AND created_by = ? FOR UPDATE');
    $stmt->execute([$electionId, $admin['id']]);
    $election = $stmt->fetch();

    if ($election === false) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $stmt->execute([$electionId]);
    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->rollBack();
        jsonError('Pemilihan sudah memiliki suara dan tidak bisa dihapus. Ubah statusnya menjadi closed.', 409);
    }

    $pdo->prepare('DELETE FROM election_audit_heads WHERE election_id = ?')->execute([$electionId]);
    $pdo->prepare('DELETE FROM elections WHERE id = ?')->execute([$electionId]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog($pdo, $admin['id'], 'election_delete', 'election', $electionId, 'Menghapus pemilihan: ' . $election['election_name']);

jsonSuccess('Pemilihan berhasil dihapus', ['id' => $electionId]);
