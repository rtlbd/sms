<?php


if (count(get_included_files()) == 1) {
    http_response_code(403);
    die("HTTP Error 403 - Forbidden");
}

// JWTSession timeout is in minutes: 7 days, renewed on activity.
$timeout = 10080;
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../vendor/autoload.php";
date_default_timezone_set(TIMEZONE);
session_cache_limiter('nocache');
session_set_cookie_params([
    'lifetime' => $timeout * 60,
    'path' => '/',
    'samesite' => 'Lax',
    'secure' => $secureCookie,
    'httponly' => true
]);
$JWTSession = new ravibpatel\JWTSession\JWTSession($timeout, APP_SECRET_KEY, false, APP_SESSION_NAME, '', 'Lax', $secureCookie);
$JWTSession->setSessionHandler(true);

require_once __DIR__ . "/initialize.php";
