
<?php
/**
 * HashVote - backend/api/admin/pemilih/assign.php
 *
 * POST -> admin mencabut hak memilih.
 *
 * Body JSON:
 *   election_id : ID pemilihan
 *   action      : "remove"
 *   user_ids    : daftar ID pengguna (1-500 ID)
 *
 * Aturan:
 *  - remove : hanya pemilih yang BELUM memberikan suara.
 *  - Daftar pemilih terkunci begitu pemilihan diaktifkan
 *    (hanya draft yang bisa diubah).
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

if ($action !== 'remove') {
    // Menambah pemilih dilakukan melalui invite.php
    // berdasarkan username_unik.
    $errors['action'] = 'Hanya "remove" yang didukung. Untuk menambah pemilih gunakan invite.php';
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

        $userIds[$valid] = $valid;
    }

    $userIds = array_values($userIds);
}

if ($errors !== []) {
    jsonError('Data tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $election = lockElection($pdo, $electionId, $admin['id']);

    if ($election === null) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }

    // Hanya pemilihan berstatus draft yang boleh diubah.
    if (electionPhase($election) !== 'draft') {
        $pdo->rollBack();
        jsonError('Daftar pemilih terkunci setelah pemilihan diaktifkan', 409);
    }

    $marks = implode(',', array_fill(0, count($userIds), '?'));

    // Hapus hanya pemilih yang belum memberikan suara.
    $stmt = $pdo->prepare(
        "DELETE FROM election_voters
          WHERE election_id = ?
            AND has_voted = 0
            AND user_id IN ($marks)"
    );

    $stmt->execute([$electionId, ...$userIds]);
    $removed = $stmt->rowCount();

    // Hitung pemilih yang sudah memberikan suara.
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM election_voters
          WHERE election_id = ?
            AND has_voted = 1
            AND user_id IN ($marks)"
    );

    $stmt->execute([$electionId, ...$userIds]);
    $alreadyVoted = (int) $stmt->fetchColumn();

    $result = [
        'requested'      => count($userIds),
        'removed'        => $removed,
        'skipped_voted'  => $alreadyVoted,
        'not_registered' => count($userIds) - $removed - $alreadyVoted,
    ];

    $logAction = 'voter_remove';

    $pdo->commit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    throw $e;
}

$changed = $result['removed'];

writeAuditLog(
    $pdo,
    $admin['id'],
    $logAction,
    'election',
    $electionId,
    "Mencabut hak $changed pemilih pada pemilihan " . $electionId
);

jsonSuccess(
    "Selesai: $changed pemilih dicabut hak memilihnya",
    $result
);
