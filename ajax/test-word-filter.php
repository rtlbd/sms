<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }

    if (!isset($_POST["message"])) {
        throw new Exception(__("error_missing_fields"));
    }

    $user = $logged_in_user;
    if (isset($_POST["userID"]) && ctype_digit((string)$_POST["userID"])) {
        $target = new User();
        $target->setID((int)$_POST["userID"]);
        if (!$target->read(false)) {
            throw new Exception(__("error_user_not_found"));
        }
        $user = $target;
    }

    $result = WordFilter::test((string)$_POST["message"], $user);
    $status = $result["allowed"]
        ? ($result["matched"] ? __("word_filter_test_masked") : __("word_filter_test_allowed"))
        : __("word_filter_test_blocked");

    echo json_encode([
        "result" => $status,
        "mode" => $result["mode"],
        "allowed" => $result["allowed"],
        "matched" => $result["matched"],
        "filtered" => $result["result"],
    ]);
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage()
    ]);
}
