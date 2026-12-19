<?php
/**
 * HashVote - backend/api/admin/kandidat/create.php
 *
 * POST -> admin menambah kandidat.
 * Body JSON: election_id, candidate_name (wajib); candidate_number,
 *            vision, mission (opsional). Jika candidate_number kosong,
 *            dipakai nomor urut berikutnya.
 *
 * Hanya boleh selama pemilihan belum dimulai dan belum ada suara.
 * (Unggah foto kandidat belum didukung; photo_path tetap kosong.)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$electionId = toPositiveInt($input['election_id'] ?? null);
$name       = inputString($input, 'candidate_name');
$vision     = inputString($input, 'vision');
$mission    = inputString($input, 'mission');
$number     = null;

$errors = [];
if ($electionId === null) {
    $errors['election_id'] = 'ID pemilihan tidak valid';
}
if (strlen($name) < 2 || strlen($name) > 150) {
    $errors['candidate_name'] = 'Nama kandidat harus 2-150 karakter';
}
if (strlen($vision) > 2000) {
    $errors['vision'] = 'Visi maksimal 2000 karakter';
}
if (strlen($mission) > 2000) {
    $errors['mission'] = 'Misi maksimal 2000 karakter';
}
if (array_key_exists('candidate_number', $input) && $input['candidate_number'] !== null && $input['candidate_number'] !== '') {
    $number = toPositiveInt($input['candidate_number']);
    if ($number === null || $number > 999) {
        $errors['candidate_number'] = 'Nomor urut harus bilangan bulat 1-999';
    }
}
if ($errors !== []) {
    jsonError('Data kandidat tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $election = lockElection($pdo, $electionId, $admin['id']);
    if ($election === null) {
        $pdo->rollBack();
        jsonError('Pemilihan tidak ditemukan', 404);
    }
    if (!candidatesEditable($pdo, $election)) {
        $pdo->rollBack();
        jsonError('Kandidat hanya bisa ditambah sebelum pemilihan dimulai', 409);
    }

    if ($number === null) {
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(candidate_number), 0) + 1 FROM candidates WHERE election_id = ?');
        $stmt->execute([$electionId]);
        $number = (int) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare(
        'INSERT INTO candidates (election_id, candidate_number, candidate_name, vision, mission)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $electionId, $number, $name,
        $vision !== '' ? $vision : null,
        $mission !== '' ? $mission : null,
    ]);
    $candidateId = (int) $pdo->lastInsertId();

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') { // UNIQUE (election_id, candidate_number)
        jsonError('Data kandidat tidak valid', 422, ['candidate_number' => 'Nomor urut sudah dipakai']);
    }
    throw $e;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog($pdo, $admin['id'], 'candidate_create', 'candidate', $candidateId, 'Menambah kandidat: ' . $name);

jsonSuccess('Kandidat berhasil ditambahkan', [
    'id'               => $candidateId,
    'election_id'      => $electionId,
    'candidate_number' => $number,
], 201);
