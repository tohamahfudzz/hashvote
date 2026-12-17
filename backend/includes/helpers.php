<?php
/**
 * HashVote - backend/includes/helpers.php
 *
 * Fungsi bantu yang dipakai banyak endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

/**
 * Alamat IP klien. Hanya memakai REMOTE_ADDR; header seperti
 * X-Forwarded-For dapat dipalsukan klien sehingga tidak dipercaya.
 */
function clientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/**
 * Menulis catatan ke tabel audit_logs. Kegagalan menulis log tidak
 * boleh menggagalkan proses utama, jadi error hanya dicatat ke error log.
 */
function writeAuditLog(
    PDO $pdo,
    ?int $userId,
    string $action,
    ?string $entityType = null,
    ?int $entityId = null,
    ?string $description = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $action,
            $entityType,
            $entityId,
            $description !== null ? substr($description, 0, 255) : null,
            clientIp(),
        ]);
    } catch (Throwable $e) {
        error_log('[HashVote] Gagal menulis audit_logs: ' . $e->getMessage());
    }
}

/**
 * Tahap sebuah pemilihan saat ini:
 *   'draft'          : belum dipublikasikan admin (status draft)
 *   'belum_dimulai'  : status active, tetapi waktu mulai belum tiba
 *   'berlangsung'    : status active dan sedang di antara start_date dan end_date
 *   'selesai'        : status closed, atau waktu berakhir sudah lewat
 *
 * @param array $election baris tabel elections (status, start_date, end_date)
 */
function electionPhase(array $election, ?int $now = null): string
{
    $now    = $now ?? time();
    $status = $election['status'] ?? '';

    if ($status === 'draft') {
        return 'draft';
    }
    if ($status === 'closed') {
        return 'selesai';
    }

    $start = strtotime((string) ($election['start_date'] ?? ''));
    $end   = strtotime((string) ($election['end_date'] ?? ''));
    if ($status !== 'active' || $start === false || $end === false) {
        return 'selesai'; // data tidak wajar -> jangan izinkan voting
    }

    if ($now < $start) {
        return 'belum_dimulai';
    }
    if ($now > $end) {
        return 'selesai';
    }

    return 'berlangsung';
}

/**
 * True jika pemilihan sedang dibuka untuk voting.
 */
function isElectionOpen(array $election, ?int $now = null): bool
{
    return electionPhase($election, $now) === 'berlangsung';
}

/**
 * Mengunci baris pemilihan (SELECT ... FOR UPDATE) lalu mengembalikannya,
 * atau null jika tidak ada. Panggil di dalam transaksi. Dengan kunci ini
 * perubahan kandidat/pemilih tidak bisa berlomba dengan pembukaan
 * pemilihan atau suara yang sedang masuk.
 */
function lockElection(PDO $pdo, int $electionId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, election_name, status, start_date, end_date
           FROM elections WHERE id = ? FOR UPDATE'
    );
    $stmt->execute([$electionId]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * True jika pemilihan sudah memiliki sedikitnya satu suara.
 */
function electionHasVotes(PDO $pdo, int $electionId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM votes WHERE election_id = ? LIMIT 1');
    $stmt->execute([$electionId]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Kandidat hanya boleh ditambah/diubah/dihapus selama pemilihan belum
 * dimulai (draft atau belum_dimulai) dan belum ada suara masuk.
 */
function candidatesEditable(PDO $pdo, array $election): bool
{
    return in_array(electionPhase($election), ['draft', 'belum_dimulai'], true)
        && !electionHasVotes($pdo, (int) $election['id']);
}

/**
 * Menghitung perolehan suara sebuah pemilihan dan tingkat partisipasi.
 * Dipakai admin/hasil/list.php dan pemilih/hasil/list.php. Pemanggil
 * bertanggung jawab memeriksa hak akses dan status publikasi lebih dulu.
 *
 * votes_match_voted = true jika jumlah suara di tabel votes sama dengan
 * jumlah pemilih yang ditandai has_voted (pemeriksaan silang integritas).
 */
function getElectionTally(PDO $pdo, int $electionId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.candidate_number, c.candidate_name, COUNT(v.id) AS total_votes
           FROM candidates c
           LEFT JOIN votes v ON v.candidate_id = c.id AND v.election_id = c.election_id
          WHERE c.election_id = ?
          GROUP BY c.id, c.candidate_number, c.candidate_name
          ORDER BY c.candidate_number ASC'
    );
    $stmt->execute([$electionId]);
    $rows = $stmt->fetchAll();

    $totalVotes = 0;
    $maxVotes   = 0;
    foreach ($rows as $row) {
        $count = (int) $row['total_votes'];
        $totalVotes += $count;
        $maxVotes = max($maxVotes, $count);
    }

    $candidates = [];
    $leaders    = [];
    foreach ($rows as $row) {
        $count = (int) $row['total_votes'];
        $candidates[] = [
            'id'               => (int) $row['id'],
            'candidate_number' => (int) $row['candidate_number'],
            'candidate_name'   => $row['candidate_name'],
            'total_votes'      => $count,
            'percentage'       => $totalVotes > 0 ? round($count * 100 / $totalVotes, 2) : 0.0,
        ];
        if ($maxVotes > 0 && $count === $maxVotes) {
            $leaders[] = (int) $row['id'];
        }
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS voter_count, COALESCE(SUM(has_voted), 0) AS voted_count
           FROM election_voters WHERE election_id = ?'
    );
    $stmt->execute([$electionId]);
    $voters = $stmt->fetch();
    $voterCount = (int) $voters['voter_count'];
    $votedCount = (int) $voters['voted_count'];

    return [
        'candidates'            => $candidates,
        'total_votes'           => $totalVotes,
        'leaders'               => $leaders,
        'is_tie'                => count($leaders) > 1,
        'voter_count'           => $voterCount,
        'voted_count'           => $votedCount,
        'participation_percent' => $voterCount > 0 ? round($votedCount * 100 / $voterCount, 2) : 0.0,
        'votes_match_voted'     => $totalVotes === $votedCount,
    ];
}

/**
 * Membaca parameter query string berupa bilangan bulat positif
 * (contoh: ?election_id=3). Mengembalikan null jika tidak valid.
 */
function queryInt(string $key): ?int
{
    $value = $_GET[$key] ?? null;
    if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) {
        return null;
    }

    return (int) $value;
}
