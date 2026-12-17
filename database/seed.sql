-- =====================================================================
-- HashVote - database/seed.sql
-- Data contoh untuk pengembangan dan demo. JANGAN dipakai di produksi.
-- Urutan: import schema.sql DULU, baru file ini.
-- Ingin mengulang seed? Import ulang schema.sql (menghapus semua tabel),
-- lalu import seed.sql lagi.
--
-- AKUN DEMO (password asli hanya ada di komentar ini; di database yang
-- tersimpan hanya hash Argon2id):
--   admin    / Admin#12345
--   pemilih1 .. pemilih5 / Pemilih#12345
-- =====================================================================

USE hashvote_db;

-- ---------------------------------------------------------------------
-- users : 1 admin + 5 pemilih
-- ---------------------------------------------------------------------
INSERT INTO users (id, full_name, username, email, password_hash, role) VALUES
(1, 'Administrator HashVote', 'admin',    'admin@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$M3J4S0J2NllzNE5UZWpNVQ$x/g5c4WnE86C5P5LcolwmDnpmlgjKcoIBauSegyTDiA', 'admin'),
(2, 'Andi Pratama',   'pemilih1', 'andi@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$MW41SUs0SGlTb2p0REdtSQ$SOd8t+2waGsR/5puwgdupPtDzVBIEfboedQf3HCORVI', 'pemilih'),
(3, 'Budi Santoso',   'pemilih2', 'budi@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$MW41SUs0SGlTb2p0REdtSQ$SOd8t+2waGsR/5puwgdupPtDzVBIEfboedQf3HCORVI', 'pemilih'),
(4, 'Citra Lestari',  'pemilih3', 'citra@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$MW41SUs0SGlTb2p0REdtSQ$SOd8t+2waGsR/5puwgdupPtDzVBIEfboedQf3HCORVI', 'pemilih'),
(5, 'Dewi Anggraini', 'pemilih4', 'dewi@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$MW41SUs0SGlTb2p0REdtSQ$SOd8t+2waGsR/5puwgdupPtDzVBIEfboedQf3HCORVI', 'pemilih'),
(6, 'Eko Prasetyo',   'pemilih5', 'eko@hashvote.test',
    '$argon2id$v=19$m=65536,t=4,p=1$MW41SUs0SGlTb2p0REdtSQ$SOd8t+2waGsR/5puwgdupPtDzVBIEfboedQf3HCORVI', 'pemilih');

-- ---------------------------------------------------------------------
-- elections : 1 pemilihan aktif, 1 pemilihan draft
-- ---------------------------------------------------------------------
INSERT INTO elections
    (id, election_name, description, start_date, end_date, status, result_published, created_by) VALUES
(1, 'Pemilihan Ketua BEM 2027',
    'Pemilihan ketua BEM periode 2027 (data demo).',
    '2026-12-14 00:00:00', '2026-12-21 23:59:59', 'active', 0, 1),
(2, 'Pemilihan Ketua Himpunan 2027',
    'Pemilihan ketua himpunan, masih draft (data demo).',
    '2027-01-10 08:00:00', '2027-01-17 17:00:00', 'draft', 0, 1);

-- ---------------------------------------------------------------------
-- candidates
-- ---------------------------------------------------------------------
INSERT INTO candidates
    (id, election_id, candidate_number, candidate_name, vision, mission) VALUES
(1, 1, 1, 'Rina Maharani',  'BEM yang terbuka dan transparan.',  'Laporan kegiatan rutin; forum aspirasi bulanan.'),
(2, 1, 2, 'Fajar Nugraha',  'BEM yang kolaboratif dan inovatif.', 'Kerja sama lintas organisasi; digitalisasi layanan.'),
(3, 1, 3, 'Gita Permata',   'BEM yang peduli dan berdampak.',    'Program pengabdian masyarakat; beasiswa komunitas.'),
(4, 2, 1, 'Hendra Wijaya',  'Himpunan yang solid.',              'Kegiatan akademik dan pelatihan rutin.'),
(5, 2, 2, 'Intan Safitri',  'Himpunan yang aktif dan inklusif.', 'Mentoring angkatan baru; lomba antar-himpunan.');

-- ---------------------------------------------------------------------
-- election_voters : hak pilih (issue #1)
--   Pemilihan 1 : pemilih1..pemilih4 BERHAK.
--   pemilih5 (user 6) SENGAJA tidak didaftarkan, untuk menguji bahwa
--   akun yang tidak terdaftar ditolak saat mencoba memilih.
--   Pemilihan 2 : belum ada pemilih (masih draft).
-- ---------------------------------------------------------------------
INSERT INTO election_voters (election_id, user_id, has_voted, assigned_by) VALUES
(1, 2, 0, 1),
(1, 3, 0, 1),
(1, 4, 0, 1),
(1, 5, 0, 1);

-- ---------------------------------------------------------------------
-- election_audit_heads : kepala rantai hash tiap pemilihan
--   last_hash awal = SHA-256 dari teks "GENESIS":
--   901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a
--   hash_chain.php HARUS memakai nilai awal yang sama.
--   Tidak ada data votes di seed; suara pertama dibuat lewat aplikasi.
-- ---------------------------------------------------------------------
INSERT INTO election_audit_heads (election_id, last_sequence, last_hash) VALUES
(1, 0, '901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a'),
(2, 0, '901131d838b17aac0f7885b81e03cbdc9f5157a00343d30ab22083685ed1416a');

-- ---------------------------------------------------------------------
-- audit_logs : contoh catatan awal
-- ---------------------------------------------------------------------
INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES
(1, 'election_create', 'election', 1, 'Admin membuat pemilihan Ketua BEM 2027', '127.0.0.1'),
(1, 'voter_assign',    'election', 1, 'Admin mendaftarkan 4 pemilih ke pemilihan 1', '127.0.0.1'),
(1, 'election_create', 'election', 2, 'Admin membuat pemilihan Ketua Himpunan 2027 (draft)', '127.0.0.1');
