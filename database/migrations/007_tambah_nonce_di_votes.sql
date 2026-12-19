-- Migrasi 007: nonce acak per suara.
-- Nonce ikut di-hash di rantai audit tetapi tidak pernah dikirim lewat API,
-- sehingga record_hash tidak bisa dicocokkan dengan kandidat. Suara lama
-- dibiarkan NULL dan tetap terverifikasi dengan format payload lama.

ALTER TABLE votes
    ADD COLUMN nonce CHAR(64) NULL AFTER candidate_id;