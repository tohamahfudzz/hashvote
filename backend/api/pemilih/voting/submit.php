<?php
/**
 * HashVote - backend/api/pemilih/voting/submit.php
 *
 * POST -> pemilih memberikan satu suara.
 *         Header: Content-Type: application/json, X-CSRF-Token
 *         Body  : {"election_id": 1, "candidate_id": 3}
 *
 * Seluruh proses berada dalam SATU transaksi database. Jika salah satu
 * langkah gagal, semuanya dibatalkan (tidak ada suara tersimpan tanpa
 * has_voted, dan sebaliknya):
 *
 *   1. Kunci baris hak pilih (election_voters ... FOR UPDATE)
 *        - tidak ada      -> ditolak: pemilih tidak terdaftar (issue #1)
 *        - has_voted = 1  -> ditolak: sudah memilih
 *   2. Periksa pemilihan sedang berlangsung (status + waktu)
 *   3. Periksa kandidat benar-benar milik pemilihan itu
 *   4. INSERT ke votes            (TANPA user_id)
 *   5. appendVoteToChain()        (SHA-256 + hash chaining)
 *   6. UPDATE has_voted = 1
 *   7. COMMIT
 *
 * Kerahasiaan pilihan:
 *   - Suara yang berhasil TIDAK ditulis ke audit_logs bersama user_id.
 *     Jika ditulis, urutan waktu catatan audit dapat dicocokkan dengan
 *     urutan rantai hash sehingga pilihan seseorang terbuka.
 *   - Respons tidak berisi bukti/hash suara, agar pemilih tidak bisa
 *     membuktikan pilihannya kepada pihak lain (mencegah jual-beli suara).
 *   - Hanya percobaan yang DITOLAK yang dicatat (tidak ada suara dibuat).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';
require_once __DIR__ . '/../../../security/hash_chain.php';

const VOTE_MAX_ATTEMPTS = 3; // percobaan ulang jika terjadi deadlock

/**
 * Penolakan karena aturan bisnis (bukan error sistem).
 */
final class VoteRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus, public readonly string $reason)
    {
        parent::__construct($message);
    }
}

requireMethod('POST');
$user = requireAuth('pemilih');

$input       = getJsonInput();
$electionId  = toPositiveInt($input['election_id'] ?? null);
$candidateId = toPositiveInt($input['candidate_id'] ?? null);

$errors = [];
if ($electionId === null) {
    $errors['election_id'] = 'ID pemilihan tidak valid';
}
if ($candidateId === null) {
    $errors['candidate_id'] = 'ID kandidat tidak valid';
}
if ($errors !== []) {
    jsonError('Data suara tidak valid', 422, $errors);
}

$pdo = getDatabaseConnection();

/**
 * Menyimpan suara di dalam satu transaksi.
 *
 * @throws VoteRejected jika ditolak aturan bisnis
 */
function castVote(PDO $pdo, int $userId, int $electionId, int $candidateId): void
{
    $pdo->beginTransaction();

    try {
        // 1. Kunci baris hak pilih milik pemilih ini
        $stmt = $pdo->prepare(
            'SELECT id, has_voted
               FROM election_voters
              WHERE election_id = ? AND user_id = ?
              FOR UPDATE'
        );
        $stmt->execute([$electionId, $userId]);
        $voter = $stmt->fetch();

        if ($voter === false) {
            throw new VoteRejected('Anda tidak terdaftar sebagai pemilih pada pemilihan ini', 403, 'not_eligible');
        }
        if ((int) $voter['has_voted'] === 1) {
            throw new VoteRejected('Anda sudah memberikan suara pada pemilihan ini', 409, 'already_voted');
        }

        // 2. Pemilihan harus sedang berlangsung
        $stmt = $pdo->prepare('SELECT status, start_date, end_date FROM elections WHERE id = ?');
        $stmt->execute([$electionId]);
        $election = $stmt->fetch();

        if ($election === false) {
            throw new VoteRejected('Anda tidak terdaftar sebagai pemilih pada pemilihan ini', 403, 'not_eligible');
        }

        $phase = electionPhase($election);
        if ($phase !== 'berlangsung') {
            $messages = [
                'draft'         => 'Pemilihan belum dibuka',
                'belum_dimulai' => 'Pemilihan belum dimulai',
                'selesai'       => 'Pemilihan sudah berakhir',
            ];
            throw new VoteRejected($messages[$phase] ?? 'Pemilihan tidak sedang berlangsung', 403, 'election_' . $phase);
        }

        // 3. Kandidat harus milik pemilihan ini (jangan percaya ID dari frontend)
        $stmt = $pdo->prepare('SELECT id FROM candidates WHERE id = ? AND election_id = ?');
        $stmt->execute([$candidateId, $electionId]);
        if ($stmt->fetch() === false) {
            throw new VoteRejected('Kandidat tidak ditemukan pada pemilihan ini', 422, 'invalid_candidate');
        }

        // 4. Simpan suara - perhatikan: TIDAK ada user_id
       // Nonce acak (hanya di server) agar hash suara tidak bisa ditebak ke kandidat
        $nonce = bin2hex(random_bytes(32));
        $stmt  = $pdo->prepare('INSERT INTO votes (election_id, candidate_id, nonce) VALUES (?, ?, ?)');
        $stmt->execute([$electionId, $candidateId, $nonce]);
        $voteId = (int) $pdo->lastInsertId();

        // 5. SHA-256 + hash chaining
        appendVoteToChain($pdo, $voteId, $electionId, $candidateId, $nonce);

        // 6. Hak suara terpakai
        $stmt = $pdo->prepare('UPDATE election_voters SET has_voted = 1 WHERE id = ?');
        $stmt->execute([(int) $voter['id']]);

        // 7. Selesai
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// Ulangi jika database mendeteksi deadlock (SQLSTATE 40001)
for ($attempt = 1; ; $attempt++) {
    try {
        castVote($pdo, $user['id'], $electionId, $candidateId);
        break;
    } catch (VoteRejected $e) {
        // Tidak ada suara yang dibuat, aman dicatat bersama user_id
        writeAuditLog($pdo, $user['id'], 'vote_rejected', 'election', $electionId, $e->reason);
        jsonError($e->getMessage(), $e->httpStatus);
    } catch (PDOException $e) {
        $deadlock = ($e->errorInfo[0] ?? '') === '40001';
        if ($deadlock && $attempt < VOTE_MAX_ATTEMPTS) {
            usleep(random_int(20000, 120000));
            continue;
        }
        throw $e; // ditangani registerApiErrorHandler() -> 500 umum
    }
}

jsonSuccess('Suara Anda berhasil disimpan', [
    'election_id' => $electionId,
    'has_voted'   => true,
], 201);
