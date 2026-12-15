<?php


require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../vendor/autoload.php";

date_default_timezone_set(TIMEZONE);

try {
    require_once __DIR__ . "/../includes/get-user.php";
    if (isset($user)) {
        if ($user) {
            // consume() already ran in get-user; return snapshot without double-count
            // by reading current counters (this request already counted once).
            $snap = ApiRateLimit::snapshot($user);
            echo json_encode([
                'success' => true,
                'data' => [
                    'enabled' => $snap['enabled'],
                    'minuteUsed' => $snap['minuteUsed'],
                    'minuteLimit' => $snap['minuteLimit'],
                    'minuteRemaining' => $snap['minuteLimit'] > 0
                        ? max(0, $snap['minuteLimit'] - $snap['minuteUsed'])
                        : null,
                    'dayUsed' => $snap['dayUsed'],
                    'dayLimit' => $snap['dayLimit'],
                    'dayRemaining' => $snap['dayLimit'] > 0
                        ? max(0, $snap['dayLimit'] - $snap['dayUsed'])
                        : null,
                ],
                'error' => null,
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 401,
                    'message' => isset($_REQUEST['key'])
                        ? __('error_incorrect_api_key')
                        : __('error_incorrect_credentials'),
                ],
            ]);
        }
        die;
    }
    echo json_encode([
        'success' => false,
        'data' => null,
        'error' => ['code' => 400, 'message' => __('error_invalid_request_format')],
    ]);
} catch (Throwable $t) {
    echo json_encode([
        'success' => false,
        'data' => null,
        'error' => ['code' => 500, 'message' => $t->getMessage()],
    ]);
}
