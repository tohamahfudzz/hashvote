-- Migrasi 005: mengisi username_unik akun yang dibuat setelah migrasi 004
-- tetapi sebelum form pendaftaran memakai username_unik (masih NULL).
-- Pola user_<id> dipakai karena id tidak pernah kembar.

UPDATE users
   SET username_unik = CONCAT('user_', id)
 WHERE username_unik IS NULL;