# Minimal schema + seed for CI smoke tests only.
# Used via docker-compose.ci.yml (not local docker/mysql/init).

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `Setting` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `value` text DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `User` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `mobile` varchar(32) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `isAdmin` tinyint(1) NOT NULL DEFAULT 0,
  `delay` varchar(64) NOT NULL DEFAULT '0',
  `ussdDelay` int(11) NOT NULL DEFAULT 0,
  `dateAdded` datetime NOT NULL,
  `lastLogin` datetime DEFAULT NULL,
  `lastLoginIP` varchar(64) DEFAULT NULL,
  `devicesLimit` int(11) DEFAULT NULL,
  `contactsLimit` int(11) DEFAULT NULL,
  `apiKey` varchar(64) NOT NULL,
  `apiRateLimitPerMinute` int(11) DEFAULT NULL,
  `apiRateLimitPerDay` int(11) DEFAULT NULL,
  `reportDelivery` tinyint(1) NOT NULL DEFAULT 0,
  `autoRetry` tinyint(1) NOT NULL DEFAULT 0,
  `language` varchar(64) DEFAULT NULL,
  `credits` int(11) DEFAULT NULL,
  `expiryDate` date DEFAULT NULL,
  `smsToEmail` tinyint(1) NOT NULL DEFAULT 0,
  `useProgressiveQueue` tinyint(1) NOT NULL DEFAULT 1,
  `receivedSmsEmail` varchar(191) DEFAULT NULL,
  `sleepTime` varchar(64) DEFAULT NULL,
  `timeZone` varchar(64) NOT NULL DEFAULT 'UTC',
  `webHook` text DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `mobile` (`mobile`),
  UNIQUE KEY `apiKey` (`apiKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Message` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `number` varchar(64) NOT NULL,
  `message` text DEFAULT NULL,
  `deviceID` int(11) DEFAULT NULL,
  `simSlot` int(11) DEFAULT NULL,
  `schedule` bigint(20) DEFAULT NULL,
  `userID` int(11) NOT NULL,
  `groupID` varchar(191) DEFAULT NULL,
  `status` varchar(32) NOT NULL,
  `resultCode` varchar(64) DEFAULT NULL,
  `errorCode` varchar(64) DEFAULT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'sms',
  `attachments` text DEFAULT NULL,
  `prioritize` tinyint(1) NOT NULL DEFAULT 0,
  `retries` int(11) NOT NULL DEFAULT 0,
  `sentDate` datetime NOT NULL,
  `deliveredDate` datetime DEFAULT NULL,
  `expiryDate` datetime DEFAULT NULL,
  PRIMARY KEY (`ID`),
  KEY `userID` (`userID`),
  KEY `status` (`status`),
  KEY `sentDate` (`sentDate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO `Setting` (`name`, `value`) VALUES
  ('default_language', 'English'),
  ('application_title', 'SMS Gateway CI'),
  ('logo_src', 'logo.png')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- password: ci-password
INSERT INTO `User` (
  `name`, `email`, `password`, `isAdmin`, `delay`, `ussdDelay`, `dateAdded`,
  `devicesLimit`, `contactsLimit`, `apiKey`, `reportDelivery`, `autoRetry`,
  `language`, `credits`, `smsToEmail`, `useProgressiveQueue`, `timeZone`
) VALUES (
  'CI User',
  'ci@example.com',
  '$2y$12$Ox9kdoJJ48C/9Ul/Px1/6O3bwGozNBjodzv5pCpL1w.oJGBSY.qE6',
  1,
  '0-5',
  0,
  NOW(),
  5,
  200,
  'ci_test_api_key_0123456789abcdef',
  0,
  0,
  'English',
  NULL,
  0,
  1,
  'UTC'
);

CREATE TABLE IF NOT EXISTS `ApiUsage` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `userID` int(11) NOT NULL,
  `period` enum('minute','day') NOT NULL,
  `bucket` varchar(32) NOT NULL,
  `requestCount` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uq_user_period_bucket` (`userID`,`period`,`bucket`),
  KEY `idx_user_period` (`userID`,`period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `Setting` (`name`, `value`) VALUES
  ('api_rate_limit_enabled', '1'),
  ('default_api_rate_limit_per_minute', '60'),
  ('default_api_rate_limit_per_day', '10000')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

INSERT INTO `Message` (
  `number`, `message`, `deviceID`, `simSlot`, `userID`, `status`, `type`,
  `prioritize`, `retries`, `sentDate`, `deliveredDate`
) VALUES (
  'bKash',
  'Payment of Tk 53.00 to MY GP is successful. Balance Tk 299.63. TrxID CEN2C7EKOU at 23/05/2025 12:54',
  1,
  0,
  1,
  'Received',
  'sms',
  0,
  0,
  '2025-05-23 12:54:28',
  '2025-05-23 12:54:38'
);
