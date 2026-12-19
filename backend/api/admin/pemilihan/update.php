<?php
/**
 * HashVote - backend/api/admin/pemilihan/update.php
 *
 * POST -> admin mengubah pemilihan. Kirim "id" dan hanya kolom yang ingin
 *         diubah: election_name, description, start_date, end_date,
 *         status, result_published.
 *
 * Aturan (menjaga integritas pemilihan dan suara):
 *  - Pemilihan 'closed': hanya result_published yang boleh diubah.
 *  - Tanggal mulai/berakhir terkunci setelah ADA suara masuk.
 *  - Perpindahan status: draft -> active | closed, active -> closed.
 *    Tidak ada jalan kembali (closed tidak bisa dibuka lagi).
 *  - Membuka pemilihan (-> active) butuh minimal 2 kandidat, minimal
 *    1 pemilih terdaftar, dan tanggal berakhir belum lewat.
 *  - Hasil hanya bisa dipublikasikan setelah pemilihan selesai, dan
 *    publikasi tidak bisa ditarik kembali.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

/**
 * Penolakan aturan bisnis (409/422), memicu rollback.
 */
final class ElectionUpdateRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}

requireMethod('POST');
$admin = requireAuth('admin');
$input = getJsonInput();

$electionId = toPositiveInt($input['id'] ?? null);
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['id' => 'Harus berupa bilangan bulat positif']);
}

$allowedTransitions = [
    'draft'  => ['active', 'closed'],
    'active' => ['closed'],
    'closed' => [],
];

$pdo = getDatabaseConnection();
$pdo->beginTransaction();

try {
    // Kunci baris pemilihan selama pembaruan
    $stmt = $pdo->prepare('SELECT * FROM elections WHERE id = ? AND created_by = ? FOR UPDATE');
    $stmt->execute([$electionId, $admin['id']]);
    $current = $stmt->fetch();
    if ($current === false) {
        throw new ElectionUpdateRejected('Pemilihan tidak ditemukan', 404);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $stmt->execute([$electionId]);
    $hasVotes = (int) $stmt->fetchColumn() > 0;

    $new     = $current;   // nilai akhir
    $changes = [];         // kolom => nilai baru
    $errors  = [];
    $isClosed = $current['status'] === 'closed';

    // ---- election_name ----
    if (array_key_exists('election_name', $input)) {
        $name = inputString($input, 'election_name');
        if (strlen($name) < 3 || strlen($name) > 150) {
            $errors['election_name'] = 'Nama pemilihan harus 3-150 karakter';
        } elseif ($name !== $current['election_name']) {
            $changes['election_name'] = $new['election_name'] = $name;
        }
    }

    // ---- description ----
    if (array_key_exists('description', $input)) {
        $description = inputString($input, 'description');
        if (strlen($description) > 2000) {
            $errors['description'] = 'Deskripsi maksimal 2000 karakter';
        } else {
            $value = $description !== '' ? $description : null;
            if ($value !== $current['description']) {
                $changes['description'] = $new['description'] = $value;
            }
        }
    }

    // ---- start_date / end_date ----
    foreach (['start_date', 'end_date'] as $field) {
        if (!array_key_exists($field, $input)) {
            continue;
        }
        $parsed = parseDateTime(inputString($input, $field));
        if ($parsed === null) {
            $errors[$field] = 'Format tanggal tidak valid';
        } elseif ($parsed !== $current[$field]) {
            $changes[$field] = $new[$field] = $parsed;
        }
    }
    if (isset($changes['start_date']) || isset($changes['end_date'])) {
        if ($hasVotes) {
            throw new ElectionUpdateRejected('Tanggal tidak bisa diubah karena sudah ada suara masuk', 409);
        }
        if (strtotime($new['end_date']) <= strtotime($new['start_date'])) {
            $errors['end_date'] = 'Tanggal berakhir harus setelah tanggal mulai';
        }
    }

    // ---- status ----
    if (array_key_exists('status', $input)) {
        $status = inputString($input, 'status');
        if (!in_array($status, ['draft', 'active', 'closed'], true)) {
            $errors['status'] = 'Status harus draft, active, atau closed';
        } elseif ($status !== $current['status']) {
            if (!in_array($status, $allowedTransitions[$current['status']], true)) {
                throw new ElectionUpdateRejected(
                    "Status tidak bisa diubah dari {$current['status']} ke $status", 409
                );
            }
            if ($status === 'active') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM candidates WHERE election_id = ?');
                $stmt->execute([$electionId]);
                if ((int) $stmt->fetchColumn() < 2) {
                    throw new ElectionUpdateRejected('Pemilihan butuh minimal 2 kandidat sebelum dibuka', 409);
                }
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM election_voters WHERE election_id = ?');
                $stmt->execute([$electionId]);
                if ((int) $stmt->fetchColumn() < 1) {
                    throw new ElectionUpdateRejected('Pemilihan butuh minimal 1 pemilih terdaftar sebelum dibuka', 409);
                }
                if (strtotime($new['end_date']) <= time()) {
                    throw new ElectionUpdateRejected('Tanggal berakhir sudah lewat; ubah tanggal terlebih dahulu', 409);
                }
                // Daftar pemilih terkunci mulai sekarang; simpan sidik jarinya
                $changes['voter_list_hash'] = voterListFingerprint($pdo, $electionId);
            }
            $changes['status'] = $new['status'] = $status;
        }
    }

    // ---- result_published ----
    if (array_key_exists('result_published', $input)) {
        $flag = $input['result_published'];
        if ($flag !== true && $flag !== false && $flag !== 0 && $flag !== 1) {
            $errors['result_published'] = 'Harus true atau false';
        } else {
            $publish = $flag === true || $flag === 1;
            $already = (int) $current['result_published'] === 1;
            if ($publish && !$already) {
                if (electionPhase($new) !== 'selesai') {
                    throw new ElectionUpdateRejected('Hasil baru bisa dipublikasikan setelah pemilihan selesai', 409);
                }
                $changes['result_published'] = $new['result_published'] = 1;
            } elseif (!$publish && $already) {
                throw new ElectionUpdateRejected('Publikasi hasil tidak bisa ditarik kembali', 409);
            }
        }
    }

    if ($errors !== []) {
        throw new ElectionUpdateRejected('Data pemilihan tidak valid', 422, $errors);
    }

    // Pemilihan closed hanya boleh mengubah result_published
    if ($isClosed && array_diff(array_keys($changes), ['result_published']) !== []) {
        throw new ElectionUpdateRejected('Pemilihan yang sudah ditutup tidak bisa diubah', 409);
    }

    if ($changes === []) {
        $pdo->commit();
        jsonSuccess('Tidak ada perubahan', ['id' => $electionId, 'changed' => []]);
    }

    // Nama kolom berasal dari daftar tetap di atas (bukan dari input pengguna)
    $set = implode(', ', array_map(static fn (string $col): string => "$col = ?", array_keys($changes)));
    $stmt = $pdo->prepare("UPDATE elections SET $set WHERE id = ?");
    $stmt->execute([...array_values($changes), $electionId]);

    $pdo->commit();
} catch (ElectionUpdateRejected $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonError($e->getMessage(), $e->httpStatus, $e->errors);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

writeAuditLog(
    $pdo, $admin['id'], 'election_update', 'election', $electionId,
    'Mengubah: ' . implode(', ', array_keys($changes))
);

jsonSuccess('Pemilihan berhasil diperbarui', [
    'id'      => $electionId,
    'changed' => array_keys($changes),
    'status'  => $new['status'],
    'phase'   => electionPhase($new),
]);
