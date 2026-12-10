# HashVote — Online Voting System

Website pemungutan suara online untuk lingkungan organisasi dan kampus dengan penerapan **Password Hashing, SHA-256, dan Hash Chaining** untuk mendukung keamanan autentikasi dan pemeriksaan integritas data suara.

---

## 1. Deskripsi Proyek

HashVote adalah aplikasi berbasis website yang digunakan untuk menyelenggarakan pemilihan secara online. Sistem ini memungkinkan admin membuat pemilihan, mengelola kandidat, mengatur pemilih, serta melihat hasil pemungutan suara.

Pemilih dapat login, melihat pemilihan yang tersedia, memilih kandidat, dan melihat status pemilihan.

Proyek ini menerapkan teknologi hash sebagai bagian dari keamanan sistem, yaitu:

1. **Argon2id:** Mengamankan password pengguna sebelum disimpan ke database.
2. **SHA-256:** Menghasilkan nilai hash dari catatan suara untuk pemeriksaan integritas.
3. **Hash Chaining:** Menghubungkan catatan suara melalui nilai hash sebelumnya sehingga perubahan pada catatan dapat dideteksi melalui proses verifikasi rantai.

HashVote dibuat menggunakan HTML, CSS, JavaScript, PHP, dan MySQL tanpa framework PHP.

## 2. Teknologi yang Digunakan

| Bagian | Teknologi |
|---|---|
| Frontend | HTML5 |
| Styling | CSS3, Bootstrap |
| Interaksi | JavaScript |
| Backend | PHP |
| Database | MySQL |
| Database Connection | PDO |
| Password Hashing | Argon2id |
| Data Integrity | SHA-256 |
| Audit Integrity | Hash Chaining |
| Komunikasi | Fetch API dan JSON |
| Development | XAMPP |
| Version Control | Git dan GitHub |

## 3. Role Pengguna

HashVote memiliki dua role utama.

### 3.1 Admin

Admin bertanggung jawab mengelola seluruh proses pemilihan.

Hak akses admin:

- Login dan logout.
- Melihat dashboard.
- Membuat pemilihan.
- Mengubah informasi pemilihan.
- Mengatur tanggal mulai dan berakhirnya pemilihan.
- Menambahkan kandidat.
- Mengubah dan menghapus kandidat selama pemilihan belum dimulai.
- Mengelola daftar pemilih.
- Melihat jumlah pemilih yang sudah memberikan suara.
- Melihat hasil pemilihan sesuai status publikasi.
- Melakukan pemeriksaan integritas data suara.
- Melihat laporan audit hash.

Admin tidak diperbolehkan mengubah pilihan suara yang sudah masuk.

### 3.2 Pemilih

Pemilih merupakan pengguna yang memiliki hak untuk mengikuti pemilihan tertentu.

Hak akses pemilih:

- Registrasi jika pendaftaran mandiri diaktifkan.
- Login dan logout.
- Melihat dashboard pemilih.
- Melihat pemilihan yang diikuti.
- Melihat informasi kandidat.
- Memberikan satu suara untuk setiap pemilihan.
- Melihat status apakah sudah memberikan suara.
- Melihat hasil pemilihan apabila sudah dipublikasikan.

Pemilih tidak dapat memberikan suara lebih dari satu kali dalam satu pemilihan.

---

## 4. Struktur Direktori Proyek

Struktur proyek menggunakan pemisahan frontend, backend, dan database seperti pendekatan yang digunakan pada repository LMS.

Struktur direktori yang direncanakan:

```text
HashVote/
│
├── frontend/
│   │
│   ├── index.html
│   ├── login.html
│   ├── register.html
│   │
│   ├── admin/
│   │   ├── dashboard.html
│   │   │
│   │   ├── pemilihan/
│   │   │   ├── index.html
│   │   │   ├── tambah.html
│   │   │   └── detail.html
│   │   │
│   │   ├── kandidat/
│   │   │   ├── index.html
│   │   │   └── tambah.html
│   │   │
│   │   ├── pemilih/
│   │   │   └── index.html
│   │   │
│   │   ├── hasil/
│   │   │   └── index.html
│   │   │
│   │   └── audit/
│   │       └── index.html
│   │
│   ├── pemilih/
│   │   ├── dashboard.html
│   │   ├── pemilihan.html
│   │   ├── detail-pemilihan.html
│   │   ├── pilih-kandidat.html
│   │   ├── status-voting.html
│   │   └── hasil.html
│   │
│   └── assets/
│       ├── css/
│       │   ├── style.css
│       │   ├── auth.css
│       │   ├── admin-dashboard.css
│       │   ├── pemilihan.css
│       │   ├── kandidat.css
│       │   ├── pemilih.css
│       │   ├── voting.css
│       │   ├── hasil.css
│       │   └── audit.css
│       │
│       ├── js/
│       │   ├── api.js
│       │   ├── auth.js
│       │   ├── admin/
│       │   │   ├── dashboard.js
│       │   │   ├── pemilihan.js
│       │   │   ├── kandidat.js
│       │   │   ├── pemilih.js
│       │   │   ├── hasil.js
│       │   │   └── audit.js
│       │   │
│       │   └── pemilih/
│       │       ├── dashboard.js
│       │       ├── pemilihan.js
│       │       ├── voting.js
│       │       ├── status-voting.js
│       │       └── hasil.js
│       │
│       └── img/
│
├── backend/
│   │
│   ├── config/
│   │   ├── database.php
│   │   └── app.php
│   │
│   ├── includes/
│   │   ├── auth.php
│   │   ├── response.php
│   │   ├── validation.php
│   │   └── helpers.php
│   │
│   ├── security/
│   │   ├── password.php
│   │   ├── hash.php
│   │   └── hash_chain.php
│   │
│   ├── api/
│   │   ├── auth/
│   │   │   ├── login.php
│   │   │   ├── register.php
│   │   │   └── logout.php
│   │   │
│   │   ├── admin/
│   │   │   ├── pemilihan/
│   │   │   │   ├── list.php
│   │   │   │   ├── create.php
│   │   │   │   ├── detail.php
│   │   │   │   ├── update.php
│   │   │   │   └── delete.php
│   │   │   │
│   │   │   ├── kandidat/
│   │   │   │   ├── list.php
│   │   │   │   ├── create.php
│   │   │   │   ├── update.php
│   │   │   │   └── delete.php
│   │   │   │
│   │   │   ├── pemilih/
│   │   │   │   ├── list.php
│   │   │   │   └── assign.php
│   │   │   │
│   │   │   ├── hasil/
│   │   │   │   └── list.php
│   │   │   │
│   │   │   └── audit/
│   │   │       ├── verify.php
│   │   │       └── history.php
│   │   │
│   │   └── pemilih/
│   │       ├── pemilihan/
│   │       │   └── list.php
│   │       │
│   │       ├── voting/
│   │       │   ├── submit.php
│   │       │   └── status.php
│   │       │
│   │       └── hasil/
│   │           └── list.php
│   │
│   └── uploads/
│       ├── kandidat/
│       └── .htaccess
│
├── database/
│   ├── schema.sql
│   └── seed.sql
│
├── docs/
│   ├── architecture.md
│   ├── database-design.md
│   ├── api-documentation.md
│   └── security.md
│
├── .gitignore
└── README.md
```

**Keterangan:**

- `frontend/`: Seluruh halaman HTML, CSS, JavaScript, dan aset tampilan.
- `backend/`: Seluruh proses PHP, API, autentikasi, validasi, dan hashing.
- `database/`: Struktur tabel dan data awal database.
- `docs/`: Dokumentasi teknis tambahan.
- `README.md`: Dokumentasi utama proyek.

Struktur ini merupakan rancangan awal. Penambahan file atau folder harus mengikuti aturan penamaan dan pembagian tanggung jawab yang telah ditetapkan.

---

## 5. Aturan Penamaan File dan Folder

Seluruh anggota tim wajib mengikuti aturan penamaan berikut.

### 5.1 Nama Folder

Gunakan huruf kecil dan pisahkan kata dengan underscore jika diperlukan.

Contoh:

```text
admin/
pemilih/
pemilihan/
hash_chain/
```

### 5.2 Nama File HTML

Gunakan huruf kecil dan tanda hubung (`-`) sebagai pemisah kata.

Contoh:

```text
dashboard.html
detail-pemilihan.html
pilih-kandidat.html
status-voting.html
```

### 5.3 Nama File CSS

Nama file CSS harus sesuai dengan halaman atau komponen yang ditangani.

Contoh:

```text
style.css
auth.css
admin-dashboard.css
pemilihan.css
hasil.css
```

Hindari membuat beberapa file CSS dengan fungsi yang sama.

### 5.4 Nama File JavaScript

Gunakan nama yang menjelaskan fungsi file.

Contoh:

```text
api.js
auth.js
dashboard.js
pemilihan.js
voting.js
hash-chain.js
```

JavaScript untuk setiap halaman diletakkan pada folder sesuai role dan fitur.

### 5.5 Nama File PHP

Gunakan huruf kecil dengan underscore jika terdiri dari beberapa kata.

Contoh:

```text
login.php
register.php
submit_vote.php
verify_hash.php
```

Namun, endpoint yang sudah ditetapkan dalam struktur direktori harus menggunakan nama yang telah ditentukan agar komunikasi frontend dan backend tidak berubah.

### 5.6 Penamaan Variabel dan Fungsi

Untuk PHP dan JavaScript:

- Variabel menggunakan camelCase.
- Nama fungsi menggunakan camelCase.
- Nama konstanta menggunakan UPPER_SNAKE_CASE.
- Nama tabel dan kolom database menggunakan snake_case.

Contoh PHP:

```php
$userId = 10;
$electionId = 2;

function verifyPassword($password, $hash) {
    // Proses verifikasi
}
```

Contoh JavaScript:

```javascript
const electionId = 2;

async function loadElection() {
    // Mengambil data pemilihan
}
```

Contoh database:

```sql
CREATE TABLE elections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    election_name VARCHAR(150) NOT NULL,
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL
);
```

---

## 6. Aturan Penulisan Kode

### 6.1 Aturan Frontend

Frontend bertanggung jawab terhadap tampilan dan interaksi pengguna.

Ketentuan:

1. HTML digunakan untuk membuat struktur halaman.
2. CSS digunakan untuk mengatur tampilan.
3. Bootstrap dapat digunakan untuk komponen UI.
4. JavaScript digunakan untuk interaksi dan mengambil data dari backend.
5. JavaScript tidak boleh melakukan query SQL.
6. Frontend tidak boleh mengakses database secara langsung.
7. Gunakan `api.js` untuk fungsi komunikasi API yang digunakan bersama.
8. Pisahkan file JavaScript berdasarkan halaman dan fitur.
9. Hindari JavaScript inline di dalam HTML.
10. Pertahankan ID dan class yang telah digunakan oleh JavaScript agar tidak terjadi kerusakan fungsi.

Contoh pemanggilan API:

```javascript
async function loadElections() {
    const response = await fetch(
        "../../backend/api/pemilih/pemilihan/list.php",
        {
            credentials: "same-origin"
        }
    );

    const result = await response.json();

    if (result.success) {
        console.log(result.data);
    }
}
```

### 6.2 Aturan Backend

Backend bertanggung jawab terhadap seluruh proses bisnis aplikasi.

Ketentuan:

1. Semua proses PHP diletakkan dalam folder `backend/`.
2. Semua endpoint API menghasilkan respons JSON.
3. Setiap endpoint harus melakukan pemeriksaan session.
4. Periksa role sebelum menjalankan fungsi tertentu.
5. Gunakan PDO untuk komunikasi dengan MySQL.
6. Gunakan prepared statements untuk query database.
7. Validasi seluruh data dari frontend.
8. Jangan mempercayai ID pengguna atau role yang dikirim oleh frontend.
9. Jangan menyimpan password asli.
10. Jangan memperbolehkan perubahan langsung terhadap suara yang sudah masuk.

Contoh respons API:

```json
{
    "success": true,
    "message": "Data berhasil diambil",
    "data": []
}
```

Contoh respons ketika terjadi kesalahan:

```json
{
    "success": false,
    "message": "Akses ditolak"
}
```

### 6.3 Aturan Database

1. Seluruh struktur database berada dalam `database/schema.sql`.
2. Data awal atau data demonstrasi berada dalam `database/seed.sql`.
3. Gunakan foreign key untuk hubungan antartabel.
4. Gunakan index pada kolom yang sering dicari.
5. Gunakan UNIQUE constraint untuk mencegah pemilih memberikan suara dua kali.
6. Gunakan transaksi database ketika memproses suara.
7. Gunakan InnoDB untuk mendukung transaksi dan locking.
8. Jangan menyimpan password asli.
9. Jangan menyimpan pilihan kandidat bersama identitas pemilih pada tabel suara.

Perubahan struktur database harus dibicarakan dan disepakati terlebih dahulu oleh penanggung jawab database.

---

## 7. Penerapan Hash dalam Sistem

Hash merupakan salah satu bagian utama dari proyek HashVote.

### 7.1 Password Hashing

Password pengguna diproses menggunakan Argon2id sebelum disimpan ke database.

Contoh:

```php
$passwordHash = password_hash(
    $password,
    PASSWORD_ARGON2ID
);
```

Ketika login:

```php
if (password_verify($password, $user['password_hash'])) {
    // Login berhasil
}
```

Ketentuan:

- Password tidak boleh disimpan dalam bentuk teks biasa.
- Gunakan `password_hash()` untuk membuat hash.
- Gunakan `password_verify()` untuk memeriksa password.
- Jangan membuat algoritma password hashing sendiri.

### 7.2 SHA-256 untuk Integritas Suara

Setiap catatan suara menghasilkan nilai hash menggunakan SHA-256.

Data yang digunakan dalam proses hashing harus memiliki format yang konsisten.

Contoh payload audit:

```json
{
    "vote_id": 105,
    "election_id": 1,
    "candidate_id": 3,
    "sequence": 5
}
```

Data tersebut diproses menggunakan SHA-256.

Contoh PHP:

```php
$voteHash = hash('sha256', $payload);
```

Nilai hash disimpan sebagai bagian dari catatan audit.

Identitas pemilih tidak dimasukkan ke dalam payload audit suara.

### 7.3 Hash Chaining

Hash Chaining digunakan untuk menghubungkan catatan suara.

Setiap catatan memiliki:

- Sequence number.
- Hash sebelumnya (`previous_hash`).
- Payload catatan.
- Hash catatan saat ini (`record_hash`).

Contoh konsep:

```text
Vote 1
Previous Hash: GENESIS
Record Hash: H1

Vote 2
Previous Hash: H1
Record Hash: H2

Vote 3
Previous Hash: H2
Record Hash: H3
```

Rumus konseptual:

```text
H1 = SHA256(payload1 + GENESIS)

H2 = SHA256(payload2 + H1)

H3 = SHA256(payload3 + H2)
```

Jika catatan sebelumnya berubah, proses verifikasi rantai akan menemukan ketidaksesuaian hash.

**Catatan keamanan:**

Hash Chaining merupakan mekanisme pendeteksi perubahan, bukan jaminan bahwa database tidak dapat dimanipulasi. Pihak yang dapat mengubah seluruh data dan menghitung ulang semua hash masih berpotensi membangun rantai baru. Untuk meningkatkan kepercayaan audit, hash akhir dapat disimpan pada media terpisah yang tidak dapat diubah oleh administrator aplikasi.

---

## 8. Alur Kerja Sistem

### 8.1 Alur Registrasi

```text
Pengguna membuka halaman registrasi
              |
              v
Mengisi data pengguna
              |
              v
Frontend mengirim data ke PHP API
              |
              v
Backend melakukan validasi
              |
              v
Password diproses dengan Argon2id
              |
              v
Data pengguna disimpan ke MySQL
              |
              v
Registrasi berhasil
```

### 8.2 Alur Login

```text
Pengguna memasukkan username/email dan password
              |
              v
Frontend mengirim request login
              |
              v
backend/api/auth/login.php
              |
              v
Backend mencari pengguna di database
              |
              v
password_verify()
              |
        +-----+-----+
        |           |
        v           v
     Berhasil     Gagal
        |           |
        v           v
   Buat Session   Tampilkan
        |          pesan error
        v
   Redirect ke
   dashboard sesuai role
```

### 8.3 Alur Admin Membuat Pemilihan

```text
Admin login
    |
    v
Membuka dashboard admin
    |
    v
Membuat pemilihan
    |
    v
Mengisi informasi pemilihan
    |
    v
Backend melakukan validasi
    |
    v
Data disimpan ke database
    |
    v
Pemilihan berhasil dibuat
```

### 8.4 Alur Pemilih Memberikan Suara

```text
Pemilih login
      |
      v
Membuka daftar pemilihan
      |
      v
Memilih pemilihan yang tersedia
      |
      v
Melihat daftar kandidat
      |
      v
Memilih satu kandidat
      |
      v
Konfirmasi pilihan
      |
      v
Frontend mengirim request ke PHP API
      |
      v
Backend memeriksa:
- Session pengguna
- Hak akses pemilih
- Status pemilihan
- Waktu pemilihan
- Status hak suara
      |
      v
Memulai transaksi database
      |
      v
Mengunci dan memeriksa hak suara pemilih
      |
      v
Menyimpan catatan suara tanpa identitas pemilih
      |
      v
Membuat hash SHA-256
      |
      v
Menghubungkan hash dengan rantai sebelumnya
      |
      v
Memperbarui status hak suara pemilih
      |
      v
Commit transaksi
      |
      v
Suara berhasil disimpan
```

Proses penyimpanan suara dan pembaruan hak suara harus berada dalam satu transaksi database agar tidak terjadi kondisi suara tersimpan tetapi status pemilih belum diperbarui, atau sebaliknya.

### 8.5 Alur Verifikasi Hash

```text
Admin membuka halaman audit
          |
          v
Meminta verifikasi integritas
          |
          v
Backend mengambil catatan audit
          |
          v
Menghitung ulang SHA-256
          |
          v
Membandingkan hash setiap catatan
          |
          v
Memeriksa hubungan previous_hash
          |
          v
Memeriksa hash terakhir
          |
          v
Menampilkan hasil verifikasi
```

Hasil verifikasi:

- VALID: Rantai hash sesuai dengan catatan yang diperiksa.
- INVALID: Ditemukan ketidaksesuaian pada rantai hash.

Status VALID hanya menunjukkan bahwa data yang diperiksa sesuai dengan rantai hash yang dijadikan acuan, bukan bukti mutlak bahwa seluruh proses pemilihan bebas manipulasi.

---

## 9. Komunikasi Frontend dan Backend

Frontend tidak boleh mengakses MySQL secara langsung.

Alur komunikasi:

```text
HTML
  |
  v
JavaScript
  |
  v
PHP API
  |
  v
MySQL
```

Respons kembali:

```text
MySQL
  |
  v
PHP API
  |
  v
JSON
  |
  v
JavaScript
  |
  v
HTML
```

Contoh pembagian endpoint:

| Fitur | Frontend | Backend API |
|---|---|---|
| Login | `login.html` | `auth/login.php` |
| Registrasi | `register.html` | `auth/register.php` |
| Logout | JavaScript | `auth/logout.php` |
| Membuat pemilihan | `admin/pemilihan/tambah.html` | `admin/pemilihan/create.php` |
| Daftar pemilihan | `admin/pemilihan/index.html` | `admin/pemilihan/list.php` |
| Menambah kandidat | `admin/kandidat/tambah.html` | `admin/kandidat/create.php` |
| Daftar kandidat | `admin/kandidat/index.html` | `admin/kandidat/list.php` |
| Daftar pemilih | `admin/pemilih/index.html` | `admin/pemilih/list.php` |
| Memberikan suara | `pemilih/pilih-kandidat.html` | `pemilih/voting/submit.php` |
| Status voting | `pemilih/status-voting.html` | `pemilih/voting/status.php` |
| Hasil voting | `pemilih/hasil.html` | `pemilih/hasil/list.php` |
| Verifikasi hash | `admin/audit/index.html` | `admin/audit/verify.php` |

---

## 10. Rancangan Database

Database utama menggunakan nama:

```text
hashvote_db
```

Tabel yang direncanakan:

| Nama Tabel | Fungsi |
|---|---|
| users | Menyimpan akun admin dan pemilih |
| elections | Menyimpan informasi pemilihan |
| candidates | Menyimpan data kandidat |
| election_voters | Menyimpan hak suara setiap pemilih |
| votes | Menyimpan pilihan suara tanpa identitas pemilih |
| audit_logs | Menyimpan catatan aktivitas sistem |
| vote_hash_chain | Menyimpan rantai hash catatan suara |
| election_audit_heads | Menyimpan posisi dan hash terakhir setiap rantai pemilihan |

### Ketentuan hubungan data

1. Satu pemilihan dapat memiliki banyak kandidat.
2. Satu pemilihan dapat diikuti banyak pemilih.
3. Satu pemilih hanya memiliki satu hak suara untuk satu pemilihan.
4. Satu pemilihan dapat memiliki banyak catatan suara.
5. Tabel `votes` tidak boleh menyimpan `user_id`.
6. Status hak suara disimpan terpisah dalam `election_voters`.
7. Setiap catatan audit suara memiliki hubungan dengan rantai hash pemilihan yang bersangkutan.

Pemisahan identitas pemilih dari tabel suara merupakan bagian dari rancangan kerahasiaan pilihan.

---

## 11. Aturan Keamanan

Seluruh anggota tim wajib memperhatikan aturan berikut:

1. Jangan menyimpan password asli di database.
2. Jangan menggunakan MD5 atau SHA-1 untuk password.
3. Gunakan Argon2id untuk password hashing.
4. Gunakan prepared statements untuk query SQL.
5. Lakukan validasi data pada backend.
6. Periksa session dan role pada setiap endpoint yang membutuhkan autentikasi.
7. Gunakan CSRF token untuk request yang mengubah data.
8. Jangan mempercayai ID kandidat yang dikirim frontend tanpa memeriksa apakah kandidat termasuk dalam pemilihan terkait.
9. Cegah pemilih memberikan suara lebih dari satu kali dengan UNIQUE constraint dan transaksi database.
10. Jangan menyediakan endpoint untuk mengedit pilihan suara yang sudah masuk.
11. Batasi akses file konfigurasi dan folder database.
12. Jangan mengunggah password database, secret key, atau kredensial lain ke GitHub.
13. Jangan menganggap hash sebagai pengganti autentikasi dan otorisasi.
14. Pastikan hasil pemilihan hanya dapat diakses sesuai aturan publikasi.
15. Lindungi endpoint audit agar hanya admin yang berwenang dapat mengaksesnya.

---

## 12. Cara Menjalankan Proyek

### Persyaratan

- XAMPP.
- PHP dengan ekstensi PDO MySQL.
- MySQL atau MariaDB.
- Web browser.
- Git (opsional).

### Langkah instalasi

1. Clone repository:

```bash
git clone https://github.com/USERNAME/HashVote.git
```

2. Pindahkan folder proyek ke:

```text
C:\xampp\htdocs\HashVote
```

3. Jalankan Apache dan MySQL melalui XAMPP.

4. Buka phpMyAdmin:

```text
http://localhost/phpmyadmin
```

5. Buat database:

```text
hashvote_db
```

6. Import file:

```text
database/schema.sql
```

7. Import data awal jika tersedia:

```text
database/seed.sql
```

8. Sesuaikan konfigurasi koneksi database pada:

```text
backend/config/database.php
```

9. Buka website:

```text
http://localhost/HashVote/frontend/
```

Pastikan konfigurasi session, lokasi frontend, dan URL API sudah sesuai dengan lingkungan lokal.

---

## 13. Aturan Pengembangan Tim

Setiap anggota tim harus memahami pembagian folder dan tanggung jawabnya sebelum melakukan perubahan kode.

### Frontend Developer

Bertanggung jawab terhadap:

- HTML.
- CSS.
- JavaScript.
- Tampilan dashboard.
- Formulir.
- Tabel.
- Komponen UI.
- Integrasi tampilan dengan respons API.

Frontend Developer tidak boleh mengubah proses SQL dan logika backend tanpa persetujuan.

### Backend Developer

Bertanggung jawab terhadap:

- PHP.
- Login dan registrasi.
- Session.
- Validasi.
- Hak akses Admin dan Pemilih.
- CRUD pemilihan.
- CRUD kandidat.
- Pengelolaan pemilih.
- Penyimpanan suara.
- Password hashing.
- SHA-256.
- Hash Chaining.
- API dan komunikasi database.

Backend Developer tidak bertanggung jawab mengubah desain tampilan frontend.

### Database Developer / System Analyst

Bertanggung jawab terhadap:

- Analisis kebutuhan database.
- Perancangan ERD.
- Struktur tabel.
- Relasi dan foreign key.
- Constraint.
- Index.
- Dokumentasi database.
- Persetujuan perubahan struktur database.

Perubahan database harus dikoordinasikan dengan anggota yang bertanggung jawab.

### Tester

Bertanggung jawab terhadap:

- Pengujian registrasi.
- Pengujian login.
- Pengujian hak akses.
- Pengujian pembuatan pemilihan.
- Pengujian proses voting.
- Pengujian pencegahan suara ganda.
- Pengujian hasil pemilihan.
- Pengujian integritas hash.
- Pengujian keamanan dasar.
- Pembuatan laporan bug.

---

## 14. Aturan Git dan GitHub

Setiap anggota tim harus menggunakan Git untuk mengelola perubahan kode.

### Aturan Branch

Gunakan branch sesuai pekerjaan:

```text
main
develop
feature/frontend-auth
feature/frontend-voting
feature/backend-auth
feature/backend-voting
feature/hash-chain
bugfix/voting-validation
```

### Aturan Commit

Gunakan format:

```text
type: deskripsi perubahan
```

Contoh:

```text
feat: menambahkan halaman login
feat: menambahkan proses registrasi
feat: membuat API submit voting
feat: menambahkan SHA-256 verification
fix: memperbaiki validasi hak suara
style: memperbaiki tampilan dashboard
docs: memperbarui dokumentasi proyek
```

### Ketentuan Pull Request

1. Jangan langsung mengubah branch `main`.
2. Kerjakan fitur pada branch masing-masing.
3. Pastikan kode dapat dijalankan sebelum membuat Pull Request.
4. Jelaskan perubahan yang dilakukan.
5. Sertakan hasil pengujian.
6. Perubahan harus diperiksa sebelum digabungkan ke branch utama.

---

## 15. Prinsip Pengembangan Proyek

Seluruh anggota tim harus mengikuti prinsip berikut:

- Jangan mengubah struktur folder tanpa koordinasi.
- Jangan membuat file dengan fungsi yang sudah dimiliki file lain.
- Jangan mengubah nama endpoint tanpa koordinasi frontend dan backend.
- Jangan mengubah struktur database secara sepihak.
- Jangan memasukkan kode PHP ke dalam folder frontend.
- Jangan memasukkan CSS dan JavaScript tampilan ke dalam folder backend.
- Jangan menulis query database di JavaScript.
- Jangan menyimpan password dalam bentuk asli.
- Jangan memodifikasi suara yang sudah masuk.
- Dokumentasikan fitur baru yang dibuat.
- Lakukan pengujian sebelum menganggap fitur selesai.

Jika ada kebutuhan perubahan struktur atau penambahan fitur, diskusikan terlebih dahulu dengan penanggung jawab terkait.

---

## 16. Status Pengembangan

Tahapan pengembangan HashVote:

- [ ] Perancangan sistem dan kebutuhan.
- [ ] Perancangan ERD dan database.
- [ ] Pembuatan struktur folder.
- [ ] Pembuatan koneksi database.
- [ ] Registrasi dan login.
- [ ] Implementasi password hashing Argon2id.
- [ ] Dashboard Admin.
- [ ] Dashboard Pemilih.
- [ ] Pengelolaan pemilihan.
- [ ] Pengelolaan kandidat.
- [ ] Pengelolaan pemilih.
- [ ] Proses pemberian suara.
- [ ] Implementasi SHA-256.
- [ ] Implementasi Hash Chaining.
- [ ] Fitur verifikasi integritas.
- [ ] Halaman hasil pemilihan.
- [ ] Pengujian sistem.
- [ ] Dokumentasi akhir.
- [ ] Deployment.

---

## 17. Tujuan Akhir Proyek

HashVote dikembangkan sebagai aplikasi pemungutan suara online yang mendemonstrasikan penerapan konsep keamanan informasi melalui teknologi hashing.

Tujuan utamanya adalah:

1. Membuat sistem pemilihan online berbasis web.
2. Menerapkan password hashing untuk melindungi akun pengguna.
3. Menerapkan SHA-256 untuk pemeriksaan integritas catatan suara.
4. Menerapkan Hash Chaining untuk menghubungkan catatan audit.
5. Menyediakan mekanisme verifikasi integritas data suara.
6. Memisahkan identitas pemilih dari pilihan suara untuk mendukung kerahasiaan pemilihan.

**HashVote bukan sekadar website voting, tetapi juga media pembelajaran penerapan kriptografi dan integritas data dalam aplikasi berbasis web.**
