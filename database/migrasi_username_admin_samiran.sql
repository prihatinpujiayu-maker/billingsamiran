-- Pertahankan satu akun login utama Billing Samiran: adminsamiran.
-- Jalankan pada database billingsamiran setelah memastikan akun ini aktif
-- dan dapat digunakan untuk login. Jika akun utama tidak ada, DELETE di bawah
-- tidak menghapus akun apa pun.

SELECT id, username, role, wilayah
FROM users
ORDER BY id;

SET @jumlah_akun_utama_samiran := (
    SELECT COUNT(*) FROM users WHERE username = 'adminsamiran'
);

START TRANSACTION;

DELETE FROM users
WHERE username <> 'adminsamiran'
  AND @jumlah_akun_utama_samiran = 1;

COMMIT;

SELECT id, username, role, wilayah
FROM users
ORDER BY id;
