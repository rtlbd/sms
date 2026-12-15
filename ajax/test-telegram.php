<?php

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (!$_SESSION["isAdmin"]) {
        throw new Exception(__("error_dialog_message"));
    }

    $token = isset($_POST["telegram_bot_token"]) ? trim((string)$_POST["telegram_bot_token"]) : '';
    $chatId = isset($_POST["telegram_chat_id"]) ? trim((string)$_POST["telegram_chat_id"]) : '';
    if ($token === '') {
        $token = (string)Setting::get("telegram_bot_token");
    }
    if ($chatId === '') {
        $chatId = (string)Setting::get("telegram_chat_id");
    }

    $result = Telegram::send(
        "✅ SMS Gateway Telegram test\nTime: " . date('Y-m-d H:i:s T'),
        $token,
        $chatId
    );

    if (!$result['ok']) {
        throw new Exception($result['message']);
    }

    echo json_encode([
        "result" => __("telegram_test_success"),
    ]);
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage(),
    ]);
}
