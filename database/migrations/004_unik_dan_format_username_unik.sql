-- Migrasi 004: username_unik wajib unik dan sesuai format.
-- Perbandingan tidak membedakan huruf besar-kecil (collation unicode_ci).
-- Kolom masih boleh NULL; NOT NULL baru dipasang setelah form pendaftaran
-- mengisi kolom ini (migrasi berikutnya).

ALTER TABLE users
    ADD UNIQUE KEY uq_users_username_unik (username_unik),
    ADD CONSTRAINT chk_users_username_unik
        CHECK (username_unik IS NULL OR username_unik REGEXP '^[A-Za-z0-9_]{5,32}$');
