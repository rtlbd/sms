#!/usr/bin/env php
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set(TIMEZONE);

$file = $argv[1] ?? '';
$confirm = $argv[2] ?? '';

if ($file === '' || $confirm === '') {
    fwrite(STDERR, "Usage: php docker/cli-restore.php <backup-file.sql.gz> RESTORE\n");
    exit(1);
}

$result = Backup::restore($file, $confirm, true);
fwrite($result['ok'] ? STDOUT : STDERR, $result['message'] . PHP_EOL);
exit($result['ok'] ? 0 : 1);
