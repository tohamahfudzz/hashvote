<?php
/**
 * HashVote - backend/api/admin/kandidat/update.php
 *
 * POST -> admin mengubah kandidat. Kirim "id" kandidat dan kolom yang
 *         ingin diubah: candidate_name, candidate_number, vision, mission.
 *
 * Hanya boleh selama pemilihan belum dimulai dan belum ada suara.
 * Kandidat tidak bisa dipindahkan ke pemilihan lain.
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

// Cari pemilihan milik kandidat (belum dikunci) agar bisa mengunci pemilihan lebih dulu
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
        jsonError('Kandidat hanya bisa diubah sebelum pemilihan dimulai', 409);
    }

    $stmt = $pdo->prepare('SELECT * FROM candidates WHERE id = ? FOR UPDATE');
    $stmt->execute([$candidateId]);
    $current = $stmt->fetch();
    if ($current === false) {
        $pdo->rollBack();
        jsonError('Kandidat tidak ditemukan', 404);
    }

    $changes = [];
    $errors  = [];

    if (array_key_exists('candidate_name', $input)) {
        $name = inputString($input, 'candidate_name');
        if (strlen($name) < 2 || strlen($name) > 150) {
            $errors['candidate_name'] = 'Nama kandidat harus 2-150 karakter';
        } elseif ($name !== $current['candidate_name']) {
            $changes['candidate_name'] = $name;
        }
    }

    foreach (['vision', 'mission'] as $field) {
        if (!array_key_exists($field, $input)) {
            continue;
        }
        $text = inputString($input, $field);
        if (strlen($text) > 2000) {
            $errors[$field] = ($field === 'vision' ? 'Visi' : 'Misi') . ' maksimal 2000 karakter';
        } else {
            $value = $text !== '' ? $text : null;
            if ($value !== $current[$field]) {
                $changes[$field] = $value;
            }
        }
    }

    if (array_key_exists('candidate_number', $input)) {
        $number = toPositiveInt($input['candidate_number']);
        if ($number === null || $number > 999) {
            $errors['candidate_number'] = 'Nomor urut harus bilangan bulat 1-999';
        } elseif ($number !== (int) $current['candidate_number']) {
            $changes['candidate_number'] = $number;
        }
    }

    if ($errors !== []) {
        $pdo->rollBack();
        jsonError('Data kandidat tidak valid', 422, $errors);
    }
    if ($changes === []) {
        $pdo->rollBack();
        jsonSuccess('Tidak ada perubahan', ['id' => $candidateId, 'changed' => []]);
    }

    // Nama kolom berasal dari daftar tetap di atas, bukan dari input pengguna
    $set = implode(', ', array_map(static fn (string $col): string => "$col = ?", array_keys($changes)));
    $stmt = $pdo->prepare("UPDATE candidates SET $set WHERE id = ?");
    $stmt->execute([...array_values($changes), $candidateId]);

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        jsonError('Data kandidat tidak valid', 422, ['candidate_number' => 'Nomor urut sudah dipakai']);
    }
    throw $e;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog($pdo, $admin['id'], 'candidate_update', 'candidate', $candidateId, 'Mengubah: ' . implode(', ', array_keys($changes)));

jsonSuccess('Kandidat berhasil diperbarui', ['id' => $candidateId, 'changed' => array_keys($changes)]);
