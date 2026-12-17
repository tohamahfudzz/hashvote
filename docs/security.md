# Keamanan HashVote

Dokumen ini menjelaskan mekanisme keamanan HashVote, dengan fokus pada tema tugas: **fungsi hash**.

## 1. Ringkasan fungsi hash

| Kebutuhan | Algoritma | Lokasi kode |
|---|---|---|
| Menyimpan password | Argon2id (`password_hash`) | `backend/security/password.php` |
| Sidik jari catatan suara | SHA-256 | `backend/security/hash.php` |
| Rantai audit antar suara | SHA-256 (hash chaining) | `backend/security/hash_chain.php` |

## 2. Password: Argon2id

- Password tidak pernah disimpan dalam bentuk asli. Yang disimpan hanya hasil `password_hash(..., PASSWORD_ARGON2ID)`.
- Parameter: `memory_cost = 65536` (64 MB), `time_cost = 4`, `threads = 1`. Memori besar membuat serangan brute force dengan GPU mahal.
- Salt acak dibuat otomatis per password, sehingga dua pengguna dengan password sama punya hash berbeda.
- Verifikasi memakai `password_verify` (perbandingan aman terhadap timing attack).
- `passwordNeedsRehash` dipanggil setelah login berhasil, sehingga hash lama otomatis ditingkatkan bila parameter diubah.
- Jika username tidak ditemukan, sistem tetap menjalankan `dummyPasswordVerify()` agar waktu respons sama. Penyerang tidak bisa menebak username yang valid dari lama respons.
- Panjang password 8-128 karakter.

## 3. Suara: SHA-256 dan hash chain

Setiap suara yang masuk dicatat di tabel `vote_hash_chain`:

```
record_hash = SHA256( payload + previous_hash )
```

- `payload` adalah JSON kanonik (kunci diurutkan) berisi `vote_id`, `election_id`, `candidate_id`, `sequence`. **Tidak ada identitas pemilih** di dalamnya.
- Catatan pertama memakai `previous_hash = GENESIS_HASH`, yaitu SHA-256 dari kata `GENESIS`:
  `901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a`
- Karena setiap hash bergantung pada hash sebelumnya, mengubah, menghapus, atau menyisipkan satu suara akan merusak semua hash sesudahnya.
- `verifyVoteChain()` menghitung ulang seluruh rantai dari awal dan membandingkannya dengan data di database. Hasilnya tersedia di halaman Audit admin.
- Admin dapat mencatat hash terakhir di luar sistem (anchor) dan memasukkannya saat verifikasi (`expected_hash`). Ini mendeteksi pemotongan rantai di ujung, yang tidak terlihat oleh pemeriksaan rantai saja.

Skenario yang sudah diuji dan terdeteksi sebagai TIDAK VALID: suara diubah, payload diubah, payload dan hash diubah, catatan dihapus, suara dan catatan dihapus, serta suara tanpa catatan rantai.

## 4. Hak memilih (issue #1)

Masalah: sebelumnya tidak ada pembatasan siapa yang boleh memilih.

Solusi: tabel whitelist `election_voters`.

- Tidak ada baris untuk (pemilihan, pengguna) berarti **tidak berhak memilih**.
- Hak memilih hanya diberikan admin (`admin/pemilih/assign.php`), tidak pernah otomatis saat registrasi.
- Registrasi mandiri selalu membuat role `pemilih`, tidak bisa meminta role `admin`.
- Hak tidak bisa dicabut dari pemilih yang sudah memilih, dan daftar tidak bisa diubah setelah pemilihan selesai.

## 5. Satu orang satu suara

`pemilih/voting/submit.php` berjalan dalam satu transaksi database:

1. `SELECT ... FOR UPDATE` pada baris `election_voters` milik pemilih (mengunci baris).
2. Periksa terdaftar, belum memilih, dan pemilihan sedang berlangsung.
3. Simpan suara, tambahkan ke hash chain, lalu set `has_voted = 1`.
4. Commit. Bila terjadi deadlock (SQLSTATE 40001), ulangi maksimal 3 kali.

Pengujian: 15 permintaan serentak dari satu pemilih menghasilkan tepat 1 suara. 24 pemilih serentak menghasilkan 24 suara dengan urutan unik dan rantai valid.

## 6. Kerahasiaan suara

- Tabel `votes` **tidak memiliki** `user_id` maupun waktu. Tabel `election_voters` hanya menyimpan `has_voted`, tanpa `voted_at`. Dengan begitu suara tidak bisa dicocokkan dengan pemilih lewat waktu.
- Suara yang berhasil **tidak** ditulis ke `audit_logs` bersama identitas. Yang dicatat hanya percobaan yang ditolak (`vote_rejected`).
- Respons voting tidak memberi bukti (receipt hash), sehingga suara tidak bisa dipamerkan atau dijual.
- Halaman status hanya menampilkan "sudah memilih", bukan pilihannya.

## 7. Integritas data di database

- Trigger memblokir `UPDATE` dan `DELETE` pada `votes` dan `vote_hash_chain`.
- Foreign key komposit `votes(candidate_id, election_id) -> candidates(id, election_id)` mencegah suara untuk kandidat dari pemilihan lain.
- Foreign key `RESTRICT` mencegah penghapusan pemilihan yang sudah punya suara.
- `CHECK (end_date > start_date)` pada pemilihan. Tanggal dikunci setelah ada suara.
- Status pemilihan hanya maju: draft -> active -> closed.
- Catatan: trigger dan constraint melindungi dari akses lewat aplikasi. Penyerang yang punya hak penuh atas database bisa menonaktifkan trigger, dan itulah gunanya hash chain serta anchor.

## 8. Sesi dan akses

- Cookie sesi: `HttpOnly`, `SameSite=Lax`, `use_strict_mode`; `session_regenerate_id` saat login; kedaluwarsa 1 jam tanpa aktivitas.
- **CSRF**: setiap request `POST/PUT/PATCH/DELETE` (termasuk login dan register) wajib membawa header `X-CSRF-Token`. Token diambil lewat `GET auth/login.php` atau `auth/register.php`.
- Body request wajib `Content-Type: application/json`, maksimal 64 KB.
- Role selalu dibaca dari database, tidak pernah dari frontend. Setiap endpoint memakai `requireAuth(roles)`.
- Pembatasan login: 5 kegagalan per 15 menit per IP. Registrasi: 10 per jam per IP.
- Hasil pemilihan: admin hanya bisa melihat setelah fase `selesai`; pemilih hanya jika terdaftar, pemilihan selesai, dan admin sudah mempublikasikan.

## 9. Pencegahan serangan umum

| Ancaman | Pencegahan |
|---|---|
| SQL injection | Prepared statement, `EMULATE_PREPARES = false` |
| XSS | Frontend memasukkan teks dengan `textContent`, tidak pernah `innerHTML` |
| CSRF | Token di header + cookie `SameSite=Lax` |
| Brute force login | Pembatasan per IP + Argon2id yang lambat |
| Enumerasi username | Pesan login yang sama + `dummyPasswordVerify()` |
| Kebocoran informasi | Error 500 generik, detail hanya di log server |
| Eksekusi file unggahan | `backend/uploads/.htaccess` memblokir eksekusi skrip (belum diuji di Apache) |

## 10. Keterbatasan

- Admin yang berniat jahat dengan akses database penuh tetap bisa memalsukan data. Hash chain membuatnya **terdeteksi**, bukan mustahil, dan deteksi pemotongan bergantung pada anchor yang disimpan di luar sistem.
- Aplikasi harus dijalankan lewat HTTPS di produksi, dan `database.local.php` / variabel lingkungan dipakai untuk kredensial, bukan nilai bawaan.
- Tidak ada verifikasi identitas saat registrasi; keabsahan pemilih ditentukan admin lewat whitelist.