-- Migrasi 006: username_unik wajib diisi (NOT NULL).
-- Jalankan HANYA setelah register.php versi baru dipasang; versi lama tidak
-- mengisi kolom ini dan pendaftarannya akan gagal.

ALTER TABLE users
    MODIFY COLUMN username_unik VARCHAR(32) NOT NULL;