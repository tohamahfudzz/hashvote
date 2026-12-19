-- Migrasi 001: tabel pencatat migrasi.
-- Setiap file migrasi yang sudah dijalankan runner.php dicatat di sini,
-- sehingga file yang sama tidak dijalankan dua kali.

CREATE TABLE IF NOT EXISTS migrations (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    filename     VARCHAR(190) NOT NULL,
    checksum     CHAR(64)     NOT NULL,                -- SHA-256 isi file saat dijalankan
    execution_ms INT UNSIGNED NOT NULL DEFAULT 0,
    executed_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_migrations_filename (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
