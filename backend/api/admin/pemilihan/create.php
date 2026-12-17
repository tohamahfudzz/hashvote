<?php
/**
 * HashVote - backend/api/admin/pemilihan/create.php
 *
 * POST -> admin membuat pemilihan baru. Selalu berstatus 'draft'; untuk
 *         membukanya admin mengubah status ke 'active' lewat update.php
 *         setelah kandidat dan pemilih disiapkan.
 *
 * Body JSON:
 *   election_name (wajib, 3-150 karakter)
 *   description   (opsional, maks 2000 karakter)
 *   start_date, end_date (wajib; 'YYYY-MM-DD HH:MM' atau 'YYYY-MM-DDTHH:MM')
 *
 * Kepala rantai hash (election_audit_heads) dibuat bersamaan di dalam
 * transaksi yang sama, dengan nilai awal GENESIS.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';
require_once __DIR__ . '/../../../security/hash_chain.php';

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$name        = inputString($input, 'election_name');
$description = inputString($input, 'description');
$startDate   = parseDateTime(inputString($input, 'start_date'));
$endDate     = parseDateTime(inputString($input, 'end_date'));

$errors = [];
if (strlen($name) < 3 || strlen($name) > 150) {
    $errors['election_name'] = 'Nama pemilihan harus 3-150 karakter';
}
if (strlen($description) > 2000) {
    $errors['description'] = 'Deskripsi maksimal 2000 karakter';
}
if ($startDate === null) {
    $errors['start_date'] = 'Tanggal mulai tidak valid';
}
if ($endDate === null) {
    $errors['end_date'] = 'Tanggal berakhir tidak valid';
}
if ($startDate !== null && $endDate !== null) {
    if (strtotime($endDate) <= strtotime($startDate)) {
        $errors['end_date'] = 'Tanggal berakhir harus setelah tanggal mulai';
    } elseif (strtotime($endDate) <= time()) {
        $errors['end_date'] = 'Tanggal berakhir harus di masa depan';
    }
}
if ($errors !== []) {
    jsonError('Data pemilihan tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare(
        "INSERT INTO elections (election_name, description, start_date, end_date, status, created_by)
         VALUES (?, ?, ?, ?, 'draft', ?)"
    );
    $stmt->execute([$name, $description !== '' ? $description : null, $startDate, $endDate, $admin['id']]);
    $electionId = (int) $pdo->lastInsertId();

    createChainHead($pdo, $electionId);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog($pdo, $admin['id'], 'election_create', 'election', $electionId, 'Membuat pemilihan: ' . $name);

jsonSuccess('Pemilihan berhasil dibuat', [
    'id'         => $electionId,
    'status'     => 'draft',
    'start_date' => $startDate,
    'end_date'   => $endDate,
], 201);
