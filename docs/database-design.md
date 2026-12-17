# Desain Database HashVote

Database: MySQL/MariaDB, `utf8mb4`, engine InnoDB. File: `database/schema.sql` (struktur) dan `database/seed.sql` (data contoh).

## 1. Relasi antar tabel

```
users ─┬─< elections (created_by)
       ├─< election_voters >─ elections
       └─< audit_logs

elections ─┬─< candidates
           ├─< election_voters
           ├─< votes ─── candidates   (FK komposit candidate_id + election_id)
           ├─< vote_hash_chain >─ votes
           └── election_audit_heads (1 baris per pemilihan)
```

## 2. Tabel

### users
Akun admin dan pemilih.

| Kolom | Keterangan |
|---|---|
| `id` | PK |
| `full_name`, `username` (UNIQUE), `email` (UNIQUE) | Identitas |
| `password_hash` | Hash Argon2id |
| `role` | `admin` atau `pemilih` |
| `created_at` | Waktu dibuat |

### elections
| Kolom | Keterangan |
|---|---|
| `id` | PK |
| `election_name`, `description` | Informasi pemilihan |
| `start_date`, `end_date` | Jadwal; `CHECK (end_date > start_date)` |
| `status` | `draft`, `active`, `closed` (tambahan dari README) |
| `result_published` | 0/1, hasil boleh dilihat pemilih (tambahan dari README) |
| `created_by` | FK ke `users` |

Fase turunan (dihitung di `electionPhase()`, tidak disimpan): `draft`, `belum_dimulai`, `berlangsung`, `selesai`.

### candidates
`id`, `election_id` (FK), `candidate_number`, `candidate_name`, `vision`, `mission`, `photo_path`. UNIQUE `(election_id, candidate_number)` dan UNIQUE `(id, election_id)` agar bisa dirujuk FK komposit.

### election_voters  (whitelist hak memilih - solusi issue #1)
| Kolom | Keterangan |
|---|---|
| `id` | PK |
| `election_id`, `user_id` | FK; pasangan ini UNIQUE (`uq_election_voter`) |
| `assigned_by` | FK ke admin yang mendaftarkan |
| `has_voted` | 0/1 |

Tidak ada `voted_at` secara sengaja (lihat bagian 4).

### votes
`id`, `election_id`, `candidate_id`. **Tanpa user_id dan tanpa waktu.** FK komposit `(candidate_id, election_id) -> candidates(id, election_id)`.

### vote_hash_chain
`id`, `election_id`, `vote_id` (UNIQUE), `sequence_no` (UNIQUE per pemilihan), `payload` (JSON kanonik yang di-hash), `previous_hash`, `record_hash` (CHAR(64), UNIQUE).

### election_audit_heads
Satu baris per pemilihan (PK `election_id`): `last_sequence`, `last_hash`, `updated_at`. Baris ini dikunci (`FOR UPDATE`) saat menambah suara agar rantai tidak bercabang.

### audit_logs
`id`, `user_id` (boleh NULL), `action`, `entity_type`, `entity_id`, `description`, `ip_address`, `created_at`. Dipakai juga untuk pembatasan login (`login_failed`).

## 3. Trigger dan constraint

- 4 trigger memblokir `UPDATE` dan `DELETE` pada `votes` dan `vote_hash_chain`.
- FK `RESTRICT` mencegah penghapusan pemilihan atau kandidat yang sudah punya suara.
- FK komposit mencegah suara menunjuk kandidat dari pemilihan lain.
- UNIQUE `(election_id, user_id)` pada `election_voters` memastikan satu baris hak per pemilih.

## 4. Perubahan dari README

1. `elections` ditambah kolom `status` dan `result_published`, agar siklus hidup pemilihan dan publikasi hasil bisa dikontrol admin.
2. `election_voters` hanya punya `has_voted`, **tanpa** `voted_at`. Waktu memilih bisa dicocokkan dengan urutan di hash chain dan membuka siapa memilih apa.
3. Tabel `election_voters` (sudah ada di README) dijadikan whitelist hak memilih untuk menutup issue #1: tanpa baris berarti tidak berhak memilih.

## 5. Data contoh (seed.sql)

- Admin: `admin` / `Admin#12345`
- Pemilih: `pemilih1` sampai `pemilih5` / `Pemilih#12345`
- Pemilihan 1 "Pemilihan Ketua BEM 2027" (aktif, 3 kandidat; pemilih1-4 terdaftar, pemilih5 sengaja tidak terdaftar)
- Pemilihan 2 "Ketua Himpunan 2027" (draft, 2 kandidat)

Ganti password contoh sebelum dipakai di luar uji coba.

## 6. Cara memasang

```
mysql -u root -e "CREATE DATABASE hashvote_db CHARACTER SET utf8mb4"
mysql -u root hashvote_db < database/schema.sql
mysql -u root hashvote_db < database/seed.sql
```

Pastikan baris `DELIMITER ;` pada `schema.sql` memakai spasi sebelum titik koma.