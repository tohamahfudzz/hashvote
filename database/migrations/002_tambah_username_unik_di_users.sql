-- Migrasi 002: kolom username_unik di users.
-- Dibuat sendiri oleh pengguna (seperti username Telegram) dan dipakai admin
-- untuk mencari serta mengundang pemilih. Sementara boleh kosong; diisi untuk
-- akun lama di migrasi 003, lalu diberi UNIQUE dan CHECK di migrasi 004.
-- Kolom username yang lama tetap dipakai untuk login.

ALTER TABLE users
    ADD COLUMN username_unik VARCHAR(32) NULL AFTER username;
