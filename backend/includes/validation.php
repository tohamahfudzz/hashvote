<?php
/**
 * HashVote - backend/includes/validation.php
 *
 * Membaca dan memvalidasi data dari frontend. Semua data dari frontend
 * dianggap tidak tepercaya, jadi WAJIB divalidasi di backend.
 *
 * Fungsi validateXxx() mengembalikan null jika valid, atau pesan
 * kesalahan (string) jika tidak valid.
 */

declare(strict_types=1);

require_once __DIR__ . '/response.php';

/**
 * Membaca body request sebagai JSON (array). Frontend harus mengirim
 * header Content-Type: application/json. Syarat ini juga mempersulit
 * serangan CSRF dari form HTML biasa.
 */
function getJsonInput(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        jsonError('Content-Type harus application/json', 415);
    }

    $raw = file_get_contents('php://input', false, null, 0, MAX_JSON_BODY_BYTES + 1);
    if ($raw === false || $raw === '') {
        jsonError('Body request kosong', 400);
    }
    if (strlen($raw) > MAX_JSON_BODY_BYTES) {
        jsonError('Body request terlalu besar', 413);
    }

    $data = json_decode($raw, true, 8);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        jsonError('Format JSON tidak valid', 400);
    }

    return $data;
}

/**
 * Mengambil nilai teks dari input: dipotong spasi di tepi, '' jika
 * kosong atau bukan teks. Tidak ada escaping HTML di sini; escaping
 * dilakukan saat data ditampilkan di frontend.
 */
function inputString(array $input, string $key): string
{
    $value = $input[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

/**
 * Mengubah nilai menjadi bilangan bulat positif, atau null jika bukan.
 */
function toPositiveInt(mixed $value): ?int
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1) {
        return (int) $value;
    }

    return null;
}

function validateFullName(string $name): ?string
{
    $length = strlen($name);
    if ($length < 3 || $length > 150) {
        return 'Nama lengkap harus 3-150 karakter';
    }

    return null;
}

function validateUsername(string $username): ?string
{
    if (preg_match('/^[a-z0-9_]{3,30}$/', $username) !== 1) {
        return 'Username 3-30 karakter: huruf kecil, angka, dan underscore';
    }

    return null;
}


/**
 * Username unik (ID publik, mirip username Telegram): 5-30 karakter huruf
 * kecil, angka, underscore. Panggil setelah strtolower().
 */
function validateUsernameUnik(string $username): ?string
{
    if (preg_match('/^[a-z0-9_]{5,30}$/', $username) !== 1) {
        return 'Username unik 5-30 karakter: huruf kecil, angka, dan underscore';
    }

    return null;
}


function validateEmail(string $email): ?string
{
    if (strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'Format email tidak valid';
    }

    return null;
}

/**
 * Aturan password: panjang 8-128, mengandung huruf dan angka.
 */
function validatePassword(string $password): ?string
{
    $length = strlen($password);

    if ($length < PASSWORD_MIN_LENGTH) {
        return 'Password minimal ' . PASSWORD_MIN_LENGTH . ' karakter';
    }
    if ($length > PASSWORD_MAX_LENGTH) {
        return 'Password maksimal ' . PASSWORD_MAX_LENGTH . ' karakter';
    }
    if (preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1) {
        return 'Password harus mengandung huruf dan angka';
    }

    return null;
}

/**
 * Memeriksa tanggal/waktu. Menerima 'Y-m-d H:i[:s]' dan 'Y-m-dTH:i[:s]'
 * (format input datetime-local di HTML). Mengembalikan teks
 * 'Y-m-d H:i:s' untuk disimpan ke MySQL, atau null jika tidak valid.
 */
function parseDateTime(string $value): ?string
{
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $date->format('Y-m-d H:i:s');
        }
    }

    return null;
}

/**
 * Memeriksa bahwa semua nama kolom di $required terisi (tidak kosong).
 * Mengembalikan array [kolom => pesan] untuk yang kosong.
 */
function missingFields(array $input, array $required): array
{
    $errors = [];
    foreach ($required as $key) {
        if (inputString($input, $key) === '') {
            $errors[$key] = 'Wajib diisi';
        }
    }

    return $errors;
}
