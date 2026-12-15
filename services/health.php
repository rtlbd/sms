<?php

require_once __DIR__ . "/../config.php";

header("Content-Type: application/json");
header("Cache-Control: no-store");

$status = [
    "status" => "ok",
    "service" => "sms-app",
    "time" => gmdate("c"),
];

try {
    mysqli_report(MYSQLI_REPORT_OFF);
    $mysqli = @new mysqli(DB_SERVER, DB_USER, DB_PASS, DB_NAME);
    if ($mysqli->connect_errno) {
        throw new Exception("database_unreachable: " . $mysqli->connect_error);
    }

    $result = $mysqli->query("SELECT 1");
    if (!$result) {
        throw new Exception("database_query_failed");
    }

    $schema = $mysqli->query("SHOW TABLES LIKE 'Setting'");
    $status["database"] = "ok";
    $status["schema"] = ($schema && $schema->num_rows > 0) ? "ok" : "missing";

    http_response_code(200);
    echo json_encode($status);
} catch (Throwable $t) {
    http_response_code(503);
    echo json_encode([
        "status" => "error",
        "service" => "sms-app",
        "time" => gmdate("c"),
        "error" => $t->getMessage(),
    ]);
}
