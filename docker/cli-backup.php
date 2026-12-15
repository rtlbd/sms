#!/usr/bin/env php
<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set(TIMEZONE);

$result = Backup::create(true, 'cli');
fwrite($result['ok'] ? STDOUT : STDERR, $result['message'] . PHP_EOL);
if ($result['ok'] && !empty($result['file'])) {
    echo 'Path: backups/' . $result['file'] . PHP_EOL;
}
exit($result['ok'] ? 0 : 1);
