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
-- Table structure for table `konfigurasi_bagi_hasil_samiran`
--

CREATE TABLE `konfigurasi_bagi_hasil_samiran` (
  `id` int UNSIGNED NOT NULL,
  `nama_pihak` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `peran` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `persentase` decimal(5,2) NOT NULL DEFAULT '0.00',
  `dasar_pendapatan` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'internet_bersih',
  `potongan_operasional_persen` decimal(5,2) NOT NULL DEFAULT '5.00',
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `tanggal_efektif` date DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `konfigurasi_bagi_hasil_samiran`
--

INSERT INTO `konfigurasi_bagi_hasil_samiran` (`id`, `nama_pihak`, `peran`, `persentase`, `dasar_pendapatan`, `potongan_operasional_persen`, `status`, `tanggal_efektif`, `keterangan`, `created_at`, `updated_at`) VALUES
(1, 'Bagi Hasil Penarik / Kolektor', 'Penarik Lapangan', '20.00', 'internet_bersih', '5.00', 'aktif', NULL, 'Alokasi bagi hasil penarik setelah dipotong alokasi operasional 5%', '2026-11-30 02:58:14', '2026-11-30 02:58:14'),
(2, 'Kas Pengelola SAMIRAN / UKOOMED', 'Pengelola Inti', '80.00', 'internet_bersih', '5.00', 'aktif', NULL, 'Alokasi pengelola internal setelah dipotong operasional 5%', '2026-11-30 02:58:14', '2026-11-30 02:58:14');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `konfigurasi_bagi_hasil_samiran`
--
ALTER TABLE `konfigurasi_bagi_hasil_samiran`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `konfigurasi_bagi_hasil_samiran`
--
ALTER TABLE `konfigurasi_bagi_hasil_samiran`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
