<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }
    $file = $_POST['file'] ?? '';
    Backup::delete($file);
    echo json_encode(['result' => __("success_backup_deleted")]);
} catch (Throwable $t) {
    echo json_encode(['error' => $t->getMessage()]);
}
