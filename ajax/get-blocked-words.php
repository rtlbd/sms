<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }

    $scope = $_GET["user"] ?? "global";
    $db = MysqliDb::getInstance();
    if ($scope === "global" || $scope === "") {
        $entries = $db->rawQuery(
            "SELECT ID, word, matchType, enabled FROM BlockedWord WHERE userID IS NULL ORDER BY word ASC"
        );
    } elseif (ctype_digit((string)$scope)) {
        $entries = $db->rawQuery(
            "SELECT ID, word, matchType, enabled FROM BlockedWord WHERE userID = ? ORDER BY word ASC",
            [(int)$scope]
        );
    } else {
        throw new Exception(__("error_invalid_request_format"));
    }

    $data = [];
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            $matchLabel = $entry["matchType"] === "contains"
                ? __("word_filter_match_contains")
                : __("word_filter_match_whole");
            $enabledLabel = ((int)$entry["enabled"] === 1) ? __("enabled") : __("disabled");
            $data[] = [
                "<label><input type='checkbox' name='words[]' class='remove-words' onchange='toggleRemove()' value='{$entry["ID"]}'></label>",
                htmlentities($entry["word"], ENT_QUOTES),
                $matchLabel,
                $enabledLabel,
            ];
        }
    }

    echo json_encode(["data" => $data]);
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage()
    ]);
}
