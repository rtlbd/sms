<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        http_response_code(403);
        exit("Forbidden");
    }

    $file = $_GET['file'] ?? '';
    $path = Backup::resolvePath($file);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
} catch (Throwable $t) {
    http_response_code(400);
    echo $t->getMessage();
}
