<?php
/**
 * HashVote - backend/includes/auth.php
 *
 * Sesi, login, hak akses (role), token CSRF, dan pembatasan percobaan login.
 *
 * Pemakaian di endpoint yang butuh login:
 *   require_once __DIR__ . '/../../../includes/auth.php';
 *   $user = requireAuth('admin');            // hanya admin
 *   $user = requireAuth('pemilih');          // hanya pemilih
 *   $user = requireAuth(['admin','pemilih']);// keduanya
 *
 * requireAuth() sudah melakukan: mulai sesi aman, cek login, cek role,
 * dan (untuk metode POST/PUT/PATCH/DELETE) cek token CSRF.
 * Role selalu dibaca dari database, bukan dari data yang dikirim frontend.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/helpers.php';

registerApiErrorHandler();

// ---------------------------------------------------------------------
// Sesi
// ---------------------------------------------------------------------

/**
 * Memulai sesi dengan pengaturan cookie yang aman. Aman dipanggil berulang.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    ini_set('session.use_strict_mode', '1');   // tolak ID sesi buatan penyerang
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,          // hilang saat browser ditutup
        'path'     => '/',
        'secure'   => $https,     // kirim hanya lewat HTTPS jika situs memakai HTTPS
        'httponly' => true,       // tidak bisa dibaca JavaScript
        'samesite' => 'Lax',
    ]);

    session_start();

    // Sesi tidak aktif terlalu lama -> berakhir
    $last = $_SESSION['last_activity'] ?? null;
    if (is_int($last) && (time() - $last) > SESSION_LIFETIME) {
        clearSession();
        session_start();
    }
    if (isset($_SESSION['user_id'])) {
        $_SESSION['last_activity'] = time();
    }
}

/**
 * Menghapus seluruh data sesi dan cookie-nya.
 */
function clearSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

/**
 * Menandai pengguna sudah login. ID sesi diganti agar penyerang yang
 * sudah mengetahui ID sesi lama tidak bisa memakainya (session fixation).
 */
function loginUser(array $user): void
{
    startSecureSession();
    session_regenerate_id(true);

    $_SESSION['user_id']       = (int) $user['id'];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token']    = bin2hex(random_bytes(32));
}

function logoutUser(): void
{
    startSecureSession();
    clearSession();
}

// ---------------------------------------------------------------------
// Pengguna saat ini dan hak akses
// ---------------------------------------------------------------------

/**
 * Data pengguna yang sedang login (dari database), atau null.
 * Akun yang dinonaktifkan atau dihapus otomatis dianggap tidak login.
 *
 * @return array{id:int, full_name:string, username:string, email:string, role:string}|null
 */
function currentUser(): ?array
{
    startSecureSession();

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId)) {
        return null;
    }

    $stmt = getDatabaseConnection()->prepare(
        'SELECT id, full_name, username, email, role, is_active FROM users WHERE id = ?'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if ($user === false || (int) $user['is_active'] !== 1) {
        clearSession();
        return null;
    }

    return [
        'id'        => (int) $user['id'],
        'full_name' => $user['full_name'],
        'username'  => $user['username'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ];
}

/**
 * Mewajibkan login, role yang sesuai, dan token CSRF (untuk request
 * yang mengubah data). Mengembalikan data pengguna.
 *
 * @param string|string[] $roles
 */
function requireAuth(string|array $roles): array
{
    $user = currentUser();
    if ($user === null) {
        jsonError('Silakan login terlebih dahulu', 401);
    }

    if (!in_array($user['role'], (array) $roles, true)) {
        jsonError('Akses ditolak', 403);
    }

    requireCsrf();

    return $user;
}

// ---------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------

/**
 * Token CSRF milik sesi ini (dibuat jika belum ada). Frontend
 * mengirimnya kembali lewat header X-CSRF-Token pada setiap request
 * yang mengubah data.
 */
function getCsrfToken(): string
{
    startSecureSession();

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Memeriksa token CSRF untuk metode yang mengubah data
 * (POST, PUT, PATCH, DELETE). GET/HEAD/OPTIONS tidak diperiksa.
 */
function requireCsrf(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    startSecureSession();

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $sentToken    = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (!is_string($sessionToken) || $sessionToken === ''
        || !is_string($sentToken) || !hash_equals($sessionToken, $sentToken)) {
        jsonError('Token CSRF tidak valid', 403);
    }
}

// ---------------------------------------------------------------------
// Pembatasan percobaan login
// ---------------------------------------------------------------------

/**
 * True jika IP ini sudah terlalu sering gagal login dalam beberapa menit
 * terakhir (dihitung dari audit_logs, action 'login_failed').
 */
function isLoginThrottled(PDO $pdo, string $ip): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
          WHERE action = 'login_failed'
            AND ip_address = ?
            AND created_at >= (NOW() - INTERVAL " . (int) LOGIN_WINDOW_MINUTES . " MINUTE)"
    );
    $stmt->execute([$ip]);

    return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}
