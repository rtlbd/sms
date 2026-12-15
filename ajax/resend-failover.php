<?php

/**
 * @var User $logged_in_user
 */

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if (isset($_POST["messages"])) {
        $ids = json_decode($_POST["messages"]);
        if (!empty($ids)) {
            $messages = [];
            foreach ($ids as $messageID) {
                $message = new Message();
                $message->setID($messageID);
                $message->read(false);
                // Manual MimSMS resend: Failed (incl. MIM:FAILED), plus stuck Pending/Queued.
                $allowed = ["Failed", "Pending", "Queued"];
                if (!in_array($message->getStatus(), $allowed, true)) {
                    continue;
                }
                if (!$_SESSION["isAdmin"] && $message->getUserID() != $_SESSION["userID"]) {
                    continue;
                }
                $type = (string)$message->getType();
                if ($type !== '' && $type !== 'sms') {
                    continue;
                }
                $messages[] = $message;
            }

            if (count($messages) < 1) {
                throw new Exception(__("error_zero_messages"));
            }

            $stats = MimSms::resendViaFailover($messages);
            $sent = (int)($stats['sent'] ?? 0);
            $failed = (int)($stats['failed'] ?? 0);
            $skipped = (int)($stats['skipped'] ?? 0);

            if ($sent < 1 && $failed < 1) {
                throw new Exception(__("error_zero_messages"));
            }

            echo json_encode([
                'result' => __("success_failover_resend", [
                    "sent" => $sent,
                    "failed" => $failed,
                    "skipped" => $skipped,
                ]),
            ]);
        }
    }
} catch (Throwable $t) {
    echo json_encode([
        'error' => $t->getMessage(),
    ]);
}
