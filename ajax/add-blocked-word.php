<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }

    if (!isset($_POST["words"])) {
        throw new Exception(__("error_missing_fields"));
    }

    $lines = preg_split('/\r\n|[\r\n]/', (string)$_POST['words']);
    $matchType = (isset($_POST["matchType"]) && $_POST["matchType"] === "contains") ? "contains" : "whole";
    $userID = null;
    if (isset($_GET["user"]) && $_GET["user"] !== "" && $_GET["user"] !== "global") {
        if (!ctype_digit((string)$_GET["user"])) {
            throw new Exception(__("error_invalid_request_format"));
        }
        $userID = (int)$_GET["user"];
    }

    $db = MysqliDb::getInstance();
    $count = 0;
    $db->startTransaction();
    foreach ($lines as $line) {
        $word = trim($line);
        if ($word === '' || mb_strlen($word) > 191) {
            continue;
        }

        if ($userID === null) {
            $existing = $db->rawQuery(
                "SELECT ID FROM BlockedWord WHERE word = ? AND matchType = ? AND userID IS NULL LIMIT 1",
                [$word, $matchType]
            );
        } else {
            $existing = $db->rawQuery(
                "SELECT ID FROM BlockedWord WHERE word = ? AND matchType = ? AND userID = ? LIMIT 1",
                [$word, $matchType, $userID]
            );
        }
        if (!empty($existing)) {
            continue;
        }

        $entry = new BlockedWord();
        $entry->setWord($word);
        $entry->setMatchType($matchType);
        $entry->setUserID($userID);
        $entry->setEnabled(true);
        $entry->save();
        $count++;
    }
    $db->commit();

    if ($count > 0) {
        echo json_encode([
            "result" => __("success_add_blocked_words", ["count" => $count])
        ]);
    } else {
        throw new Exception(__("error_no_valid_words_found"));
    }
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage()
    ]);
}
