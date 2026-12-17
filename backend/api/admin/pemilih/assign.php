<?php
/**
 * HashVote - backend/api/admin/pemilih/assign.php
 *
 * POST -> admin memberi atau mencabut hak memilih (solusi issue #1:
 *         hanya pemilih yang terdaftar di sini yang boleh voting).
 *
 * Body JSON:
 *   election_id : ID pemilihan
 *   action      : "add" atau "remove"
 *   user_ids    : daftar ID pengguna (1-500 ID)
 *
 * Aturan:
 *  - add    : hanya akun berperan 'pemilih' yang aktif; yang sudah terdaftar dilewati.
 *  - remove : hanya yang BELUM memberikan suara; yang sudah memilih tidak
 *             dicabut (hak suaranya sudah terpakai).
 *  - Pemilihan yang sudah selesai tidak bisa diubah daftar pemilihnya.
 *
 * Respons memuat jumlah per kategori agar frontend bisa menampilkan ringkasan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

const ASSIGN_MAX_USERS = 500;

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$electionId = toPositiveInt($input['election_id'] ?? null);
$action     = inputString($input, 'action');
$rawIds     = $input['user_ids'] ?? null;

$errors = [];
if ($electionId === null) {
    $errors['election_id'] = 'ID pemilihan tidak valid';
}
if (!in_array($action, ['add', 'remove'], true)) {
    $errors['action'] = 'Harus "add" atau "remove"';
}

$userIds = [];
if (!is_array($rawIds) || $rawIds === [] || !array_is_list($rawIds)) {
    $errors['user_ids'] = 'Harus berupa daftar ID, minimal 1';
} elseif (count($rawIds) > ASSIGN_MAX_USERS) {
    $errors['user_ids'] = 'Maksimal ' . ASSIGN_MAX_USERS . ' ID per permintaan';
} else {
    foreach ($rawIds as $id) {
        $valid = toPositiveInt($id);
        if ($valid === null) {
            $errors['user_ids'] = 'Semua ID harus bilangan bulat positif';
            break;
        }
        $userIds[$valid] = $valid; // hilangkan duplikat
    }
    $userIds = array_values($userIds);
}
if ($errors !== []) {
    jsonError('Data tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $election = lockElection($pdo, $electionId);
    if ($election === null) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }
    if (electionPhase($election) === 'selesai') {
        $pdo->rollBack();
        jsonError('Pemilihan sudah selesai; daftar pemilih tidak bisa diubah', 409);
    }

    // Placeholder dibuat dari jumlah ID yang sudah divalidasi sebagai bilangan bulat
    $marks = implode(',', array_fill(0, count($userIds), '?'));

    if ($action === 'add') {
        // Akun yang valid: ada, berperan pemilih, aktif
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'pemilih' AND is_active = 1 AND id IN ($marks)");
        $stmt->execute($userIds);
        $validIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        // Yang sudah terdaftar
        $stmt = $pdo->prepare("SELECT user_id FROM election_voters WHERE election_id = ? AND user_id IN ($marks)");
        $stmt->execute([$electionId, ...$userIds]);
        $existing = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $toAdd = array_values(array_diff($validIds, $existing));

        $insert = $pdo->prepare('INSERT INTO election_voters (election_id, user_id, assigned_by) VALUES (?, ?, ?)');
        foreach ($toAdd as $userId) {
            $insert->execute([$electionId, $userId, $admin['id']]);
        }

        $result = [
            'requested'       => count($userIds),
            'added'           => count($toAdd),
            'already_assigned' => count(array_intersect($validIds, $existing)),
            'invalid'         => count($userIds) - count($validIds),
        ];
        $logAction = 'voter_assign';
    } else {
        // Hapus hanya yang belum memilih. Kondisi has_voted = 0 dievaluasi saat
        // penghapusan, jadi suara yang sedang diproses tidak bisa terlewat.
        $stmt = $pdo->prepare(
            "DELETE FROM election_voters
              WHERE election_id = ? AND has_voted = 0 AND user_id IN ($marks)"
        );
        $stmt->execute([$electionId, ...$userIds]);
        $removed = $stmt->rowCount();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ? AND has_voted = 1 AND user_id IN ($marks)");
        $stmt->execute([$electionId, ...$userIds]);
        $alreadyVoted = (int) $stmt->fetchColumn();

        $result = [
            'requested'     => count($userIds),
            'removed'       => $removed,
            'skipped_voted' => $alreadyVoted,
            'not_registered' => count($userIds) - $removed - $alreadyVoted,
        ];
        $logAction = 'voter_remove';
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$changed = $action === 'add' ? $result['added'] : $result['removed'];
writeAuditLog(
    $pdo, $admin['id'], $logAction, 'election', $electionId,
    ($action === 'add' ? "Mendaftarkan $changed pemilih" : "Mencabut hak $changed pemilih") . ' pada pemilihan ' . $electionId
);

jsonSuccess(
    $action === 'add'
        ? "Selesai: $changed pemilih didaftarkan"
        : "Selesai: $changed pemilih dicabut hak memilihnya",
    $result
);
