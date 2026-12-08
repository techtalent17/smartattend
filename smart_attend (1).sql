-- phpMyAdmin SQL Dump
-- version 5.0.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 03:59 AM
-- Server version: 10.4.13-MariaDB
-- PHP Version: 7.4.8

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `smart_attend`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `admin_name` varchar(150) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `user_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Late') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Present',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `user_id`, `attendance_date`, `status`, `created_at`) VALUES
(3, '20502000693', '2026-11-04', 'Present', '2026-11-04 17:59:58'),
(4, '20502000693', '2026-11-05', 'Present', '2026-11-05 08:44:37'),
(5, '20502000693', '2026-11-07', 'Present', '2026-11-07 12:42:18'),
(6, '20502000694', '2026-11-07', 'Present', '2026-11-07 14:11:07'),
(7, '20502000693', '2026-11-08', 'Present', '2026-11-08 12:51:15'),
(8, '20502000693', '2026-11-09', 'Present', '2026-11-09 13:54:21'),
(9, '20502000694', '2026-11-09', 'Present', '2026-11-09 14:02:54'),
(10, '20502000693', '2026-11-10', 'Present', '2026-11-10 16:59:43'),
(11, '20502000693', '2026-11-11', 'Present', '2026-11-11 06:18:33'),
(12, '20502000694', '2026-11-11', 'Present', '2026-11-11 06:24:34'),
(13, '20502000693', '2026-11-12', 'Present', '2026-11-12 15:29:55'),
(14, '20502000693', '2026-11-13', 'Present', '2026-11-13 13:22:33'),
(15, '20502000694', '2026-11-13', 'Present', '2026-11-13 13:58:39'),
(16, '20502000693', '2026-11-14', 'Present', '2026-11-14 12:55:03'),
(17, '20502000694', '2026-11-14', 'Present', '2026-11-14 12:56:38'),
(18, '20502000693', '2026-11-15', 'Present', '2026-11-15 15:51:25'),
(19, '20502000693', '2026-11-16', 'Present', '2026-11-16 17:05:15'),
(20, '20502000693', '2026-11-17', 'Present', '2026-11-17 11:58:55'),
(21, '20502000693', '2026-11-18', 'Present', '2026-11-18 12:27:25'),
(22, '20502000693', '2026-11-19', 'Present', '2026-11-19 06:10:19'),
(23, '20502000694', '2026-11-19', 'Present', '2026-11-19 13:58:34'),
(24, '20502000693', '2026-11-20', 'Present', '2026-11-20 15:46:45'),
(25, '20502000693', '2026-11-27', 'Present', '2026-11-27 15:12:36'),
(26, '20502000693', '2026-11-29', 'Present', '2026-11-29 13:43:52'),
(27, '20502000694', '2026-11-29', 'Present', '2026-11-29 14:11:57'),
(28, '20502000693', '2026-11-30', 'Present', '2026-11-30 03:06:46'),
(29, '20502000694', '2026-11-30', 'Present', '2026-11-30 12:36:11'),
(30, '20502000693', '2026-12-01', 'Present', '2026-12-01 13:43:34'),
(31, '20502000694', '2026-12-01', 'Present', '2026-12-01 13:47:25'),
(32, '20502000693', '2026-12-02', 'Present', '2026-12-02 14:08:53'),
(33, '20502000693', '2026-12-03', 'Present', '2026-12-03 07:07:49'),
(34, '20502000693', '2026-12-04', 'Present', '2026-12-04 12:05:39'),
(35, '20502000693', '2026-12-05', 'Present', '2026-12-05 06:52:07'),
(36, '20502000694', '2026-12-05', 'Present', '2026-12-05 10:58:36'),
(37, '20502000695', '2026-12-05', 'Present', '2026-12-05 17:14:34'),
(38, '20502000693', '2026-12-06', 'Present', '2026-12-06 12:50:05'),
(39, '20502000700', '2026-12-06', 'Present', '2026-12-06 16:53:06');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `user_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `first_name` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_name` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `face_photo` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `user_id`, `first_name`, `last_name`, `email`, `password_hash`, `face_photo`, `role`, `created_at`) VALUES
(2, 'ADMIN001', 'System', 'Admin', 'admin@smartattend.local', '$2y$10$AFacqPf2htmkhUjjptcHNO1VXeg21CvnLVuGRb1Sqjq.zRcrMW2Oa', '', 'admin', '2026-11-02 05:07:19'),
(4, '20502000693', 'Alamin', 'Mia', 'alamin2002.official@gmail.com', '$2y$10$nBkQMWcxmMJGt.OyhhS77.egqWnGPgeS7j.lQkDmPcvfDpBDM309C', '20502000693.jpg', 'user', '2026-11-04 17:58:28'),
(5, '20502000695', 'Abdul', 'Monnaf', 'monnaf99@gmail.com', '$2y$10$hqNxwZnnULPnxQz/15Q0E.KgoXsShrcM6UEIzuQ3vJwFbSpz8MF7m', '', 'user', '2026-11-05 09:17:59'),
(6, '20502000694', 'Sojib', 'Sarder', 'sardersojib87@gmail.com', '$2y$10$eUkn.QMTFmBPHMF6TXvXuu5VBrnO/YzHbPjl1J8y2Sy7w5qyJKq7q', '20502000694.jpg', 'user', '2026-11-07 13:57:55'),
(7, '20502000700', 'Jahangir', 'Alam', 'jahangiralom22officail2005@gmail.com', '$2y$10$eUvokO6q61q6Pe94hYMRjeXmkzLuAsLJi7Uvf0TN5ERj7YTjPcjUy', '20502000700.jpg', 'user', '2026-12-06 16:26:35');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admin_id` (`admin_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_day` (`user_id`,`attendance_date`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `fk_attendance_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
