-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 02, 2026 at 02:42 AM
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
-- Table structure for table `bagi_hasil_periode_samiran`
--

CREATE TABLE `bagi_hasil_periode_samiran` (
  `id` bigint UNSIGNED NOT NULL,
  `periode_awal` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `periode_akhir` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `konfigurasi_id` int UNSIGNED DEFAULT NULL,
  `nama_penerima` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `peran` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dasar_pendapatan_label` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal_pemasukan_kotor` decimal(14,2) NOT NULL DEFAULT '0.00',
  `persen_operasional` decimal(5,2) NOT NULL DEFAULT '5.00',
  `nominal_alokasi_operasional` decimal(14,2) NOT NULL DEFAULT '0.00',
  `nominal_dasar_bersih` decimal(14,2) NOT NULL DEFAULT '0.00',
  `persentase_bagi_hasil` decimal(5,2) NOT NULL DEFAULT '0.00',
  `nominal_bagi_hasil` decimal(14,2) NOT NULL DEFAULT '0.00',
  `nominal_dibayar` decimal(14,2) NOT NULL DEFAULT '0.00',
  `sisa_kewajiban` decimal(14,2) NOT NULL DEFAULT '0.00',
  `status_bayar` enum('Belum Dibayar','Dibayar Sebagian','Sudah Dibayar') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Belum Dibayar',
  `status_persetujuan` enum('Draft','Disetujui','Terkunci') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Disetujui',
  `catatan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bagi_hasil_periode_samiran`
--

INSERT INTO `bagi_hasil_periode_samiran` (`id`, `periode_awal`, `periode_akhir`, `konfigurasi_id`, `nama_penerima`, `peran`, `dasar_pendapatan_label`, `nominal_pemasukan_kotor`, `persen_operasional`, `nominal_alokasi_operasional`, `nominal_dasar_bersih`, `persentase_bagi_hasil`, `nominal_bagi_hasil`, `nominal_dibayar`, `sisa_kewajiban`, `status_bayar`, `status_persetujuan`, `catatan`, `created_at`, `updated_at`) VALUES
(1, '2026-02', '2026-03', 1, 'Bagi Hasil Penarik / Kolektor', 'Penarik Lapangan', 'Penerimaan Internet Bersih (Setelah Op 5%)', '75291500.00', '5.00', '3764575.00', '71526925.00', '20.00', '14305385.00', '14305385.00', '0.00', 'Sudah Dibayar', 'Disetujui', NULL, '2026-11-30 07:18:08', '2026-11-30 07:18:08'),
(2, '2026-02', '2026-03', 2, 'Kas Pengelola SAMIRAN / UKOOMED', 'Pengelola Inti', 'Penerimaan Internet Bersih (Setelah Op 5%)', '75291500.00', '5.00', '3764575.00', '71526925.00', '80.00', '57221540.00', '0.00', '57221540.00', 'Belum Dibayar', 'Disetujui', NULL, '2026-11-30 07:18:08', '2026-11-30 07:18:08');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bagi_hasil_periode_samiran`
--
ALTER TABLE `bagi_hasil_periode_samiran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_periode` (`periode_awal`,`periode_akhir`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bagi_hasil_periode_samiran`
--
ALTER TABLE `bagi_hasil_periode_samiran`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
