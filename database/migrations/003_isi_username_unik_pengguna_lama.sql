-- Migrasi 003: mengisi username_unik untuk akun yang sudah ada.
-- Aturan username_unik: 5-32 karakter, hanya huruf, angka, dan garis bawah.
-- Perlu MySQL 8.0+ atau MariaDB 10.0.5+ (REGEXP_REPLACE).

-- 1. Salin dari username lama: huruf kecil, karakter terlarang jadi "_".
UPDATE users
   SET username_unik = LOWER(LEFT(REGEXP_REPLACE(username, '[^A-Za-z0-9_]', '_'), 32))
 WHERE username_unik IS NULL;

-- 2. Terlalu pendek (< 5 karakter): pakai user_<id>.
UPDATE users
   SET username_unik = CONCAT('user_', id)
 WHERE CHAR_LENGTH(username_unik) < 5;

-- 3. Kembar setelah dibersihkan (mis. "a.b" dan "a_b"): beri akhiran _<id>.
UPDATE users u
  JOIN (
        SELECT username_unik
          FROM users
         GROUP BY username_unik
        HAVING COUNT(*) > 1
       ) d ON d.username_unik = u.username_unik
   SET u.username_unik = CONCAT(LEFT(u.username_unik, 21), '_', u.id);
