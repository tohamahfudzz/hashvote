<?php
/**
 * HashVote - database/runner.php
 *
 * Menjalankan file SQL di database/migrations/ yang BELUM tercatat di tabel
 * `migrations`, berurutan menurut nomor file.
 *
 * Pemakaian (dari folder proyek, hanya lewat terminal):
 *   php database/runner.php            jalankan migrasi yang belum dijalankan
 *   php database/runner.php status     tampilkan status tiap file
 *
 * Aturan file migrasi:
 *   - Nama: NNN_deskripsi_singkat.sql (huruf kecil, angka, garis bawah), mis.
 *     001_buat_tabel_migrations.sql
 *   - Satu file = satu perubahan kecil. Di MySQL perintah CREATE/ALTER langsung
 *     tersimpan dan tidak bisa di-rollback, jadi file yang gagal di tengah bisa
 *     meninggalkan perubahan setengah jalan.
 *   - Jangan mengubah file yang sudah dijalankan; buat file baru. Runner
 *     menolak berjalan jika checksum file lama berubah.
 *   - Konfigurasi koneksi sama dengan aplikasi (backend/config/database.php).
 *   - Urutan instalasi baru: schema.sql, seed.sql (opsional), lalu runner ini.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Runner migrasi hanya bisa dijalankan dari terminal.\n");
}

require_once __DIR__ . '/../backend/config/database.php';

const MIGRATIONS_DIR   = __DIR__ . '/migrations';
const MIGRATIONS_TABLE = 'migrations';
const MIGRATIONS_LOCK  = 'hashvote_migrations';

/**
 * Koneksi khusus runner (tanpa singleton aplikasi).
 */
function runnerConnect(): PDO
{
    $c   = getDatabaseConfig();
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $c['host'], $c['port'], $c['name'], DB_CHARSET);

    return new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/**
 * Daftar file migrasi: [nama_file => path], terurut menurut nomor.
 */
function listMigrationFiles(): array
{
    $files   = [];
    $numbers = [];

    foreach (glob(MIGRATIONS_DIR . '/*.sql') ?: [] as $path) {
        $name = basename($path);
        if (!preg_match('/^(\d{3,})_[a-z0-9_]+\.sql$/', $name, $m)) {
            throw new RuntimeException("Nama file migrasi tidak valid: $name (format: 001_deskripsi.sql)");
        }
        $number = (int) $m[1];
        if (isset($numbers[$number])) {
            throw new RuntimeException("Nomor migrasi kembar $m[1]: {$numbers[$number]} dan $name");
        }
        $numbers[$number] = $name;
        $files[$number]   = $path;
    }

    ksort($files);

    $result = [];
    foreach ($files as $path) {
        $result[basename($path)] = $path;
    }

    return $result;
}

/**
 * Migrasi yang sudah tercatat: [nama_file => checksum].
 */
function appliedMigrations(PDO $pdo): array
{
    $exists = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $exists->execute([MIGRATIONS_TABLE]);
    if ((int) $exists->fetchColumn() === 0) {
        return [];
    }

    $applied = [];
    foreach ($pdo->query('SELECT filename, checksum FROM ' . MIGRATIONS_TABLE . ' ORDER BY filename') as $row) {
        $applied[$row['filename']] = $row['checksum'];
    }

    return $applied;
}

/**
 * Memecah isi file SQL menjadi pernyataan satu per satu.
 * Mengabaikan komentar (--, #, /* *\/), menghormati teks dalam kutip, dan
 * mendukung baris "DELIMITER xx" (untuk trigger/prosedur).
 *
 * @return string[]
 */
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer     = '';
    $delimiter  = ';';
    $len        = strlen($sql);
    $i          = 0;

    while ($i < $len) {
        $ch = $sql[$i];

        // Perintah DELIMITER hanya dikenali di antara dua pernyataan.
        if (trim($buffer) === '' && strncasecmp(substr($sql, $i, 10), 'DELIMITER ', 10) === 0) {
            $eol = strpos($sql, "\n", $i);
            $eol = $eol === false ? $len : $eol;
            $delimiter = trim(substr($sql, $i + 10, $eol - $i - 10));
            if ($delimiter === '') {
                throw new RuntimeException('Perintah DELIMITER tanpa nilai');
            }
            $i = $eol + 1;
            continue;
        }

        // Komentar satu baris: "-- " atau "#"
        if (
            $ch === '#'
            || ($ch === '-' && ($sql[$i + 1] ?? '') === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2])))
        ) {
            $eol = strpos($sql, "\n", $i);
            $i   = $eol === false ? $len : $eol;
            continue;
        }

        // Komentar blok
        if ($ch === '/' && ($sql[$i + 1] ?? '') === '*') {
            $end     = strpos($sql, '*/', $i + 2);
            $i       = $end === false ? $len : $end + 2;
            $buffer .= ' ';
            continue;
        }

        // Teks dalam kutip: ' " `
        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $quote   = $ch;
            $buffer .= $ch;
            $i++;
            $closed  = false;
            while ($i < $len) {
                $c = $sql[$i];
                if ($c === '\\' && $quote !== '`') {
                    $buffer .= $c . ($sql[$i + 1] ?? '');
                    $i += 2;
                    continue;
                }
                $buffer .= $c;
                $i++;
                if ($c === $quote) {
                    if (($sql[$i] ?? '') === $quote) {   // kutip ganda = kutip literal
                        $buffer .= $quote;
                        $i++;
                        continue;
                    }
                    $closed = true;
                    break;
                }
            }
            if (!$closed) {
                throw new RuntimeException('Tanda kutip tidak ditutup pada file SQL');
            }
            continue;
        }

        // Akhir pernyataan
        if (substr($sql, $i, strlen($delimiter)) === $delimiter) {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
            $i += strlen($delimiter);
            continue;
        }

        $buffer .= $ch;
        $i++;
    }

    $stmt = trim($buffer);
    if ($stmt !== '') {
        $statements[] = $stmt;
    }

    return $statements;
}

/**
 * Menjalankan satu file migrasi lalu mencatatnya. Dicatat HANYA jika semua
 * pernyataan berhasil.
 */
function runMigration(PDO $pdo, string $name, string $path): int
{
    $content    = (string) file_get_contents($path);
    $statements = splitSqlStatements($content);
    if ($statements === []) {
        throw new RuntimeException("$name: file tidak berisi pernyataan SQL");
    }

    $start = microtime(true);
    foreach ($statements as $n => $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            throw new RuntimeException(sprintf('%s: pernyataan ke-%d gagal: %s', $name, $n + 1, $e->getMessage()), 0, $e);
        }
    }
    $ms = (int) round((microtime(true) - $start) * 1000);

    $pdo->prepare('INSERT INTO ' . MIGRATIONS_TABLE . ' (filename, checksum, execution_ms) VALUES (?, ?, ?)')
        ->execute([$name, hash('sha256', $content), $ms]);

    return $ms;
}

/**
 * Perintah "status".
 */
function commandStatus(PDO $pdo, array $files, array $applied): int
{
    foreach ($files as $name => $path) {
        if (!isset($applied[$name])) {
            $label = 'BELUM';
        } elseif (!hash_equals($applied[$name], hash_file('sha256', $path))) {
            $label = 'BERUBAH';
        } else {
            $label = 'SUDAH';
        }
        printf("  [%-7s] %s\n", $label, $name);
    }
    foreach (array_diff_key($applied, $files) as $name => $_) {
        printf("  [%-7s] %s\n", 'HILANG', $name);
    }

    return 0;
}

/**
 * Perintah default: jalankan yang belum dijalankan.
 */
function commandMigrate(PDO $pdo, array $files, array $applied): int
{
    // 1. File yang sudah dijalankan tidak boleh berubah.
    $changed = [];
    foreach ($applied as $name => $checksum) {
        if (isset($files[$name]) && !hash_equals($checksum, hash_file('sha256', $files[$name]))) {
            $changed[] = $name;
        }
    }
    if ($changed !== []) {
        fwrite(STDERR, "DIBATALKAN: file migrasi yang sudah dijalankan telah diubah:\n");
        foreach ($changed as $name) {
            fwrite(STDERR, "  - $name\n");
        }
        fwrite(STDERR, "Kembalikan isinya, lalu buat file migrasi baru untuk perubahan berikutnya.\n");
        return 1;
    }

    foreach (array_diff_key($applied, $files) as $name => $_) {
        fwrite(STDERR, "Peringatan: $name tercatat sudah dijalankan tetapi filenya tidak ada.\n");
    }

    $pending = array_diff_key($files, $applied);
    if ($pending === []) {
        echo "Database sudah terbaru. Tidak ada migrasi yang perlu dijalankan.\n";
        return 0;
    }

    // 2. Cegah dua proses migrasi berjalan bersamaan.
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([MIGRATIONS_LOCK]);
    if ((int) $lock->fetchColumn() !== 1) {
        fwrite(STDERR, "DIBATALKAN: proses migrasi lain sedang berjalan.\n");
        return 1;
    }

    try {
        // Setelah mengunci, baca ulang catatan (proses lain mungkin baru selesai).
        $applied = appliedMigrations($pdo);
        $pending = array_diff_key($files, $applied);

        $highest = $applied === [] ? '' : max(array_keys($applied));
        foreach ($pending as $name => $path) {
            if ($highest !== '' && strcmp($name, $highest) < 0) {
                fwrite(STDERR, "Peringatan: $name bernomor lebih kecil dari migrasi yang sudah dijalankan.\n");
            }
        }

        foreach ($pending as $name => $path) {
            echo "Menjalankan $name ... ";
            $ms = runMigration($pdo, $name, $path);
            echo "selesai ({$ms} ms)\n";
        }
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([MIGRATIONS_LOCK]);
    }

    echo count($pending) . " migrasi berhasil dijalankan.\n";
    return 0;
}

// ---------------------------------------------------------------------------

$command = $argv[1] ?? 'migrate';
if (!in_array($command, ['migrate', 'status'], true)) {
    fwrite(STDERR, "Perintah tidak dikenal: $command\nGunakan: php database/runner.php [migrate|status]\n");
    exit(2);
}

try {
    $files   = listMigrationFiles();
    $pdo     = runnerConnect();
    $applied = appliedMigrations($pdo);

    exit($command === 'status'
        ? commandStatus($pdo, $files, $applied)
        : commandMigrate($pdo, $files, $applied));
} catch (Throwable $e) {
    fwrite(STDERR, "GAGAL: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Migrasi dihentikan; file yang gagal tidak dicatat. Periksa kondisi tabel sebelum mencoba lagi.\n");
    exit(1);
}
