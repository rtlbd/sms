<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
/**
 * Idempotent schema migrations run at container start.
 */
mysqli_report(MYSQLI_REPORT_OFF);

$server = getenv('DB_SERVER') ?: 'db';
$user = getenv('DB_USER') ?: 'app_cloudsms';
$pass = getenv('DB_PASS') ?: 'cloudsms';
$name = getenv('DB_NAME') ?: 'app_cloudsms';

$m = @new mysqli($server, $user, $pass, $name);
if ($m->connect_errno) {
    fwrite(STDERR, "migrate: DB unavailable ({$m->connect_error}); skipping.\n");
    exit(0);
}

function columnExists(mysqli $m, string $table, string $column): bool
{
    $table = $m->real_escape_string($table);
    $column = $m->real_escape_string($column);
    $result = $m->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $result && $result->num_rows > 0;
}

function tableExists(mysqli $m, string $table): bool
{
    $table = $m->real_escape_string($table);
    $result = $m->query("SHOW TABLES LIKE '{$table}'");
    return $result && $result->num_rows > 0;
}

function columnType(mysqli $m, string $table, string $column): ?string
{
    $table = $m->real_escape_string($table);
    $column = $m->real_escape_string($column);
    $result = $m->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if ($result && $row = $result->fetch_assoc()) {
        return strtolower((string)$row['Type']);
    }
    return null;
}

function ensureSetting(mysqli $m, string $name, string $value): void
{
    $stmt = $m->prepare('SELECT ID FROM Setting WHERE name = ? LIMIT 1');
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows === 0) {
        $ins = $m->prepare('INSERT INTO Setting (name, value) VALUES (?, ?)');
        $ins->bind_param('ss', $name, $value);
        $ins->execute();
        $ins->close();
        echo "migrate: setting {$name}={$value}\n";
    }
    $stmt->close();
}

if (!columnExists($m, 'User', 'mobile')) {
    $sql = "ALTER TABLE `User` ADD COLUMN `mobile` VARCHAR(32) NULL DEFAULT NULL AFTER `email`, ADD UNIQUE KEY `mobile` (`mobile`)";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed adding User.mobile: {$m->error}\n");
        exit(1);
    }
    echo "migrate: added User.mobile\n";
} else {
    echo "migrate: User.mobile already present\n";
}

if (!columnExists($m, 'User', 'apiRateLimitPerMinute')) {
    $sql = "ALTER TABLE `User`
            ADD COLUMN `apiRateLimitPerMinute` INT NULL DEFAULT NULL AFTER `apiKey`,
            ADD COLUMN `apiRateLimitPerDay` INT NULL DEFAULT NULL AFTER `apiRateLimitPerMinute`";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed adding User API rate columns: {$m->error}\n");
        exit(1);
    }
    echo "migrate: added User.apiRateLimitPerMinute/Day\n";
} else {
    echo "migrate: User API rate columns already present\n";
}

if (tableExists($m, 'Plan') && !columnExists($m, 'Plan', 'apiRateLimitPerMinute')) {
    $sql = "ALTER TABLE `Plan`
            ADD COLUMN `apiRateLimitPerMinute` INT NULL DEFAULT NULL AFTER `credits`,
            ADD COLUMN `apiRateLimitPerDay` INT NULL DEFAULT NULL AFTER `apiRateLimitPerMinute`";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed adding Plan API rate columns: {$m->error}\n");
        exit(1);
    }
    echo "migrate: added Plan.apiRateLimitPerMinute/Day\n";
} elseif (tableExists($m, 'Plan')) {
    echo "migrate: Plan API rate columns already present\n";
}

if (!tableExists($m, 'ApiUsage')) {
    $sql = "CREATE TABLE `ApiUsage` (
      `ID` INT NOT NULL AUTO_INCREMENT,
      `userID` INT NOT NULL,
      `period` ENUM('minute','day') NOT NULL,
      `bucket` VARCHAR(32) NOT NULL,
      `requestCount` INT NOT NULL DEFAULT 0,
      PRIMARY KEY (`ID`),
      UNIQUE KEY `uq_user_period_bucket` (`userID`,`period`,`bucket`),
      KEY `idx_user_period` (`userID`,`period`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed creating ApiUsage: {$m->error}\n");
        exit(1);
    }
    echo "migrate: created ApiUsage\n";
} else {
    echo "migrate: ApiUsage already present\n";
}

ensureSetting($m, 'api_rate_limit_enabled', '1');
ensureSetting($m, 'default_api_rate_limit_per_minute', '60');
ensureSetting($m, 'default_api_rate_limit_per_day', '10000');
ensureSetting($m, 'backup_schedule_enabled', '0');
ensureSetting($m, 'backup_schedule_hour', '3');
ensureSetting($m, 'backup_keep_count', '14');
ensureSetting($m, 'backup_telegram_send_file', '0');
ensureSetting($m, 'telegram_event_backup', '0');
ensureSetting($m, 'word_filter_enabled', '0');
ensureSetting($m, 'word_filter_mode', 'block');
ensureSetting($m, 'word_filter_admin_bypass', '1');
ensureSetting($m, 'telegram_event_word_filter', '0');

if (!tableExists($m, 'BlockedWord')) {
    $sql = "CREATE TABLE `BlockedWord` (
      `ID` INT NOT NULL AUTO_INCREMENT,
      `word` VARCHAR(191) NOT NULL,
      `matchType` ENUM('contains','whole') NOT NULL DEFAULT 'whole',
      `userID` INT NULL DEFAULT NULL,
      `enabled` TINYINT(1) NOT NULL DEFAULT 1,
      PRIMARY KEY (`ID`),
      KEY `idx_blockedword_user` (`userID`),
      KEY `idx_blockedword_enabled` (`enabled`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed creating BlockedWord: {$m->error}\n");
        exit(1);
    }
    echo "migrate: created BlockedWord\n";
} else {
    echo "migrate: BlockedWord already present\n";
}

if (!columnExists($m, 'User', 'wordFilterMode')) {
    $sql = "ALTER TABLE `User` ADD COLUMN `wordFilterMode` VARCHAR(16) NULL DEFAULT NULL AFTER `apiRateLimitPerDay`";
    if (!$m->query($sql)) {
        fwrite(STDERR, "migrate: failed adding User.wordFilterMode: {$m->error}\n");
        exit(1);
    }
    echo "migrate: added User.wordFilterMode\n";
} else {
    echo "migrate: User.wordFilterMode already present\n";
}

// MimSMS failover stores a "MIM:<trackingId>" marker in Message.resultCode, but the
// original schema defined it as int(11), which silently dropped the marker (so no
// failover message was ever tracked). Widen to VARCHAR so the marker persists.
if (tableExists($m, 'Message')) {
    $resultType = columnType($m, 'Message', 'resultCode');
    if ($resultType !== null && strpos($resultType, 'char') === false && strpos($resultType, 'text') === false) {
        if ($m->query("ALTER TABLE `Message` MODIFY COLUMN `resultCode` VARCHAR(64) NULL DEFAULT NULL")) {
            echo "migrate: widened Message.resultCode to VARCHAR(64)\n";
        } else {
            fwrite(STDERR, "migrate: failed widening Message.resultCode: {$m->error}\n");
            exit(1);
        }
    } else {
        echo "migrate: Message.resultCode already text-typed\n";
    }
}

$m->close();
exit(0);
