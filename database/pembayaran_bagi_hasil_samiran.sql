-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 02, 2026 at 02:43 AM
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
-- Table structure for table `pembayaran_bagi_hasil_samiran`
--

CREATE TABLE `pembayaran_bagi_hasil_samiran` (
  `id` bigint UNSIGNED NOT NULL,
  `bagi_hasil_id` bigint UNSIGNED NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `nominal_bayar` decimal(14,2) NOT NULL DEFAULT '0.00',
  `metode_bayar` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Kas Tunai',
  `referensi_bukti` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bukti_pembayaran` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan` text COLLATE utf8mb4_unicode_ci,
  `admin_nama` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pembayaran_bagi_hasil_samiran`
--

INSERT INTO `pembayaran_bagi_hasil_samiran` (`id`, `bagi_hasil_id`, `tanggal_bayar`, `nominal_bayar`, `metode_bayar`, `catatan`, `admin_nama`, `created_at`) VALUES
(1, 1, '2026-11-30', '14305385.00', 'Transfer Bank', '[Ref: TRS-123]', 'superadminsalam', '2026-11-30 07:18:08');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `pembayaran_bagi_hasil_samiran`
--
ALTER TABLE `pembayaran_bagi_hasil_samiran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_bh_id` (`bagi_hasil_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `pembayaran_bagi_hasil_samiran`
--
ALTER TABLE `pembayaran_bagi_hasil_samiran`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
