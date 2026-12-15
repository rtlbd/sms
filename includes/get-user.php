<?php


if (count(get_included_files()) == 1) {
    http_response_code(403);
    die("HTTP Error 403 - Forbidden");
}

if (isset($_REQUEST["key"])) {
    $user = new User();
    $user->setApiKey($_REQUEST["key"]);
    $user = $user->read();
} else if ((isset($_REQUEST["login"]) || isset($_REQUEST["email"])) && isset($_REQUEST["password"])) {
    $login = !empty($_REQUEST["login"]) ? $_REQUEST["login"] : $_REQUEST["email"];
    $user = User::login($login, $_REQUEST["password"]);
}

if (!empty($user) && $user instanceof User) {
    try {
        $rate = ApiRateLimit::consume($user);
        if (!$rate['allowed']) {
            $window = ($rate['reason'] ?? '') === ApiRateLimit::PERIOD_DAY ? 'day' : 'minute';
            $limit = $window === 'day' ? ($rate['dayLimit'] ?? 0) : ($rate['minuteLimit'] ?? 0);
            $used = $window === 'day' ? ($rate['dayUsed'] ?? 0) : ($rate['minuteUsed'] ?? 0);
            http_response_code(429);
            if (!empty($rate['retryAfter'])) {
                header('Retry-After: ' . (int)$rate['retryAfter']);
            }
            header('X-RateLimit-Limit-Minute: ' . (int)($rate['minuteLimit'] ?? 0));
            header('X-RateLimit-Remaining-Minute: ' . max(0, (int)($rate['minuteLimit'] ?? 0) - (int)($rate['minuteUsed'] ?? 0)));
            header('X-RateLimit-Limit-Day: ' . (int)($rate['dayLimit'] ?? 0));
            header('X-RateLimit-Remaining-Day: ' . max(0, (int)($rate['dayLimit'] ?? 0) - (int)($rate['dayUsed'] ?? 0)));
            echo json_encode([
                'success' => false,
                'data' => [
                    'minuteUsed' => $rate['minuteUsed'] ?? 0,
                    'minuteLimit' => $rate['minuteLimit'] ?? 0,
                    'dayUsed' => $rate['dayUsed'] ?? 0,
                    'dayLimit' => $rate['dayLimit'] ?? 0,
                    'retryAfter' => $rate['retryAfter'] ?? null,
                ],
                'error' => [
                    'code' => 429,
                    'message' => __("error_api_rate_limit", [
                        'window' => $window,
                        'limit' => $limit,
                        'used' => $used,
                    ]),
                ],
            ]);
            die;
        }
        header('X-RateLimit-Limit-Minute: ' . (int)($rate['minuteLimit'] ?? 0));
        header('X-RateLimit-Remaining-Minute: ' . (
            ($rate['minuteLimit'] ?? 0) > 0
                ? max(0, (int)$rate['minuteLimit'] - (int)$rate['minuteUsed'])
                : -1
        ));
        header('X-RateLimit-Limit-Day: ' . (int)($rate['dayLimit'] ?? 0));
        header('X-RateLimit-Remaining-Day: ' . (
            ($rate['dayLimit'] ?? 0) > 0
                ? max(0, (int)$rate['dayLimit'] - (int)$rate['dayUsed'])
                : -1
        ));
    } catch (Throwable $t) {
        error_log('API rate limit error: ' . $t->getMessage());
        // Fail open if counter storage is broken — do not lock out all API traffic.
    }
}
