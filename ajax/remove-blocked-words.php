<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }

    if (!isset($_POST["words"]) || !is_array($_POST["words"])) {
        throw new Exception(__("error_missing_fields"));
    }

    $ids = array_filter($_POST["words"], static function ($id) {
        return ctype_digit((string)$id);
    });
    $count = count($ids);
    if ($count === 0) {
        throw new Exception(__("error_missing_fields"));
    }

    MysqliDb::getInstance()->startTransaction();
    foreach ($ids as $id) {
        $entry = new BlockedWord();
        $entry->setID((int)$id);
        if ($entry->read(false)) {
            $entry->delete();
        }
    }
    MysqliDb::getInstance()->commit();

    echo json_encode([
        'result' => __("success_blocked_words_removed", ["count" => $count])
    ]);
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage()
    ]);
}
