<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }
    $file = $_POST['file'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    $result = Backup::restore($file, $confirm, true);
    if (!$result['ok']) {
        throw new Exception($result['message']);
    }
    echo json_encode(['result' => $result['message']]);
} catch (Throwable $t) {
    echo json_encode(['error' => $t->getMessage()]);
}
