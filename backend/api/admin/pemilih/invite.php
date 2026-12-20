<?php
/**
 * HashVote - backend/api/admin/pemilih/invite.php
 *
 * POST -> mendaftarkan pemilih ke pemilihan MILIK ADMIN INI berdasarkan
 *         username_unik. Header X-CSRF-Token wajib.
 *         Body JSON: election_id, usernames (daftar, 1-50)
 *
 * Mencabut hak memilih tetap lewat assign.php (action "remove").
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

const INVITE_MAX_USERNAMES = 50;

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$electionId = toPositiveInt($input['election_id'] ?? null);
$rawNames   = $input['usernames'] ?? null;

$errors = [];
if ($electionId === null) {
    $errors['election_id'] = 'ID pemilihan tidak valid';
}

$usernames = [];
if (!is_array($rawNames) || $rawNames === [] || !array_is_list($rawNames)) {
    $errors['usernames'] = 'Harus berupa daftar username, minimal 1';
} elseif (count($rawNames) > INVITE_MAX_USERNAMES) {
    $errors['usernames'] = 'Maksimal ' . INVITE_MAX_USERNAMES . ' username per permintaan';
} else {
    foreach ($rawNames as $name) {
        $name = is_string($name) ? ltrim(strtolower(trim($name)), '@') : '';
        if (validateUsernameUnik($name) !== null) {
            $errors['usernames'] = 'Setiap username harus 5-30 karakter: huruf kecil, angka, underscore';
            break;
        }
        $usernames[$name] = $name; // hilangkan duplikat
    }
}
if ($errors !== []) {
    jsonError('Data tidak valid', 422, $errors);
}
$usernames = array_values($usernames);

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $election = lockElection($pdo, $electionId, $admin['id']);
    if ($election === null) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }
    if (electionPhase($election) !== 'draft') {
        $pdo->rollBack();
        jsonError('Daftar pemilih terkunci setelah pemilihan diaktifkan', 409);
    }

    throttleUserLookup(count($usernames));

    // Hanya akun pemilih yang aktif. Admin tidak bisa diundang menjadi pemilih.
    $marks = implode(',', array_fill(0, count($usernames), '?'));
    $stmt  = $pdo->prepare(
        "SELECT id FROM users WHERE role = 'pemilih' AND is_active = 1 AND username_unik IN ($marks)"
    );
    $stmt->execute($usernames);
    $foundIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    $existing = [];
    if ($foundIds !== []) {
        $idMarks = implode(',', array_fill(0, count($foundIds), '?'));
        $stmt    = $pdo->prepare("SELECT user_id FROM election_voters WHERE election_id = ? AND user_id IN ($idMarks)");
        $stmt->execute([$electionId, ...$foundIds]);
        $existing = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    $toAdd  = array_values(array_diff($foundIds, $existing));
    $insert = $pdo->prepare('INSERT INTO election_voters (election_id, user_id, assigned_by) VALUES (?, ?, ?)');
    foreach ($toAdd as $userId) {
        $insert->execute([$electionId, $userId, $admin['id']]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$result = [
    'requested'          => count($usernames),
    'added'              => count($toAdd),
    'already_registered' => count($existing),
    'not_found'          => count($usernames) - count($foundIds),
];

writeAuditLog(
    $pdo, $admin['id'], 'voter_assign', 'election', $electionId,
    'Mengundang ' . $result['added'] . ' pemilih pada pemilihan ' . $electionId
);

jsonSuccess('Selesai: ' . $result['added'] . ' pemilih didaftarkan', $result);