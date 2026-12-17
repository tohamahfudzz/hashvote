# Dokumentasi API HashVote

Basis URL: `/backend/api/`. Semua respons berformat JSON:

```json
{ "success": true, "message": "...", "data": { } }
```

Kegagalan memakai `success: false` dengan kode HTTP yang sesuai (400 JSON rusak, 401 belum login, 403 dilarang / CSRF salah, 404 tidak ditemukan, 405 metode salah, 409 konflik, 413 body terlalu besar, 415 bukan JSON, 422 validasi gagal, 429 terlalu banyak percobaan, 500 kesalahan server).

## Aturan umum

- Body `POST` harus JSON dengan header `Content-Type: application/json` (maks. 64 KB).
- Setiap `POST/PUT/PATCH/DELETE` wajib header `X-CSRF-Token`. Ambil tokennya dari `GET auth/login.php` (atau `auth/register.php`).
- Sesi memakai cookie (`credentials: same-origin`).
- Hak akses: **Publik**, **Login** (semua role), **Admin**, **Pemilih**.

## 1. Autentikasi

| Metode | Endpoint | Akses | Keterangan |
|---|---|---|---|
| GET | `auth/login.php` | Publik | Mengembalikan `csrf_token` dan `user` (null bila belum login) |
| POST | `auth/login.php` | Publik | Body: `username` (atau email), `password`. Maks. 5 gagal / 15 menit / IP |
| GET | `auth/register.php` | Publik | Mengembalikan `csrf_token` |
| POST | `auth/register.php` | Publik | Body: `full_name`, `username`, `email`, `password`. Selalu role `pemilih`. Maks. 10 / jam / IP |
| POST | `auth/logout.php` | Login | Mengakhiri sesi |

Contoh login:

```json
POST auth/login.php
{ "username": "pemilih1", "password": "Pemilih#12345" }
```

## 2. Admin - pemilihan

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `admin/pemilihan/list.php` | Daftar pemilihan + `phase`, `candidate_count`, `voter_count`, `voted_count` |
| POST | `admin/pemilihan/create.php` | Body: `election_name`, `description`, `start_date`, `end_date` (status awal draft) |
| GET | `admin/pemilihan/detail.php?id=` | Detail satu pemilihan |
| POST | `admin/pemilihan/update.php` | Body: `id` + `election_name`, `description`, `start_date`, `end_date`, `status`, `result_published`. Status hanya maju; tanggal terkunci bila sudah ada suara |
| POST | `admin/pemilihan/delete.php` | Body: `id`. Ditolak bila sudah ada suara |

## 3. Admin - kandidat

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `admin/kandidat/list.php?election_id=` | `{ election, editable, candidates[] }` |
| POST | `admin/kandidat/create.php` | Body: `election_id`, `candidate_name`, opsional `candidate_number`, `vision`, `mission` |
| POST | `admin/kandidat/update.php` | Body: `id` + field yang diubah |
| POST | `admin/kandidat/delete.php` | Body: `id` |

Kandidat hanya bisa diubah selama belum ada suara (`editable`).

## 4. Admin - pemilih (hak memilih)

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `admin/pemilih/list.php?election_id=` | `{ election, editable, voters[], available[] }` |
| POST | `admin/pemilih/assign.php` | Body: `election_id`, `action` (`add` / `remove`), `user_ids` (array). Pemilih yang sudah memilih tidak bisa dicabut. Ditolak bila pemilihan selesai |

## 5. Admin - hasil

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `admin/hasil/list.php?election_id=` | Hanya saat fase `selesai` (selain itu 403) |

Respons: `election`, `results[]` (`id`, `candidate_number`, `candidate_name`, `total_votes`, `percentage`), `total_votes`, `leaders`, `is_tie`, `voter_count`, `voted_count`, `participation_percent`, `integrity` (`chain_status`, `total_records`, `last_hash`, `votes_match_voted`).

## 6. Admin - audit

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `admin/audit/verify.php?election_id=[&expected_hash=]` | Menghitung ulang hash chain. Respons: `status`, `chain_valid`, `anchor_match`, `total_records`, `last_sequence`, `last_hash`, `genesis_hash`, `errors[]`, `checked_at` |
| GET | `admin/audit/history.php?type=logs` | Log aktivitas. Filter: `election_id`, `action`, `page`, `per_page` (maks. 100) |
| GET | `admin/audit/history.php?type=chain&election_id=` | Catatan hash chain (`sequence_no`, `previous_hash`, `record_hash`), berhalaman |

## 7. Pemilih

| Metode | Endpoint | Keterangan |
|---|---|---|
| GET | `pemilih/pemilihan/list.php` | Pemilihan yang diikuti: `id`, `election_name`, `description`, tanggal, `phase`, `has_voted`, `can_vote`, `result_published` |
| GET | `pemilih/pemilihan/list.php?election_id=` | Sama, ditambah `candidates[]` |
| GET | `pemilih/voting/status.php` | Daftar status voting semua pemilihan yang diikuti |
| GET | `pemilih/voting/status.php?election_id=` | Status satu pemilihan |
| POST | `pemilih/voting/submit.php` | Body: `election_id`, `candidate_id`. Satu suara per pemilih |
| GET | `pemilih/hasil/list.php` | Pemilihan yang hasilnya boleh dilihat |
| GET | `pemilih/hasil/list.php?election_id=` | Hasil satu pemilihan (selesai, terdaftar, dan `result_published = 1`) |

Contoh voting:

```json
POST pemilih/voting/submit.php
{ "election_id": 1, "candidate_id": 2 }
```

Respons sukses sengaja **tidak** memuat bukti hash agar suara tidak bisa dibuktikan kepada pihak lain. Penolakan: belum terdaftar (403), sudah memilih (409), pemilihan tidak berlangsung (403), kandidat tidak ada di pemilihan itu (422).

## 8. Kode status ringkas

| Kode | Arti |
|---|---|
| 200 / 201 | Berhasil / berhasil dibuat |
| 400 | Isi JSON rusak |
| 401 | Belum login atau sesi habis |
| 403 | Role tidak sesuai, token CSRF salah, atau aturan bisnis melarang |
| 404 | Data tidak ditemukan |
| 405 | Metode HTTP salah |
| 413 | Body lebih dari 64 KB |
| 415 | Content-Type bukan `application/json` |
| 409 | Konflik (mis. sudah memilih, data sudah ada) |
| 422 | Validasi input gagal (`errors` per kolom) |
| 429 | Terlalu banyak percobaan |
| 500 | Kesalahan server (pesan generik) |