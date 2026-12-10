-- Jalankan satu kali pada database `billingsamiran` sebelum versi aplikasi
-- yang memakai nama tabel bersufiks `_samiran` dipasang.
-- RENAME TABLE mempertahankan isi dan struktur tabel, termasuk indeks serta relasi.
-- Pastikan backup tersedia sebelum menjalankan migrasi ini.

RENAME TABLE
    `billingsamiran`.`bagi_hasil_periode_salam` TO `billingsamiran`.`bagi_hasil_periode_samiran`,
    `billingsamiran`.`bagi_hasil_snapshot_riwayat_salam` TO `billingsamiran`.`bagi_hasil_snapshot_riwayat_samiran`,
    `billingsamiran`.`diskon_pelanggan_salam` TO `billingsamiran`.`diskon_pelanggan_samiran`,
    `billingsamiran`.`konfigurasi_bagi_hasil_salam` TO `billingsamiran`.`konfigurasi_bagi_hasil_samiran`,
    `billingsamiran`.`pelanggan_detail_salam` TO `billingsamiran`.`pelanggan_detail_samiran`,
    `billingsamiran`.`pelanggan_salam` TO `billingsamiran`.`pelanggan_samiran`,
    `billingsamiran`.`pembayaran_bagi_hasil_salam` TO `billingsamiran`.`pembayaran_bagi_hasil_samiran`,
    `billingsamiran`.`riwayat_paket_salam` TO `billingsamiran`.`riwayat_paket_samiran`,
    `billingsamiran`.`tagihan_salam` TO `billingsamiran`.`tagihan_samiran`,
    `billingsamiran`.`transaksi_keuangan_salam` TO `billingsamiran`.`transaksi_keuangan_samiran`;
