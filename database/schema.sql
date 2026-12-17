-- =====================================================================
-- HashVote - database/schema.sql
-- Database : hashvote_db
-- Engine   : InnoDB (transaksi + row locking)
-- Cara pakai (phpMyAdmin): buat database hashvote_db, pilih database
-- tersebut, lalu Import file ini.
-- Catatan  : DROP TABLE di bawah hanya untuk memudahkan import ulang
--            saat pengembangan. HAPUS bagian itu jika sudah ada data asli.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS hashvote_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE hashvote_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TRIGGER IF EXISTS trg_votes_no_update;
DROP TRIGGER IF EXISTS trg_votes_no_delete;
DROP TRIGGER IF EXISTS trg_chain_no_update;
DROP TRIGGER IF EXISTS trg_chain_no_delete;
DROP TABLE IF EXISTS election_audit_heads;
DROP TABLE IF EXISTS vote_hash_chain;
DROP TABLE IF EXISTS votes;
DROP TABLE IF EXISTS election_voters;
DROP TABLE IF EXISTS candidates;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS elections;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. users : akun admin dan pemilih
--    password_hash berisi hasil password_hash(..., PASSWORD_ARGON2ID).
--    Panjang 255 agar cukup untuk hash Argon2id.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(150) NOT NULL,
    username      VARCHAR(50)  NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'pemilih') NOT NULL DEFAULT 'pemilih',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. elections : data pemilihan
--    result_published: hasil baru boleh dilihat pemilih jika = 1
-- ---------------------------------------------------------------------
CREATE TABLE elections (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    election_name    VARCHAR(150) NOT NULL,
    description      TEXT NULL,
    start_date       DATETIME NOT NULL,
    end_date         DATETIME NOT NULL,
    -- [PERUBAHAN dari README] kolom status ini DITAMBAHKAN (belum ada di rancangan tabel README)
    status           ENUM('draft', 'active', 'closed') NOT NULL DEFAULT 'draft',
    -- [PERUBAHAN dari README] kolom result_published ini DITAMBAHKAN; dibutuhkan aturan "hasil sesuai status publikasi"
    result_published TINYINT(1) NOT NULL DEFAULT 0,
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_elections_status (status),
    KEY idx_elections_dates (start_date, end_date),
    CONSTRAINT chk_elections_dates CHECK (end_date > start_date),
    CONSTRAINT fk_elections_created_by FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. candidates : kandidat milik satu pemilihan
--    UNIQUE (id, election_id) dipakai oleh tabel votes agar kandidat
--    yang dipilih DIJAMIN berasal dari pemilihan yang sama.
-- ---------------------------------------------------------------------
CREATE TABLE candidates (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    election_id      INT UNSIGNED NOT NULL,
    candidate_number SMALLINT UNSIGNED NOT NULL,
    candidate_name   VARCHAR(150) NOT NULL,
    vision           TEXT NULL,
    mission          TEXT NULL,
    photo_path       VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_candidates_id_election (id, election_id),
    UNIQUE KEY uq_candidates_number (election_id, candidate_number),
    CONSTRAINT fk_candidates_election FOREIGN KEY (election_id)
        REFERENCES elections (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. election_voters : DAFTAR PEMILIH YANG BERHAK (solusi issue #1)
--    Satu baris = satu user berhak memilih di satu pemilihan.
--    Tidak ada baris = tidak berhak. Hak diberikan admin (assigned_by),
--    BUKAN otomatis saat registrasi.
--    has_voted menandai hak suara sudah terpakai. Waktu memilih sengaja
--    tidak disimpan agar tidak bisa dicocokkan dengan urutan suara.
-- ---------------------------------------------------------------------
CREATE TABLE election_voters (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    election_id INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    -- [PERUBAHAN dari README] hanya has_voted; kolom voted_at (waktu memilih) SENGAJA TIDAK DIBUAT
    -- karena waktu bisa dicocokkan dengan urutan suara sehingga kerahasiaan pilihan bocor
    has_voted   TINYINT(1) NOT NULL DEFAULT 0,
    assigned_by INT UNSIGNED NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_election_voter (election_id, user_id),
    KEY idx_election_voters_user (user_id),
    CONSTRAINT fk_ev_election FOREIGN KEY (election_id)
        REFERENCES elections (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ev_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ev_assigned_by FOREIGN KEY (assigned_by)
        REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. votes : pilihan suara, TANPA identitas pemilih
--    Tidak ada user_id dan tidak ada timestamp.
--    FK gabungan (candidate_id, election_id) memastikan kandidat milik
--    pemilihan yang sama. RESTRICT: pemilihan/kandidat yang sudah punya
--    suara tidak bisa dihapus.
-- ---------------------------------------------------------------------
CREATE TABLE votes (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    election_id  INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_votes_election_candidate (election_id, candidate_id),
    CONSTRAINT fk_votes_election FOREIGN KEY (election_id)
        REFERENCES elections (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_votes_candidate FOREIGN KEY (candidate_id, election_id)
        REFERENCES candidates (id, election_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. vote_hash_chain : rantai hash SHA-256 untuk setiap suara
--    record_hash = SHA256(payload + previous_hash)
--    Suara pertama memakai previous_hash = 'GENESIS' (diisi 64 karakter
--    hash dari string GENESIS, atau sesuai keputusan di hash_chain.php).
--    payload TIDAK boleh memuat identitas pemilih.
-- ---------------------------------------------------------------------
CREATE TABLE vote_hash_chain (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    election_id   INT UNSIGNED NOT NULL,
    vote_id       BIGINT UNSIGNED NOT NULL,
    sequence_no   INT UNSIGNED NOT NULL,
    payload       TEXT NOT NULL,
    previous_hash CHAR(64) NOT NULL,
    record_hash   CHAR(64) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chain_vote (vote_id),
    UNIQUE KEY uq_chain_sequence (election_id, sequence_no),
    UNIQUE KEY uq_chain_hash (record_hash),
    CONSTRAINT fk_chain_election FOREIGN KEY (election_id)
        REFERENCES elections (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_chain_vote FOREIGN KEY (vote_id)
        REFERENCES votes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. election_audit_heads : posisi dan hash terakhir tiap rantai
--    Satu baris per pemilihan. Dikunci (SELECT ... FOR UPDATE) saat
--    menyimpan suara agar sequence tidak bentrok.
-- ---------------------------------------------------------------------
CREATE TABLE election_audit_heads (
    election_id   INT UNSIGNED NOT NULL,
    last_sequence INT UNSIGNED NOT NULL DEFAULT 0,
    last_hash     CHAR(64) NOT NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (election_id),
    CONSTRAINT fk_heads_election FOREIGN KEY (election_id)
        REFERENCES elections (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. audit_logs : catatan aktivitas sistem (login, assign pemilih, dll)
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(100) NOT NULL,
    entity_type VARCHAR(50)  NULL,
    entity_id   INT UNSIGNED NULL,
    description VARCHAR(255) NULL,
    ip_address  VARCHAR(45)  NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user (user_id),
    KEY idx_audit_action (action),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Trigger: suara dan rantai hash tidak boleh diubah atau dihapus
-- (README: "Jangan memperbolehkan perubahan langsung terhadap suara").
-- Di phpMyAdmin, bagian DELIMITER ini dapat diimport apa adanya.
-- ---------------------------------------------------------------------
DELIMITER $$

CREATE TRIGGER trg_votes_no_update BEFORE UPDATE ON votes
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Suara tidak boleh diubah';
END$$

CREATE TRIGGER trg_votes_no_delete BEFORE DELETE ON votes
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Suara tidak boleh dihapus';
END$$

CREATE TRIGGER trg_chain_no_update BEFORE UPDATE ON vote_hash_chain
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rantai hash tidak boleh diubah';
END$$

CREATE TRIGGER trg_chain_no_delete BEFORE DELETE ON vote_hash_chain
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rantai hash tidak boleh dihapus';
END$$

DELIMITER ;
