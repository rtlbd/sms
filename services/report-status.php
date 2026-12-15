<?php


require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../vendor/autoload.php";

date_default_timezone_set(TIMEZONE);

try {
    if (isset($_POST["messages"])) {
        $messages = json_decode($_POST["messages"], true);
        if (is_array($messages) && count($messages) > 0) {
            // Device check: when the app identifies itself, only its own messages may be updated.
            $reportingDeviceID = null;
            if (isset($_POST["androidId"], $_POST["userId"])) {
                $device = new Device();
                $device->setAndroidID($_POST["androidId"]);
                $device->setUserID($_POST["userId"]);
                if (!$device->read()) {
                    http_response_code(401);
                    echo json_encode(["success" => false, "data" => null, "error" => ["code" => 401, "message" => __("error_device_not_found")]]);
                    exit();
                }
                $reportingDeviceID = $device->getID();
            }
            // Only transitions a phone can legitimately report. Final states are never rewritten,
            // so this endpoint cannot be used to re-trigger retries or hide delivered messages.
            $allowedTransitions = [
                "Pending" => ["Sent", "Failed"],
                "Queued" => ["Sent", "Failed", "Delivered"],
                "Sent" => ["Delivered", "Failed"],
            ];
            MysqliDb::getInstance()->startTransaction();
            $notifyQueue = [];
            foreach ($messages as $message) {
                if (isset($message["ID"]) && isset($message["status"])) {
                    $obj = new Message();
                    $obj->setID($message["ID"]);
                    if ($obj->read()) {
                        $current = $obj->getStatus();
                        if (!isset($allowedTransitions[$current]) || !in_array($message["status"], $allowedTransitions[$current], true)) {
                            continue;
                        }
                        if ($reportingDeviceID !== null && (int)$obj->getDeviceID() !== (int)$reportingDeviceID) {
                            continue;
                        }
                        // Provider (MimSMS) messages are tracked by DLR polling, not by phones.
                        if (is_string($obj->resultCode) && str_starts_with($obj->resultCode, 'MIM:')) {
                            continue;
                        }
                        $obj->setStatus($message["status"]);
                        if (isset($message["deliveredDate"])) {
                            $time = new DateTime($message["deliveredDate"]);
                            $time->setTimezone(new DateTimeZone(TIMEZONE));
                            $obj->setDeliveredDate($time->format("Y-m-d H:i:s"));
                        }
                        if (isset($message["resultCode"])) {
                            $obj->setResultCode($message["resultCode"]);
                        }
                        if (isset($message["errorCode"])) {
                            $obj->setErrorCode($message["errorCode"]);
                        }
                        if (array_key_exists("simSlot", $message)) {
                            $obj->setSimSlot($message["simSlot"]);
                        }
                        $obj->save();
                        if (in_array($message["status"], ["Sent", "Failed"], true)) {
                            $notifyQueue[] = $obj;
                        }
                    }
                } else {
                    throw new Exception(__("error_invalid_request_format"));
                }
            }
            MysqliDb::getInstance()->commit();

            try {
                foreach ($notifyQueue as $obj) {
                    if ($obj->getStatus() === "Sent") {
                        Telegram::notifyEvent(
                            Telegram::EVENT_SENT,
                            Telegram::formatMessageEvent('Sent', $obj, 'Route: device')
                        );
                    } elseif ($obj->getStatus() === "Failed") {
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILED,
                            Telegram::formatMessageEvent('Failed', $obj, 'Route: device')
                        );
                    }
                }
            } catch (Throwable $t) {
                error_log('Telegram status notify: ' . $t->getMessage());
            }
        } else {
            throw new Exception(__("error_invalid_request_format"));
        }
        echo json_encode(["success" => true, "data" => null, "error" => null]);
    }
} catch (Throwable $t) {
    echo json_encode(["success" => false, "data" => null, "error" => ["code" => 500, "message" => $t->getMessage()]]);
}
