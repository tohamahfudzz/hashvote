<?php
/**
 * HashVote - backend/api/pemilih/pemilihan/voters.php
 *
 * GET ?election_id=1 -> daftar pemilih (DPT) sebuah pemilihan, agar sesama
 * pemilih dapat memeriksa apakah ada akun yang tidak seharusnya terdaftar.
 *
 * Aturan:
 *  - Hanya pemilih yang terdaftar pada pemilihan itu yang boleh melihat.
 *    Selain itu, dan untuk pemilihan yang masih draft, dijawab 404.
 *  - Yang ditampilkan: nama lengkap dan username_unik (tanpa email).
 *    Status "sudah memilih" tidak pernah ditampilkan.
 *  - fingerprint = SHA-256 dari "election_id=<id>" + baris baru + username
 *    terurut A-Z dipisah baris baru. Semua pemilih dan admin melihat nilai
 *    yang sama; locked_hash adalah nilai saat pemilihan diaktifkan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/validation.php';

requireMethod('GET');
$user = requireAuth('pemilih');

$electionId = queryInt('election_id');
if ($electionId === null) {
    jsonError('ID pemilihan tidak valid', 422, ['election_id' => 'Wajib diisi (bilangan bulat positif)']);
}

$pdo = getDatabaseConnection();

$stmt = $pdo->prepare(
    'SELECT e.id, e.election_name, e.status, e.start_date, e.end_date, e.voter_list_hash
       FROM elections e
       JOIN election_voters ev ON ev.election_id = e.id AND ev.user_id = ?
      WHERE e.id = ?'
);
$stmt->execute([$user['id'], $electionId]);
$election = $stmt->fetch();

if ($election === false || electionPhase($election) === 'draft') {
    jsonError('Pemilihan tidak ditemukan', 404);
}

$stmt = $pdo->prepare(
    'SELECT u.full_name, u.username_unik
       FROM election_voters ev
       JOIN users u ON u.id = ev.user_id
      WHERE ev.election_id = ?
      ORDER BY u.username_unik ASC'
);
$stmt->execute([$electionId]);
$voters = array_map(static fn (array $r): array => [
    'full_name'     => $r['full_name'],
    'username_unik' => $r['username_unik'],
], $stmt->fetchAll());

$fingerprint = voterListFingerprint($pdo, $electionId);

jsonSuccess('Daftar pemilih', [
    'election' => [
        'id'            => (int) $election['id'],
        'election_name' => $election['election_name'],
        'phase'         => electionPhase($election),
    ],
    'total'       => count($voters),
    'fingerprint' => $fingerprint,
    'locked_hash' => $election['voter_list_hash'],
    'intact'      => voterListIntact($election['voter_list_hash'], $fingerprint),
    'voters'      => $voters,
]);