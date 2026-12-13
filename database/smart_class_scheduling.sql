-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 16, 2026 at 04:06 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `smart_class_scheduling`
--

-- --------------------------------------------------------

--
-- Table structure for table `academic_years`
--

CREATE TABLE `academic_years` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('UPCOMING','ACTIVE','CLOSED') NOT NULL DEFAULT 'UPCOMING',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `academic_years`
--

INSERT INTO `academic_years` (`id`, `academic_year`, `start_date`, `end_date`, `status`, `created_at`) VALUES
(1, '2026-2027', '2026-08-01', '2027-07-31', 'ACTIVE', '2026-09-25 09:07:00');

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `module` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `action`, `module`, `description`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 02:11:41'),
(2, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 02:12:46'),
(3, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 02:12:51'),
(4, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 04:52:58'),
(5, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 04:53:04'),
(6, 1, 'ASSIGN', 'PROGRAM_SUBJECTS', 'Assigned subject ENG 101 - Purposive Communication to program BSBA (Bachelor of Science in Business Administration), Year 4, 1st Semester.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 06:53:20'),
(7, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-02 08:47:23'),
(8, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 06:04:13'),
(9, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 06:35:53'),
(10, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 08:02:52'),
(11, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 08:04:38'),
(12, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 08:12:09'),
(13, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-05 08:27:16'),
(14, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-06 02:05:59'),
(15, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-06 02:16:59'),
(16, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt for username: sdfgsdgs', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-06 02:23:16'),
(17, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-06 02:29:48'),
(18, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-06 02:39:52'),
(19, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 04:45:11'),
(20, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 04:51:15'),
(21, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 05:05:01'),
(22, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 05:16:54'),
(23, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 06:51:35'),
(24, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 06:52:19'),
(25, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 07:16:43'),
(26, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 08:29:21'),
(27, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-07 09:08:18'),
(28, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 01:58:51'),
(29, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 01:58:58'),
(30, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:35:07'),
(31, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:53:10'),
(32, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:53:13'),
(33, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt for username: \' OR \'1\'=\'1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:57:42'),
(34, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt for username: \' OR 1=1 --', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:57:49'),
(35, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt for username: admin\' --', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:57:56'),
(36, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt for username: admin\' OR \'1\'=\'1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 02:58:12'),
(37, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:04:06'),
(38, 1, 'LOGIN_FAILED', 'AUTH', 'Invalid password entered for the account.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:06:33'),
(39, NULL, 'SECURITY_ALERT', 'SQL_INJECTION', 'Possible SQL injection input detected during authentication. Attempt was processed using a prepared statement.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:07:03'),
(40, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt. Username was not found.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:07:03'),
(41, NULL, 'SECURITY_ALERT', 'SQL_INJECTION', 'Possible SQL injection input detected during authentication. Attempt was processed using a prepared statement.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:07:28'),
(42, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt. Username was not found.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:07:28'),
(43, NULL, 'SECURITY_ALERT', 'SQL_INJECTION', 'Possible SQL injection input detected during authentication. Attempt was processed using a prepared statement.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:08:18'),
(44, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt. Username was not found.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:08:18'),
(45, NULL, 'SECURITY_ALERT', 'SQL_INJECTION', 'Possible SQL injection input detected during authentication. Attempt was processed using a prepared statement.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:08:33'),
(46, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt. Username was not found.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:08:33'),
(47, NULL, 'LOGIN_FAILED', 'AUTH', 'Failed login attempt. Username was not found.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:09:04'),
(48, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:09:26'),
(49, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:09:32'),
(50, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:13:25'),
(51, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 03:20:10'),
(52, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 04:27:07'),
(53, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 04:46:48'),
(54, 1, 'CREATE', 'USERS', 'Created user account \"mark101\" and linked an instructor profile.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:11:26'),
(55, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:14'),
(56, NULL, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:21'),
(57, NULL, 'LOGOUT', 'AUTH', 'Mark C Boncolmo logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:26'),
(58, NULL, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:34'),
(59, NULL, 'LOGOUT', 'AUTH', 'Mark C Boncolmo logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:42'),
(60, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 05:14:49'),
(61, 1, 'UPDATE', 'USERS', 'Updated user account \"admin\".', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:33:51'),
(62, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:33:53'),
(63, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:33:59'),
(64, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:35:54'),
(65, 1, 'LOGIN_FAILED', 'AUTH', 'Invalid password entered for the account.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:35:59'),
(66, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:36:08'),
(67, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:37:39'),
(68, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:37:44'),
(69, 1, 'ASSIGN', 'PROGRAM_SUBJECTS', 'Assigned subject IT 102 - Computer Programming to program BSIT (Bachelor of Science in Information Technology), Year 1, 1st Semester.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 06:58:10'),
(70, 1, 'CREATE', 'USERS', 'Created user account \"marco\".', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:46:36'),
(71, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:46:51'),
(72, NULL, 'LOGIN_FAILED', 'AUTH', 'Invalid password entered for the account.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:46:55'),
(73, NULL, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:46:59'),
(74, NULL, 'LOGOUT', 'AUTH', 'maro polo logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:47:09'),
(75, 1, 'LOGIN_FAILED', 'AUTH', 'Invalid password entered for the account.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:47:14'),
(76, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 07:47:19'),
(77, 1, 'ASSIGN', 'PROGRAM_SUBJECTS', 'Assigned subject MATH 101 - Mathematics in the Modern World to program BSBA (Bachelor of Science in Business Administration), Year 2, 1st Semester.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:09:15'),
(78, 1, 'UPDATE', 'USERS', 'Updated user account \"admin\".', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:16:04'),
(79, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:16:26'),
(80, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:16:32'),
(81, 1, 'UPDATE', 'USERS', 'Updated user account \"admin\".', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:16:48'),
(82, 1, 'LOGOUT', 'AUTH', 'Scheduling Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:16:54'),
(83, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:17:00'),
(84, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-08 08:53:36'),
(85, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 00:12:30'),
(86, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 01:19:52'),
(87, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 04:23:37'),
(88, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 04:47:47'),
(89, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 05:51:24'),
(90, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 08:07:40'),
(91, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 08:08:09'),
(92, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-09 08:08:38'),
(93, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-19 07:46:00'),
(94, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', '2026-10-19 07:48:26'),
(95, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-11-03 01:43:28'),
(96, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-11-03 01:55:22'),
(97, 1, 'LOGIN_SUCCESS', 'AUTH', 'User successfully logged in.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-13 00:53:37'),
(98, 1, 'LOGOUT', 'AUTH', 'Administrator logged out of the system.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-13 01:03:05');

-- --------------------------------------------------------

--
-- Table structure for table `instructors`
--

CREATE TABLE `instructors` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `employee_number` varchar(50) DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `employment_status` enum('FULL_TIME','PART_TIME','CONTRACTUAL') NOT NULL DEFAULT 'FULL_TIME',
  `status` enum('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `instructor_availability`
--

CREATE TABLE `instructor_availability` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `instructor_id` bigint(20) UNSIGNED NOT NULL,
  `day_of_week` enum('MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY','SATURDAY','SUNDAY') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `availability` enum('AVAILABLE','UNAVAILABLE') NOT NULL DEFAULT 'AVAILABLE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` enum('INFO','WARNING','SUCCESS','DANGER') NOT NULL DEFAULT 'INFO',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `programs`
--

CREATE TABLE `programs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `program_code` varchar(30) NOT NULL,
  `program_name` varchar(200) NOT NULL,
  `department` varchar(150) DEFAULT NULL,
  `degree_type` varchar(50) DEFAULT NULL,
  `duration` varchar(30) DEFAULT NULL,
  `section_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `programs`
--

INSERT INTO `programs` (`id`, `program_code`, `program_name`, `department`, `degree_type`, `duration`, `section_count`, `description`, `status`, `created_at`) VALUES
(1, 'BSIT', 'Bachelor of Science in Information Technology', 'Information Technology', 'Bachelor\'s', '4 Years', 2, '{\"degree_type\":\"Bachelor\'s\",\"duration\":\"4 Years\",\"section_count\":0,\"description\":\"\"}', 'ACTIVE', '2026-09-25 09:07:00'),
(2, 'BSBA', 'Bachelor of Science in Business Administration', 'Business Administration', 'Bachelor\'s', '4 Years', 1, '{\"degree_type\":\"Bachelor\'s\",\"duration\":\"4 Years\",\"section_count\":5,\"description\":\"\"}', 'ACTIVE', '2026-09-25 09:07:00'),
(3, 'BSHM', 'Bachelor of Science in Hospitality Management', 'Hospitality Management', 'Bachelor\'s', '4 Years', 0, '{\"degree_type\":\"Bachelor\'s\",\"duration\":\"4 Years\",\"section_count\":0,\"description\":\"\"}', 'ACTIVE', '2026-09-25 09:07:00'),
(4, 'BEED', 'Bachelors of Science in Elementary Education', 'Education', 'Bachelor\'s', '4 Years', 0, '{\"degree_type\":\"Bachelor\'s\",\"duration\":\"4 Years\",\"section_count\":10,\"description\":\"\"}', 'ACTIVE', '2026-09-30 01:44:01');

-- --------------------------------------------------------

--
-- Table structure for table `program_subjects`
--

CREATE TABLE `program_subjects` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `program_id` bigint(20) UNSIGNED NOT NULL,
  `subject_id` bigint(20) UNSIGNED NOT NULL,
  `year_level_id` bigint(20) UNSIGNED DEFAULT NULL,
  `semester_number` enum('1ST','2ND','SUMMER') DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `program_subjects`
--

INSERT INTO `program_subjects` (`id`, `program_id`, `subject_id`, `year_level_id`, `semester_number`) VALUES
(1, 2, 4, 4, '1ST'),
(2, 1, 2, 1, '1ST'),
(3, 2, 3, 2, '1ST');

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `room_code` varchar(50) NOT NULL,
  `room_name` varchar(150) NOT NULL,
  `building` varchar(150) DEFAULT NULL,
  `floor` varchar(50) DEFAULT NULL,
  `room_type` enum('CLASSROOM','LABORATORY','SPECIAL') NOT NULL DEFAULT 'CLASSROOM',
  `capacity` int(11) NOT NULL DEFAULT 0,
  `equipment` text DEFAULT NULL,
  `status` enum('AVAILABLE','UNAVAILABLE','MAINTENANCE') NOT NULL DEFAULT 'AVAILABLE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`id`, `room_code`, `room_name`, `building`, `floor`, `room_type`, `capacity`, `equipment`, `status`, `created_at`) VALUES
(1, 'LAB A', 'Lab A', 'Main Building', 'Ground Floor', 'LABORATORY', 41, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(2, 'LAB B', 'Lab B', 'Main Building', 'Ground Floor', 'LABORATORY', 28, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(3, 'EE LAB', 'Electrical Engineering Lab', 'Main Building', 'Ground Floor', 'LABORATORY', 35, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(4, '101', 'Room 101', 'Main Building', 'Ground Floor', 'CLASSROOM', 49, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(5, 'NR101', 'NR101', 'Main Building', 'Ground Floor', 'CLASSROOM', 62, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(6, 'NR102', 'NR102', 'Main Building', 'Ground Floor', 'CLASSROOM', 63, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(7, '201', 'Room 201', 'Main Building', 'Second Floor', 'CLASSROOM', 59, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(8, '202', 'Room 202', 'Main Building', 'Second Floor', 'CLASSROOM', 50, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(9, '203', 'Room 203', 'Main Building', 'Second Floor', 'CLASSROOM', 53, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(10, '204', 'Room 204', 'Main Building', 'Second Floor', 'CLASSROOM', 50, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(11, '205', 'Room 205', 'Main Building', 'Second Floor', 'CLASSROOM', 51, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(12, 'CHEM LAB', 'Chemistry Lab', 'Main Building', 'Second Floor', 'LABORATORY', 47, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(13, 'PHYSICS LAB', 'Physics Lab', 'Main Building', 'Second Floor', 'LABORATORY', 27, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(14, 'AVR', 'Audio-Visual Room', 'Main Building', 'Third Floor', 'SPECIAL', 80, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(15, '501', 'Room 501', 'Main Building', 'Fourth Floor', 'CLASSROOM', 60, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(16, '502', 'Room 502', 'Main Building', 'Fourth Floor', 'CLASSROOM', 60, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(17, '503', 'Room 503', 'Main Building', 'Fourth Floor', 'CLASSROOM', 60, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(18, '504', 'Room 504', 'Main Building', 'Fourth Floor', 'CLASSROOM', 71, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(19, '505', 'Room 505', 'Main Building', 'Fourth Floor', 'CLASSROOM', 51, NULL, 'AVAILABLE', '2026-09-25 09:07:00'),
(20, '506', 'Room 506', 'Main Building', 'Fourth Floor', 'CLASSROOM', 60, NULL, 'AVAILABLE', '2026-09-25 09:07:00');

CREATE TABLE `room_availability` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_id` bigint(20) UNSIGNED NOT NULL,
  `day_of_week` varchar(100) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `availability` varchar(100) NOT NULL DEFAULT 'AVAILABLE',
  PRIMARY KEY (`id`),
  KEY `idx_room_availability_room_day` (`room_id`, `day_of_week`),
  CONSTRAINT `fk_room_availability_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `academic_year_id` bigint(20) UNSIGNED NOT NULL,
  `semester_id` bigint(20) UNSIGNED NOT NULL,
  `section_id` bigint(20) UNSIGNED NOT NULL,
  `subject_id` bigint(20) UNSIGNED NOT NULL,
  `instructor_id` bigint(20) UNSIGNED NOT NULL,
  `room_id` bigint(20) UNSIGNED NOT NULL,
  `time_slot_id` bigint(20) UNSIGNED NOT NULL,
  `status` enum('DRAFT','FOR_CHECKING','FOR_REVIEW','APPROVED','PUBLISHED','ARCHIVED') NOT NULL DEFAULT 'DRAFT',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `approved_by` bigint(20) UNSIGNED DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_change_requests`
--

CREATE TABLE `schedule_change_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `requested_by` bigint(20) UNSIGNED NOT NULL,
  `reason` text NOT NULL,
  `proposed_room_id` bigint(20) UNSIGNED DEFAULT NULL,
  `proposed_time_slot_id` bigint(20) UNSIGNED DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_conflicts`
--

CREATE TABLE `schedule_conflicts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `conflict_type` enum('INSTRUCTOR','ROOM','SECTION','TIME_OVERLAP','ROOM_CAPACITY','ROOM_TYPE') NOT NULL,
  `severity` enum('WARNING','CRITICAL') NOT NULL DEFAULT 'CRITICAL',
  `description` text NOT NULL,
  `status` enum('OPEN','RESOLVED','IGNORED') NOT NULL DEFAULT 'OPEN',
  `resolved_by` bigint(20) UNSIGNED DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_history`
--

CREATE TABLE `schedule_history` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `action` enum('CREATED','UPDATED','CHECKED','REVIEWED','APPROVED','PUBLISHED','ARCHIVED') NOT NULL,
  `changed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `old_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_data`)),
  `new_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_data`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `program_id` bigint(20) UNSIGNED NOT NULL,
  `year_level_id` bigint(20) UNSIGNED NOT NULL,
  `section_name` varchar(50) NOT NULL,
  `section_code` varchar(50) NOT NULL,
  `capacity` int(11) NOT NULL DEFAULT 0,
  `status` enum('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`id`, `program_id`, `year_level_id`, `section_name`, `section_code`, `capacity`, `status`, `created_at`) VALUES
(1, 1, 1, 'A', 'BSIT-1A', 40, 'ACTIVE', '2026-09-25 09:07:00'),
(2, 2, 2, 'B', 'BSBA-2B', 25, 'ACTIVE', '2026-09-30 05:38:25'),
(3, 1, 1, 'B', 'BSIT-1B', 25, 'ACTIVE', '2026-10-08 06:55:24');

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `semester_name` enum('1ST SEMESTER','2ND SEMESTER','SUMMER') NOT NULL,
  `status` enum('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`id`, `semester_name`, `status`) VALUES
(1, '1ST SEMESTER', 'ACTIVE'),
(2, '2ND SEMESTER', 'INACTIVE'),
(3, 'SUMMER', 'INACTIVE');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `student_number` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `program_id` bigint(20) UNSIGNED DEFAULT NULL,
  `year_level_id` bigint(20) UNSIGNED DEFAULT NULL,
  `section_id` bigint(20) UNSIGNED DEFAULT NULL,
  `id_card_verified_at` timestamp NULL DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE','GRADUATED','DROPPED') NOT NULL DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_registrations`
--

CREATE TABLE `student_registrations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `student_id` bigint(20) UNSIGNED NOT NULL,
  `academic_year_id` bigint(20) UNSIGNED NOT NULL,
  `semester_id` bigint(20) UNSIGNED NOT NULL,
  `program_id` bigint(20) UNSIGNED NOT NULL,
  `year_level_id` bigint(20) UNSIGNED NOT NULL,
  `section_id` bigint(20) UNSIGNED DEFAULT NULL,
  `enrollment_type` varchar(20) NOT NULL DEFAULT 'REGULAR',
  `status` enum('PENDING','ACTIVE','DROPPED','COMPLETED') NOT NULL DEFAULT 'PENDING',
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_subject_enrollments`
--

CREATE TABLE `student_subject_enrollments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `registration_id` bigint(20) UNSIGNED NOT NULL,
  `subject_id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED DEFAULT NULL,
  `enrollment_status` enum('ENROLLED','DROPPED','COMPLETED','WITHDRAWN') NOT NULL DEFAULT 'ENROLLED',
  `grade` varchar(20) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `enrolled_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `schedule_enrollment_assignments` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` bigint(20) UNSIGNED NOT NULL,
  `schedule_id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_schedule_enrollment_assignment` (`enrollment_id`, `schedule_id`),
  KEY `idx_schedule_assignment_schedule` (`schedule_id`),
  CONSTRAINT `fk_schedule_assignment_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `student_subject_enrollments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_schedule_assignment_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_transfer_credits`
--

CREATE TABLE `student_transfer_credits` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `student_id` bigint(20) UNSIGNED NOT NULL,
  `previous_institution` varchar(200) NOT NULL,
  `previous_subject_code` varchar(50) DEFAULT NULL,
  `previous_subject_name` varchar(200) NOT NULL,
  `previous_units` decimal(4,2) NOT NULL DEFAULT 0.00,
  `previous_grade` varchar(30) DEFAULT NULL,
  `equivalent_subject_id` bigint(20) UNSIGNED DEFAULT NULL,
  `evaluation_status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `evaluation_notes` text DEFAULT NULL,
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `subject_code` varchar(50) NOT NULL,
  `subject_name` varchar(200) NOT NULL,
  `units` decimal(4,2) NOT NULL DEFAULT 0.00,
  `lecture_hours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `laboratory_hours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `room_type` enum('REGULAR','LABORATORY','SPECIAL') NOT NULL DEFAULT 'REGULAR',
  `description` text DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `subject_code`, `subject_name`, `units`, `lecture_hours`, `laboratory_hours`, `room_type`, `description`, `status`, `created_at`) VALUES
(1, 'IT 101', 'Introduction to Computing', 3.00, 3.00, 0.00, 'REGULAR', NULL, 'ACTIVE', '2026-09-25 09:07:00'),
(2, 'IT 102', 'Computer Programming', 3.00, 2.00, 3.00, 'LABORATORY', NULL, 'ACTIVE', '2026-09-25 09:07:00'),
(3, 'MATH 101', 'Mathematics in the Modern World', 3.00, 3.00, 0.00, 'REGULAR', NULL, 'ACTIVE', '2026-09-25 09:07:00'),
(4, 'ENG 101', 'Purposive Communication', 3.00, 3.00, 0.00, 'REGULAR', NULL, 'ACTIVE', '2026-09-25 09:07:00');

-- --------------------------------------------------------

--
-- Table structure for table `subject_prerequisites`
--

CREATE TABLE `subject_prerequisites` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `subject_id` bigint(20) UNSIGNED NOT NULL,
  `prerequisite_subject_id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `time_slots`
--

CREATE TABLE `time_slots` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `day_of_week` enum('MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY','SATURDAY','SUNDAY') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` enum('AVAILABLE','UNAVAILABLE') NOT NULL DEFAULT 'AVAILABLE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `time_slots`
--

INSERT INTO `time_slots` (`id`, `day_of_week`, `start_time`, `end_time`, `status`) VALUES
(1, 'MONDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(2, 'MONDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(3, 'MONDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(4, 'MONDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(5, 'MONDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(6, 'MONDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(7, 'MONDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(8, 'TUESDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(9, 'TUESDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(10, 'TUESDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(11, 'TUESDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(12, 'TUESDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(13, 'TUESDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(14, 'TUESDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(15, 'WEDNESDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(16, 'WEDNESDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(17, 'WEDNESDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(18, 'WEDNESDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(19, 'WEDNESDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(20, 'WEDNESDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(21, 'WEDNESDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(22, 'THURSDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(23, 'THURSDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(24, 'THURSDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(25, 'THURSDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(26, 'THURSDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(27, 'THURSDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(28, 'THURSDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(29, 'FRIDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(30, 'FRIDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(31, 'FRIDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(32, 'FRIDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(33, 'FRIDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(34, 'FRIDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(35, 'FRIDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(36, 'MONDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(37, 'MONDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(38, 'MONDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(39, 'TUESDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(40, 'TUESDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(41, 'TUESDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(42, 'WEDNESDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(43, 'WEDNESDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(44, 'WEDNESDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(45, 'THURSDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(46, 'THURSDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(47, 'THURSDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(48, 'FRIDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(49, 'FRIDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(50, 'FRIDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(51, 'SATURDAY', '07:30:00', '08:30:00', 'AVAILABLE'),
(52, 'SATURDAY', '08:30:00', '09:30:00', 'AVAILABLE'),
(53, 'SATURDAY', '09:30:00', '10:30:00', 'AVAILABLE'),
(54, 'SATURDAY', '10:30:00', '11:30:00', 'AVAILABLE'),
(55, 'SATURDAY', '13:00:00', '14:00:00', 'AVAILABLE'),
(56, 'SATURDAY', '14:00:00', '15:00:00', 'AVAILABLE'),
(57, 'SATURDAY', '15:00:00', '16:00:00', 'AVAILABLE'),
(58, 'SATURDAY', '16:00:00', '17:00:00', 'AVAILABLE'),
(59, 'SATURDAY', '17:00:00', '18:00:00', 'AVAILABLE'),
(60, 'SATURDAY', '18:00:00', '19:00:00', 'AVAILABLE'),
(61, 'MONDAY', '11:30:00', '12:30:00', 'AVAILABLE'),
(62, 'TUESDAY', '11:30:00', '12:30:00', 'AVAILABLE'),
(63, 'WEDNESDAY', '11:30:00', '12:30:00', 'AVAILABLE'),
(64, 'THURSDAY', '11:30:00', '12:30:00', 'AVAILABLE'),
(65, 'FRIDAY', '11:30:00', '12:30:00', 'AVAILABLE'),
(66, 'SATURDAY', '11:30:00', '12:30:00', 'AVAILABLE');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `fullname` varchar(150) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('SUPER_ADMIN','SCHEDULING_ADMIN','INSTRUCTOR','STUDENT') NOT NULL,
  `status` enum('ACTIVE','INACTIVE','LOCKED') NOT NULL DEFAULT 'ACTIVE',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_account_claims` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `student_number` varchar(50) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `verification_status` enum('UNVERIFIED','VERIFIED','REJECTED') NOT NULL DEFAULT 'UNVERIFIED',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  KEY `idx_student_account_claim_number` (`student_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `fullname`, `username`, `password_hash`, `role`, `status`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 'Administrator', 'admin', '$2y$10$RjZxq60IHgGpTmsixd3FjOKbBDrgml.BSmKQAig8aEf1alXvrevo2', 'SCHEDULING_ADMIN', 'ACTIVE', '2026-11-13 08:53:37', '2026-09-25 09:07:00', '2026-11-13 00:53:37');

-- --------------------------------------------------------

--
-- Table structure for table `year_levels`
--

CREATE TABLE `year_levels` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `year_number` int(11) NOT NULL,
  `year_name` varchar(50) NOT NULL,
  `period_type` enum('YEAR','MONTH','TERM') NOT NULL DEFAULT 'YEAR'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `year_levels`
--

INSERT INTO `year_levels` (`id`, `year_number`, `year_name`, `period_type`) VALUES
(1, 1, '1st Year', 'YEAR'),
(2, 2, '2nd Year', 'YEAR'),
(3, 3, '3rd Year', 'YEAR'),
(4, 4, '4th Year', 'YEAR');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `academic_years`
--
ALTER TABLE `academic_years`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_academic_year` (`academic_year`),
  ADD KEY `idx_academic_year_status` (`status`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_activity_user` (`user_id`),
  ADD KEY `idx_activity_action` (`action`),
  ADD KEY `idx_activity_module` (`module`);

--
-- Indexes for table `instructors`
--
ALTER TABLE `instructors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_instructor_user` (`user_id`),
  ADD UNIQUE KEY `uk_employee_number` (`employee_number`),
  ADD KEY `idx_instructor_status` (`status`);

--
-- Indexes for table `instructor_availability`
--
ALTER TABLE `instructor_availability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_availability_instructor` (`instructor_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user` (`user_id`),
  ADD KEY `idx_notifications_read` (`is_read`);

--
-- Indexes for table `programs`
--
ALTER TABLE `programs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_program_code` (`program_code`);

--
-- Indexes for table `program_subjects`
--
ALTER TABLE `program_subjects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_program_subject_program` (`program_id`),
  ADD KEY `idx_program_subject_subject` (`subject_id`),
  ADD KEY `fk_program_subject_year` (`year_level_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_room_code` (`room_code`),
  ADD KEY `idx_room_type` (`room_type`),
  ADD KEY `idx_room_status` (`status`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_schedule_academic_year` (`academic_year_id`),
  ADD KEY `idx_schedule_semester` (`semester_id`),
  ADD KEY `idx_schedule_section` (`section_id`),
  ADD KEY `idx_schedule_subject` (`subject_id`),
  ADD KEY `idx_schedule_instructor` (`instructor_id`),
  ADD KEY `idx_schedule_room` (`room_id`),
  ADD KEY `idx_schedule_timeslot` (`time_slot_id`),
  ADD KEY `idx_schedule_status` (`status`),
  ADD KEY `fk_schedules_created_by` (`created_by`),
  ADD KEY `fk_schedules_approved_by` (`approved_by`);

--
-- Indexes for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_change_schedule` (`schedule_id`),
  ADD KEY `idx_change_requester` (`requested_by`),
  ADD KEY `idx_change_status` (`status`),
  ADD KEY `fk_change_room` (`proposed_room_id`),
  ADD KEY `fk_change_timeslot` (`proposed_time_slot_id`),
  ADD KEY `fk_change_reviewer` (`reviewed_by`);

--
-- Indexes for table `schedule_conflicts`
--
ALTER TABLE `schedule_conflicts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_conflict_schedule` (`schedule_id`),
  ADD KEY `idx_conflict_status` (`status`),
  ADD KEY `fk_conflicts_resolved_by` (`resolved_by`);

--
-- Indexes for table `schedule_history`
--
ALTER TABLE `schedule_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_history_schedule` (`schedule_id`),
  ADD KEY `idx_history_user` (`changed_by`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_section_code` (`section_code`),
  ADD KEY `idx_section_program` (`program_id`),
  ADD KEY `idx_section_year` (`year_level_id`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_semester_name` (`semester_name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_student_number` (`student_number`),
  ADD UNIQUE KEY `uk_student_user` (`user_id`),
  ADD KEY `idx_student_program` (`program_id`),
  ADD KEY `idx_student_year` (`year_level_id`),
  ADD KEY `idx_student_section` (`section_id`);

--
-- Indexes for table `student_registrations`
--
ALTER TABLE `student_registrations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_registration_student` (`student_id`),
  ADD KEY `idx_registration_academic_year` (`academic_year_id`),
  ADD KEY `idx_registration_semester` (`semester_id`),
  ADD KEY `idx_registration_section` (`section_id`),
  ADD KEY `fk_registration_program` (`program_id`),
  ADD KEY `fk_registration_year` (`year_level_id`);

--
-- Indexes for table `student_subject_enrollments`
--
ALTER TABLE `student_subject_enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_registration_subject` (`registration_id`,`subject_id`),
  ADD KEY `idx_enrollment_subject` (`subject_id`),
  ADD KEY `idx_enrollment_schedule` (`schedule_id`),
  ADD KEY `idx_enrollment_status` (`enrollment_status`);

--
-- Indexes for table `student_transfer_credits`
--
ALTER TABLE `student_transfer_credits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_transfer_student` (`student_id`),
  ADD KEY `idx_transfer_equivalent` (`equivalent_subject_id`),
  ADD KEY `idx_transfer_status` (`evaluation_status`),
  ADD KEY `idx_transfer_reviewer` (`reviewed_by`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_subject_code` (`subject_code`),
  ADD KEY `idx_subject_status` (`status`);

--
-- Indexes for table `subject_prerequisites`
--
ALTER TABLE `subject_prerequisites`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_subject_prerequisite` (`subject_id`,`prerequisite_subject_id`),
  ADD KEY `idx_prerequisite_subject` (`prerequisite_subject_id`);

--
-- Indexes for table `time_slots`
--
ALTER TABLE `time_slots`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_time_day` (`day_of_week`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_users_username` (`username`),
  ADD KEY `idx_users_role` (`role`),
  ADD KEY `idx_users_status` (`status`);

--
-- Indexes for table `year_levels`
--
ALTER TABLE `year_levels`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_year_number_period_type` (`year_number`,`period_type`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `academic_years`
--
ALTER TABLE `academic_years`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=99;

--
-- AUTO_INCREMENT for table `instructors`
--
ALTER TABLE `instructors`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `instructor_availability`
--
ALTER TABLE `instructor_availability`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `programs`
--
ALTER TABLE `programs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `program_subjects`
--
ALTER TABLE `program_subjects`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedule_conflicts`
--
ALTER TABLE `schedule_conflicts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedule_history`
--
ALTER TABLE `schedule_history`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `student_registrations`
--
ALTER TABLE `student_registrations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_subject_enrollments`
--
ALTER TABLE `student_subject_enrollments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_transfer_credits`
--
ALTER TABLE `student_transfer_credits`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `subject_prerequisites`
--
ALTER TABLE `subject_prerequisites`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `time_slots`
--
ALTER TABLE `time_slots`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `year_levels`
--
ALTER TABLE `year_levels`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `instructors`
--
ALTER TABLE `instructors`
  ADD CONSTRAINT `fk_instructors_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `student_account_claims`
  ADD CONSTRAINT `fk_student_account_claim_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `instructor_availability`
--
ALTER TABLE `instructor_availability`
  ADD CONSTRAINT `fk_availability_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `program_subjects`
--
ALTER TABLE `program_subjects`
  ADD CONSTRAINT `fk_program_subject_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_program_subject_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_program_subject_year` FOREIGN KEY (`year_level_id`) REFERENCES `year_levels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `fk_schedules_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedules_timeslot` FOREIGN KEY (`time_slot_id`) REFERENCES `time_slots` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  ADD CONSTRAINT `fk_change_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_change_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_change_room` FOREIGN KEY (`proposed_room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_change_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_change_timeslot` FOREIGN KEY (`proposed_time_slot_id`) REFERENCES `time_slots` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `schedule_conflicts`
--
ALTER TABLE `schedule_conflicts`
  ADD CONSTRAINT `fk_conflicts_resolved_by` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_conflicts_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `schedule_history`
--
ALTER TABLE `schedule_history`
  ADD CONSTRAINT `fk_history_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `sections`
--
ALTER TABLE `sections`
  ADD CONSTRAINT `fk_sections_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sections_year` FOREIGN KEY (`year_level_id`) REFERENCES `year_levels` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `fk_students_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_students_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_students_year` FOREIGN KEY (`year_level_id`) REFERENCES `year_levels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `student_registrations`
--
ALTER TABLE `student_registrations`
  ADD CONSTRAINT `fk_registration_academic_year` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_registration_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_registration_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_registration_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_registration_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_registration_year` FOREIGN KEY (`year_level_id`) REFERENCES `year_levels` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `student_subject_enrollments`
--
ALTER TABLE `student_subject_enrollments`
  ADD CONSTRAINT `fk_sse_registration` FOREIGN KEY (`registration_id`) REFERENCES `student_registrations` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sse_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sse_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `student_transfer_credits`
--
ALTER TABLE `student_transfer_credits`
  ADD CONSTRAINT `fk_stc_equivalent_subject` FOREIGN KEY (`equivalent_subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_stc_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_stc_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `subject_prerequisites`
--
ALTER TABLE `subject_prerequisites`
  ADD CONSTRAINT `fk_sp_prerequisite` FOREIGN KEY (`prerequisite_subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sp_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- Bulk-imported instructor teaching assignments.
CREATE TABLE IF NOT EXISTS `instructor_teaching_assignments` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `instructor_id` bigint(20) UNSIGNED NOT NULL,
  `subject_code` varchar(50) NOT NULL,
  `course_label` varchar(100) NOT NULL,
  `block_name` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_instructor_teaching_assignment` (`instructor_id`, `subject_code`, `course_label`, `block_name`),
  KEY `idx_instructor_teaching_assignment_instructor` (`instructor_id`),
  CONSTRAINT `fk_instructor_teaching_assignment_instructor`
    FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
