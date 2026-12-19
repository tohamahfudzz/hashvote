<?php
/**
 * HashVote - backend/security/hash_chain.php
 *
 * Hash chaining untuk catatan suara. Setiap suara punya:
 *   sequence_no, payload, previous_hash, record_hash
 *   record_hash = SHA256(payload + previous_hash)
 * Suara pertama memakai previous_hash = GENESIS_HASH.
 *
 * Payload TIDAK berisi identitas pemilih, hanya:
 *   vote_id, election_id, candidate_id, sequence
 *
 * Fungsi utama:
 *   appendVoteToChain()  -> dipanggil submit.php di dalam transaksi
 *   verifyVoteChain()    -> dipanggil admin/audit/verify.php
 *   createChainHead()    -> dipanggil admin/pemilihan/create.php
 *
 * Catatan keamanan: rantai hash hanya MENDETEKSI perubahan. Orang yang
 * bisa mengubah seluruh database dan menghitung ulang semua hash tetap
 * bisa membuat rantai baru. Simpan hash akhir di tempat terpisah
 * (misalnya dicatat/dicetak) untuk pembanding.
 */

declare(strict_types=1);

require_once __DIR__ . '/hash.php';

/**
 * Membuat payload suara dalam format JSON yang konsisten.
 */
function buildVotePayload(int $voteId, int $electionId, int $candidateId, int $sequence, ?string $nonce = null): string
{
    $data = [
        'vote_id'      => $voteId,
        'election_id'  => $electionId,
        'candidate_id' => $candidateId,
        'sequence'     => $sequence,
    ];

    // Nonce acak per suara: tanpa ini isi payload hanya punya sedikit kemungkinan
    // sehingga pilihan bisa ditebak dari record_hash. Suara lama (nonce NULL)
    // tetap diverifikasi dengan format lama.
    if ($nonce !== null) {
        $data['nonce'] = $nonce;
    }

    return canonicalJson($data);
}
/**
 * Menghitung hash catatan: SHA256(payload + previous_hash).
 */
function computeRecordHash(string $payload, string $previousHash): string
{
    return sha256($payload . $previousHash);
}

/**
 * Membuat kepala rantai (sequence 0, hash awal GENESIS) untuk sebuah
 * pemilihan. Aman dipanggil berulang (tidak menimpa yang sudah ada).
 */
function createChainHead(PDO $pdo, int $electionId): void
{
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO election_audit_heads (election_id, last_sequence, last_hash)
         VALUES (?, 0, ?)'
    );
    $stmt->execute([$electionId, GENESIS_HASH]);
}

/**
 * Menambahkan satu suara ke rantai hash.
 *
 * WAJIB dipanggil di dalam transaksi (beginTransaction) yang sama dengan
 * INSERT ke tabel votes dan update has_voted. Kepala rantai dikunci
 * (FOR UPDATE) sehingga dua suara bersamaan tidak mendapat sequence sama.
 *
 * Jika database tetap melaporkan deadlock (SQLSTATE 40001), pemanggil
 * (submit.php) sebaiknya rollback lalu mengulang transaksi 1-2 kali.
 *
 * @return array{sequence_no:int, previous_hash:string, record_hash:string}
 */
function appendVoteToChain(PDO $pdo, int $voteId, int $electionId, int $candidateId, ?string $nonce = null): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('appendVoteToChain harus dipanggil di dalam transaksi');
    }

    // Langsung kunci (FOR UPDATE). Jangan memanggil INSERT IGNORE lebih dulu:
    // pada baris yang sudah ada, INSERT IGNORE memasang kunci bersama sehingga
    // suara yang masuk bersamaan saling menunggu (deadlock).
    $stmt = $pdo->prepare(
        'SELECT last_sequence, last_hash
           FROM election_audit_heads
          WHERE election_id = ?
          FOR UPDATE'
    );
    $stmt->execute([$electionId]);
    $head = $stmt->fetch();

    if ($head === false) {
        // Jaga-jaga: kepala rantai belum dibuat (seharusnya dibuat saat
        // pemilihan dibuat). Buat, lalu kunci ulang.
        createChainHead($pdo, $electionId);
        $stmt->execute([$electionId]);
        $head = $stmt->fetch();
    }

    if ($head === false) {
        throw new RuntimeException('Kepala rantai hash tidak ditemukan');
    }

    $sequence     = (int) $head['last_sequence'] + 1;
    $previousHash = (string) $head['last_hash'];
    $payload      = buildVotePayload($voteId, $electionId, $candidateId, $sequence, $nonce);
    $recordHash   = computeRecordHash($payload, $previousHash);

    $insert = $pdo->prepare(
        'INSERT INTO vote_hash_chain
            (election_id, vote_id, sequence_no, payload, previous_hash, record_hash)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([$electionId, $voteId, $sequence, $payload, $previousHash, $recordHash]);

    $update = $pdo->prepare(
        'UPDATE election_audit_heads
            SET last_sequence = ?, last_hash = ?
          WHERE election_id = ?'
    );
    $update->execute([$sequence, $recordHash, $electionId]);

    return [
        'sequence_no'   => $sequence,
        'previous_hash' => $previousHash,
        'record_hash'   => $recordHash,
    ];
}

/**
 * Memeriksa seluruh rantai hash sebuah pemilihan.
 *
 * Yang diperiksa:
 *  1. Nomor urut berurutan 1, 2, 3, ... tanpa lubang
 *  2. previous_hash sama dengan hash catatan sebelumnya (awal = GENESIS)
 *  3. record_hash dihitung ulang dari payload, harus sama
 *  4. Isi payload cocok dengan baris di tabel votes
 *  5. Kepala rantai (election_audit_heads) cocok dengan catatan terakhir
 *  6. Jumlah suara di tabel votes sama dengan jumlah catatan rantai
 *
 * @return array{valid:bool, status:string, total_records:int,
 *               last_sequence:int, last_hash:string, errors:array}
 */
function verifyVoteChain(PDO $pdo, int $electionId): array
{
    $errors = [];

    $stmt = $pdo->prepare(
        'SELECT c.sequence_no, c.vote_id, c.payload, c.previous_hash, c.record_hash,
        v.election_id AS vote_election_id, v.candidate_id AS vote_candidate_id,
        v.nonce AS vote_nonce
   FROM vote_hash_chain c
           LEFT JOIN votes v ON v.id = c.vote_id
          WHERE c.election_id = ?
          ORDER BY c.sequence_no ASC'
    );
    $stmt->execute([$electionId]);

    $expectedSequence = 1;
    $previousHash     = GENESIS_HASH;
    $total            = 0;
    $lastSequence     = 0;

    foreach ($stmt as $row) {
        $total++;
        $sequence = (int) $row['sequence_no'];
        $lastSequence = $sequence;

        // 1. urutan
        if ($sequence !== $expectedSequence) {
            $errors[] = chainError($sequence, "Urutan tidak berurutan (seharusnya $expectedSequence)");
        }
        $expectedSequence = $sequence + 1;

        // 2. hubungan dengan catatan sebelumnya
        if (!hashEquals($previousHash, (string) $row['previous_hash'])) {
            $errors[] = chainError($sequence, 'previous_hash tidak sama dengan hash catatan sebelumnya');
        }

        // 3. hitung ulang hash
        $recalculated = computeRecordHash((string) $row['payload'], (string) $row['previous_hash']);
        if (!hashEquals($recalculated, (string) $row['record_hash'])) {
            $errors[] = chainError($sequence, 'record_hash tidak cocok dengan hasil hitung ulang (catatan diubah)');
        }

        // 4. payload vs tabel votes
        if ($row['vote_election_id'] === null) {
            $errors[] = chainError($sequence, 'Suara pada tabel votes tidak ditemukan');
        } else {
            $payload = json_decode((string) $row['payload'], true);
            if (!is_array($payload)) {
                $errors[] = chainError($sequence, 'Payload bukan JSON yang valid');
            } elseif (
                (int) ($payload['vote_id'] ?? -1)      !== (int) $row['vote_id']
                || (int) ($payload['election_id'] ?? -1)  !== (int) $row['vote_election_id']
                || (int) ($payload['candidate_id'] ?? -1) !== (int) $row['vote_candidate_id']
                || (int) ($payload['sequence'] ?? -1)     !== $sequence
                || ($payload['nonce'] ?? null)            !== $row['vote_nonce']
            ) {
                $errors[] = chainError($sequence, 'Isi payload tidak sama dengan data suara (suara diubah)');
            }
        }

        $previousHash = (string) $row['record_hash'];
    }

    // 5. kepala rantai
    $headStmt = $pdo->prepare(
        'SELECT last_sequence, last_hash FROM election_audit_heads WHERE election_id = ?'
    );
    $headStmt->execute([$electionId]);
    $head = $headStmt->fetch();

    if ($head === false) {
        $errors[] = chainError(0, 'Kepala rantai (election_audit_heads) tidak ditemukan');
    } else {
        if ((int) $head['last_sequence'] !== $lastSequence) {
            $errors[] = chainError(0, 'last_sequence pada kepala rantai tidak sama dengan catatan terakhir');
        }
        if (!hashEquals($previousHash, (string) $head['last_hash'])) {
            $errors[] = chainError(0, 'last_hash pada kepala rantai tidak sama dengan hash catatan terakhir');
        }
    }

    // 6. jumlah suara vs jumlah catatan rantai
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $countStmt->execute([$electionId]);
    $voteCount = (int) $countStmt->fetchColumn();
    if ($voteCount !== $total) {
        $errors[] = chainError(0, "Jumlah suara ($voteCount) tidak sama dengan jumlah catatan rantai ($total)");
    }

    $valid = count($errors) === 0;

    return [
        'valid'         => $valid,
        'status'        => $valid ? 'VALID' : 'INVALID',
        'total_records' => $total,
        'last_sequence' => $lastSequence,
        'last_hash'     => $previousHash,
        'errors'        => $errors,
    ];
}

/**
 * Bentuk satu temuan kesalahan (sequence 0 = masalah tingkat rantai).
 */
function chainError(int $sequence, string $message): array
{
    return ['sequence_no' => $sequence, 'message' => $message];
}
