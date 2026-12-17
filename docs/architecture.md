# Arsitektur HashVote

## 1. Gambaran umum

```
Browser (HTML + Bootstrap 5 + JS)
        │  fetch JSON  (cookie sesi + header X-CSRF-Token)
        ▼
PHP API  backend/api/**   ──►  includes/ (auth, validasi, respons, helper)
        │                       security/ (Argon2id, SHA-256, hash chain)
        ▼
MySQL / MariaDB  (8 tabel + trigger)
```

Tidak memakai framework. Halaman statis dilayani langsung, semua data lewat API JSON.

## 2. Struktur folder

```
database/   schema.sql, seed.sql
backend/
  config/     app.php, database.php
  security/   password.php, hash.php, hash_chain.php
  includes/   auth.php, response.php, validation.php, helpers.php
  api/
    auth/     login, register, logout
    admin/    pemilihan, kandidat, pemilih, hasil, audit
    pemilih/  pemilihan, voting, hasil
  uploads/
frontend/
  *.html (index, login, register)
  admin/ pemilihan, kandidat, pemilih, hasil, audit
  pemilih/ dashboard, pemilihan, detail, pilih-kandidat, status-voting, hasil
  assets/ css/, js/ (api.js, auth.js, admin/, pemilih/)
docs/
```

## 3. Lapisan backend

- **Endpoint** (`api/`): satu file per aksi. Pola tiap endpoint: cek metode -> `requireAuth(role)` -> cek CSRF -> validasi input -> logika -> `jsonSuccess` / `jsonError`.
- **includes/**: kode bersama (sesi, CSRF, validasi, format respons seragam, fase pemilihan, pencatatan audit).
- **security/**: semua yang menyangkut hash, dipisah agar mudah ditinjau.
- **config/**: pengaturan aplikasi dan koneksi database (kredensial bisa diganti lewat variabel lingkungan `HASHVOTE_DB_*` atau `database.local.php`).

Format respons selalu `{ "success": bool, "message": "...", "data": {...} }`.

## 4. Lapisan frontend

- Setiap halaman memiliki `<body data-page="...">` dan memuat `api.js`, `auth.js`, lalu skrip halamannya.
- `api.js`: `apiGet`, `apiPost`, penanganan token CSRF.
- `auth.js`: `protectPage(roles)` memeriksa sesi dan mengarahkan ke halaman login atau beranda sesuai role.
- Semua teks dari server dimasukkan dengan `textContent` (tanpa XSS).
- Frontend hanya tampilan. Semua aturan (hak memilih, waktu, satu suara, fase) diputuskan backend.

## 5. Alur utama

### Login
1. `GET auth/login.php` mengambil token CSRF.
2. `POST auth/login.php` (username atau email + password). Backend memverifikasi Argon2id, membuat sesi baru, dan mengarahkan sesuai role.

### Admin menyiapkan pemilihan
1. Buat pemilihan (draft) -> tambah kandidat -> daftarkan pemilih (whitelist).
2. Buka pemilihan (`active`). Pemilihan berlangsung sesuai jadwal.
3. Setelah selesai: tutup (`closed`), lalu publikasikan hasil.

### Pemilih memberikan suara
1. Dashboard menampilkan pemilihan yang diikuti.
2. Pilih kandidat -> konfirmasi -> `POST pemilih/voting/submit.php`.
3. Backend (satu transaksi): kunci baris hak pilih -> validasi -> simpan suara -> tambah ke hash chain -> `has_voted = 1`.
4. Halaman status menampilkan "sudah memilih".

### Audit
Admin membuka halaman Audit -> `verify.php` menghitung ulang seluruh hash chain dan melaporkan VALID atau lokasi catatan yang rusak.

## 6. Siklus pemilihan

```
draft ──► active ──► closed ──► (hasil dipublikasikan)
   └────────────────►
```

Fase tampilan: `draft`, `belum_dimulai` (aktif tapi sebelum jadwal), `berlangsung`, `selesai` (lewat jadwal atau ditutup). Status hanya maju, tidak bisa dibalik.

## 7. Menjalankan

1. Pasang PHP 8.x (ekstensi `pdo_mysql`, dukungan Argon2) dan MySQL/MariaDB.
2. Import `schema.sql` dan `seed.sql`.
3. Jalankan server dari folder proyek, misalnya `php -S 127.0.0.1:8000 -t .` (atau letakkan di `htdocs` XAMPP).
4. Buka `http://127.0.0.1:8000/frontend/login.html`.

## 8. Teknologi

PHP (PDO, prepared statement), MySQL/MariaDB, HTML, CSS, JavaScript murni, Bootstrap 5.3 (CDN).