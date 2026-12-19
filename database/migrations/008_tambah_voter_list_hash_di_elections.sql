-- Migrasi 008: sidik jari daftar pemilih saat pemilihan diaktifkan.
-- Daftar pemilih terkunci begitu pemilihan diaktifkan; hash-nya disimpan di
-- sini sehingga perubahan diam-diam pada daftar (mis. langsung di database)
-- bisa terdeteksi. Pemilihan lama (sebelum migrasi ini) dibiarkan NULL.

ALTER TABLE elections
    ADD COLUMN voter_list_hash CHAR(64) NULL AFTER result_published;