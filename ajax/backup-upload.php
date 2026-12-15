<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }
    if (empty($_FILES['backup'])) {
        throw new Exception(__("error_backup_upload"));
    }
    $result = Backup::storeUpload($_FILES['backup']);
    echo json_encode(['result' => $result['message']]);
} catch (Throwable $t) {
    echo json_encode(['error' => $t->getMessage()]);
}
