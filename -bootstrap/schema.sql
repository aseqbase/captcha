-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: %%DATABASE%%:3306
-- Generation Time: Dec 02, 2026 at 08:00 PM
-- Server version: 10.5.27-MariaDB
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";

START TRANSACTION;

SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
;
/*!40101 SET NAMES utf8mb4 */;
;

--
-- Database: `%%DATABASE%%`
--
CREATE DATABASE IF NOT EXISTS `%%DATABASE%%` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `%%DATABASE%%`;

-- --------------------------------------------------------

--
-- Table structure for table `%%PREFIX%%Captcha_Config`
--

CREATE TABLE IF NOT EXISTS `%%PREFIX%%Captcha_Config` (
    `Id` int(11) NOT NULL AUTO_INCREMENT,
    `Name` varchar(255) NOT NULL,
    `Title` varchar(255) DEFAULT NULL,
    `Description` text DEFAULT NULL,
    `IsActive` tinyint(1) DEFAULT 1,
    `AllowedChars` text DEFAULT NULL COMMENT 'JSON array of allowed Unicode characters',
    `CaptchaType` varchar(50) DEFAULT 'image' COMMENT 'image, math, text',
    `Width` int(11) DEFAULT 200,
    `Height` int(11) DEFAULT 80,
    `FontSize` int(11) DEFAULT 30,
    `NoiseLevel` int(11) DEFAULT 3 COMMENT '0-5',
    `DistortionLevel` int(11) DEFAULT 2 COMMENT '0-3',
    `Length` int(11) DEFAULT 5,
    `ExpiryMinutes` int(11) DEFAULT 10,
    `BackgroundColor` text DEFAULT NULL COMMENT 'JSON array of RGB values',
    `TextColor` text DEFAULT NULL COMMENT 'JSON array of RGB values',
    `FontPath` varchar(500) DEFAULT NULL,
    `CaseSensitive` tinyint(1) DEFAULT 0,
    `CreateTime` datetime NOT NULL DEFAULT current_timestamp(),
    `UpdateTime` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    `Status` tinyint DEFAULT 1,
    PRIMARY KEY (`Id`),
    UNIQUE KEY `unique_name` (`Name`)
) ENGINE = InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `%%PREFIX%%Captcha_Target`
--

CREATE TABLE IF NOT EXISTS `%%PREFIX%%Captcha_Target` (
    `Id` int(11) NOT NULL AUTO_INCREMENT,
    `ConfigId` int(11) NOT NULL,
    `TargetType` enum('selector','url','global') NOT NULL DEFAULT 'selector',
    `TargetValue` text NOT NULL COMMENT 'CSS selector, URL pattern, or empty for global',
    `Priority` int(11) DEFAULT 0,
    `IsActive` tinyint(1) DEFAULT 1,
    `CreateTime` datetime NOT NULL DEFAULT current_timestamp(),
    `UpdateTime` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    `Status` tinyint DEFAULT 1,
    PRIMARY KEY (`Id`),
    KEY `idx_config_active` (`ConfigId`, `IsActive`),
    KEY `idx_target_type` (`TargetType`),
    CONSTRAINT `fk_captcha_target_config` FOREIGN KEY (`ConfigId`) REFERENCES `%%PREFIX%%Captcha_Config` (`Id`) ON DELETE CASCADE
) ENGINE = InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `%%PREFIX%%Captcha_Session`
--

CREATE TABLE IF NOT EXISTS `%%PREFIX%%Captcha_Session` (
    `Id` varchar(64) NOT NULL,
    `ConfigId` int(11) NOT NULL,
    `Code` varchar(255) NOT NULL,
    `IpAddress` varchar(45) DEFAULT NULL,
    `UserAgent` text DEFAULT NULL,
    `CreatedAt` datetime NOT NULL DEFAULT current_timestamp(),
    `ExpiresAt` datetime NOT NULL,
    `IsUsed` tinyint(1) DEFAULT 0,
    `UsedAt` datetime DEFAULT NULL,
    PRIMARY KEY (`Id`),
    KEY `idx_expires` (`ExpiresAt`),
    KEY `idx_ip_code` (`IpAddress`, `Code`),
    KEY `idx_config` (`ConfigId`),
    CONSTRAINT `fk_captcha_session_config` FOREIGN KEY (`ConfigId`) REFERENCES `%%PREFIX%%Captcha_Config` (`Id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Default data for table `%%PREFIX%%Captcha_Config`
--

INSERT IGNORE INTO `%%PREFIX%%Captcha_Config` (`Name`, `Title`, `Description`, `IsActive`, `AllowedChars`, `CaptchaType`, `Width`, `Height`, `FontSize`, `NoiseLevel`, `DistortionLevel`, `Length`, `ExpiryMinutes`, `BackgroundColor`, `TextColor`, `FontPath`, `CaseSensitive`, `Status`) VALUES
('default', 'Default CAPTCHA', 'Default image-based CAPTCHA configuration', 1, '[\"A\",\"B\",\"C\",\"D\",\"E\",\"F\",\"G\",\"H\",\"I\",\"J\",\"K\",\"L\",\"M\",\"N\",\"O\",\"P\",\"Q\",\"R\",\"S\",\"T\",\"U\",\"V\",\"W\",\"X\",\"Y\",\"Z\"]', 'image', 200, 80, 30, 3, 2, 5, 10, '[240,240,240]', '[0,0,0]', NULL, 0, 1);

-- --------------------------------------------------------

--
-- Default data for table `%%PREFIX%%Captcha_Target`
--

INSERT IGNORE INTO `%%PREFIX%%Captcha_Target` (`ConfigId`, `TargetType`, `TargetValue`, `Priority`, `IsActive`, `Status`) VALUES
((SELECT `Id` FROM `%%PREFIX%%Captcha_Config` WHERE `Name` = 'default' LIMIT 1), 'global', '', 0, 1, 1);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
;