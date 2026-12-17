<?php
/**
 * HashVote - backend/includes/response.php
 *
 * Semua endpoint membalas dengan JSON berbentuk:
 *   {"success": true,  "message": "...", "data": ...}
 *   {"success": false, "message": "...", "errors": {...}}   (errors opsional)
 *
 * Fungsi di sini mengakhiri eksekusi (exit) setelah mengirim respons.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

/**
 * Mengirim respons JSON lalu menghentikan skrip.
 */
function sendJson(array $payload, int $status = 200): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Respons berhasil.
 */
function jsonSuccess(string $message, mixed $data = [], int $status = 200): never
{
    sendJson([
        'success' => true,
        'message' => $message,
        'data'    => $data,
    ], $status);
}

/**
 * Respons gagal. $errors berisi rincian per kolom (opsional),
 * contoh: ['email' => 'Format email tidak valid'].
 */
function jsonError(string $message, int $status = 400, array $errors = []): never
{
    $payload = [
        'success' => false,
        'message' => $message,
    ];

    if ($errors !== []) {
        $payload['errors'] = $errors;
    }

    sendJson($payload, $status);
}

/**
 * Memastikan metode HTTP sesuai. Jika tidak: 405.
 *
 * @param string|string[] $allowed contoh: 'POST' atau ['GET', 'POST']
 */
function requireMethod(string|array $allowed): void
{
    $allowed = (array) $allowed;
    $method  = $_SERVER['REQUEST_METHOD'] ?? '';

    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        jsonError('Metode tidak diizinkan', 405);
    }
}

/**
 * Menangkap semua error yang tidak tertangani supaya pengguna hanya
 * melihat pesan umum (detail masuk error log server). Panggil sekali
 * di awal setiap endpoint, atau cukup lewat auth.php yang
 * memanggilnya otomatis.
 */
function registerApiErrorHandler(): void
{
    static $registered = false;
    if ($registered) {
        return;
    }
    $registered = true;

    ini_set('display_errors', '0'); // jangan bocorkan error PHP ke pengguna

    set_exception_handler(static function (Throwable $e): void {
        error_log('[HashVote] ' . get_class($e) . ': ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine());

        $payload = [
            'success' => false,
            'message' => 'Terjadi kesalahan pada server',
        ];
        if (APP_DEBUG) {
            $payload['debug'] = get_class($e) . ': ' . $e->getMessage();
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    });
}
