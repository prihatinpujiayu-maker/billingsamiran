-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 02, 2026 at 02:41 AM
-- Server version: 8.4.3
-- PHP Version: 8.1.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `billingsamiran`
--

-- --------------------------------------------------------

--
-- Table structure for table `transaksi_keuangan_samiran`
--

CREATE TABLE `transaksi_keuangan_samiran` (
  `id` bigint UNSIGNED NOT NULL,
  `tanggal` date NOT NULL,
  `jenis` enum('pemasukan','pengeluaran') COLLATE utf8mb4_unicode_ci NOT NULL,
  `kategori` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `sumber_transaksi` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `referensi_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pihak_terkait` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `created_by` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `transaksi_keuangan_samiran`
--

INSERT INTO `transaksi_keuangan_samiran` (`id`, `tanggal`, `jenis`, `kategori`, `nominal`, `sumber_transaksi`, `referensi_id`, `pihak_terkait`, `keterangan`, `created_by`, `created_at`, `updated_at`) VALUES
(1, '2026-01-25', 'pemasukan', 'setoran_instalasi', '1100000.00', 'instalasi', 'INST-2026-01', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (8 Pelanggan: Selamet, Dewi, Tujianto, Darmanto, Anisa, Gimar, Sri Sumarni, Tukiyem)', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(2, '2026-01-26', 'pengeluaran', 'bagi_hasil_penarik', '2787890.00', 'bagi_hasil', 'BH-2026-01', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Januari 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(3, '2026-01-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-01', 'Operasional Jaringan & Sistem', '5% operasional periode Januari 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(4, '2026-02-25', 'pemasukan', 'setoran_instalasi', '900000.00', 'instalasi', 'INST-2026-02', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (6 Pelanggan: Nafis, Senen, Teguh, Sugiarti, Jumiyem, Siti Lestari)', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(5, '2026-02-26', 'pengeluaran', 'bagi_hasil_penarik', '2592905.00', 'bagi_hasil', 'BH-2026-02', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Februari 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(6, '2026-02-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-02', 'Operasional Jaringan & Sistem', '5% operasional periode Februari 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(7, '2026-03-25', 'pemasukan', 'setoran_instalasi', '940000.00', 'instalasi', 'INST-2026-03', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (8 Pelanggan: Azis, Suwarno, Sigit, Heri, Riyanto, Doyo, Tri Rahayu, Hadi)', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(8, '2026-03-26', 'pengeluaran', 'bagi_hasil_penarik', '2625000.00', 'bagi_hasil', 'BH-2026-03', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Maret 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(9, '2026-03-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-03', 'Operasional Jaringan & Sistem', '5% operasional periode Maret 2026', 'admin_salam', '2026-11-30 08:07:29', '2026-11-30 08:07:29'),
(10, '2026-04-25', 'pemasukan', 'setoran_instalasi', '1950000.00', 'instalasi', 'INST-2026-04', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (13 Pelanggan: Tri Suyatno, Sitiyah, Suwarti, Mia, Sabar, Manggeh, Denis, Mawardiyanto, Marwiyah, Giono, Ngatimin, Karsi, Ruhmadi)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(11, '2026-04-26', 'pengeluaran', 'bagi_hasil_penarik', '2649920.00', 'bagi_hasil', 'BH-2026-04', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode April 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(12, '2026-04-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-04', 'Operasional Jaringan & Sistem', '5% operasional periode April 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(13, '2026-05-25', 'pemasukan', 'setoran_instalasi', '2200000.00', 'instalasi', 'INST-2026-05', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (16 Pelanggan: Gimu, Abdul, Widodo, Sangkal, Sidosari, Supomo, Andri, Sumarwan, Nurohman, Sutris, Suwarno, Suyadi, Khoirul, Haryono, Nurul, Sunardi)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(14, '2026-05-26', 'pengeluaran', 'bagi_hasil_penarik', '2940350.00', 'bagi_hasil', 'BH-2026-05', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Mei 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(15, '2026-05-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-05', 'Operasional Jaringan & Sistem', '5% operasional periode Mei 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(16, '2026-06-25', 'pemasukan', 'setoran_instalasi', '1150000.00', 'instalasi', 'INST-2026-06', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (8 Pelanggan: Sudar, Iwan, Joko, Deni, Bini, Sumadi, Suprih, Kisnadi)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(17, '2026-06-26', 'pengeluaran', 'bagi_hasil_penarik', '2807700.00', 'bagi_hasil', 'BH-2026-06', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Juni 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(18, '2026-06-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-06', 'Operasional Jaringan & Sistem', '5% operasional periode Juni 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(19, '2026-06-28', 'pengeluaran', 'tenaga_freelance', '310000.00', 'kas_manual', 'FREE-2026-06', 'Eksan (Teknisi / Freelance)', 'Upah Tenaga Freelance / Teknisi (Eksan) periode Juni 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(20, '2026-07-25', 'pemasukan', 'setoran_instalasi', '1350000.00', 'instalasi', 'INST-2026-07', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (12 Pelanggan: Repeater Selamet, Jumali, Prediyanto, Lasito, Sipar, Icsan, Sri Mulyani, Sumadi, Yadi, Sutini, Nurul, Sumiyati)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(21, '2026-07-26', 'pengeluaran', 'bagi_hasil_penarik', '2874830.00', 'bagi_hasil', 'BH-2026-07', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Juli 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(22, '2026-07-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-07', 'Operasional Jaringan & Sistem', '5% operasional periode Juli 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(23, '2026-07-28', 'pengeluaran', 'tenaga_freelance', '2591000.00', 'kas_manual', 'FREE-2026-07', 'Eksan (Teknisi / Freelance)', 'Upah Tenaga Freelance / Teknisi (Eksan) periode Juli 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(24, '2026-08-25', 'pemasukan', 'setoran_instalasi', '1050000.00', 'instalasi', 'INST-2026-08', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (8 Pelanggan: Kari, Slamet, Maryoto, Slamet, Suyadi, Sutar, Suyit, Bandi)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(25, '2026-08-26', 'pengeluaran', 'bagi_hasil_penarik', '3008180.00', 'bagi_hasil', 'BH-2026-08', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode Agustus 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(26, '2026-08-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-08', 'Operasional Jaringan & Sistem', '5% operasional periode Agustus 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(27, '2026-09-25', 'pemasukan', 'setoran_instalasi', '1050000.00', 'instalasi', 'INST-2026-09', 'Pelanggan Baru (Setoran Instalasi)', 'Penyetoran Instalasi (9 Pelanggan: Syaiful, Komariyah, Nano, Darto, Sudarsono, Sujimin, Apti, Nur Suharni, Aji Sarono)', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(28, '2026-09-26', 'pengeluaran', 'bagi_hasil_penarik', '3102400.00', 'bagi_hasil', 'BH-2026-09', 'Penarik / Kolektor Lapangan', 'Bagi hasil penarik periode September 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30'),
(29, '2026-09-27', 'pengeluaran', 'biaya_operasional', '1500000.00', 'operasional', 'OP-2026-09', 'Operasional Jaringan & Sistem', '5% operasional periode September 2026', 'admin_salam', '2026-11-30 08:07:30', '2026-11-30 08:07:30');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `transaksi_keuangan_samiran`
--
ALTER TABLE `transaksi_keuangan_samiran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tanggal` (`tanggal`),
  ADD KEY `idx_jenis_kategori` (`jenis`,`kategori`),
  ADD KEY `idx_sumber` (`sumber_transaksi`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `transaksi_keuangan_samiran`
--
ALTER TABLE `transaksi_keuangan_samiran`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
