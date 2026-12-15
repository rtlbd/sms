<?php

/**
 * Per-user API rate limits and usage counters (minute + day buckets).
 *
 * User overrides:
 *   null = use Settings default
 *   0    = unlimited for that window
 *   N>0  = hard limit
 */
class ApiRateLimit
{
    public const PERIOD_MINUTE = 'minute';
    public const PERIOD_DAY = 'day';

    /**
     * Increment usage and enforce limits for an authenticated API user.
     *
     * @return array{
     *   allowed:bool,
     *   skipped?:bool,
     *   reason?:string,
     *   minuteUsed:int,
     *   minuteLimit:int,
     *   dayUsed:int,
     *   dayLimit:int,
     *   retryAfter?:int
     * }
     * @throws Exception
     */
    public static function consume(User $user): array
    {
        if (Setting::get('api_rate_limit_enabled') !== '1') {
            $limits = self::limitsFor($user);
            return [
                'allowed' => true,
                'skipped' => true,
                'minuteUsed' => self::currentCount((int)$user->getID(), self::PERIOD_MINUTE),
                'minuteLimit' => $limits['minute'],
                'dayUsed' => self::currentCount((int)$user->getID(), self::PERIOD_DAY),
                'dayLimit' => $limits['day'],
            ];
        }

        $limits = self::limitsFor($user);
        $userId = (int)$user->getID();
        $minuteUsed = self::increment($userId, self::PERIOD_MINUTE, date('Y-m-d H:i'));
        $dayUsed = self::increment($userId, self::PERIOD_DAY, date('Y-m-d'));

        if ($limits['minute'] > 0 && $minuteUsed > $limits['minute']) {
            return [
                'allowed' => false,
                'reason' => self::PERIOD_MINUTE,
                'minuteUsed' => $minuteUsed,
                'minuteLimit' => $limits['minute'],
                'dayUsed' => $dayUsed,
                'dayLimit' => $limits['day'],
                'retryAfter' => 60 - (int)date('s'),
            ];
        }

        if ($limits['day'] > 0 && $dayUsed > $limits['day']) {
            $tomorrow = strtotime('tomorrow');
            return [
                'allowed' => false,
                'reason' => self::PERIOD_DAY,
                'minuteUsed' => $minuteUsed,
                'minuteLimit' => $limits['minute'],
                'dayUsed' => $dayUsed,
                'dayLimit' => $limits['day'],
                'retryAfter' => max(1, $tomorrow - time()),
            ];
        }

        return [
            'allowed' => true,
            'minuteUsed' => $minuteUsed,
            'minuteLimit' => $limits['minute'],
            'dayUsed' => $dayUsed,
            'dayLimit' => $limits['day'],
        ];
    }

    /**
     * Current usage + limits without incrementing.
     *
     * @return array{minuteUsed:int,minuteLimit:int,dayUsed:int,dayLimit:int,enabled:bool}
     * @throws Exception
     */
    public static function snapshot(User $user): array
    {
        $limits = self::limitsFor($user);
        return [
            'enabled' => Setting::get('api_rate_limit_enabled') === '1',
            'minuteUsed' => self::currentCount((int)$user->getID(), self::PERIOD_MINUTE),
            'minuteLimit' => $limits['minute'],
            'dayUsed' => self::currentCount((int)$user->getID(), self::PERIOD_DAY),
            'dayLimit' => $limits['day'],
        ];
    }

    /**
     * @return array{minute:int,day:int} 0 = unlimited
     */
    public static function limitsFor(User $user): array
    {
        return [
            'minute' => self::effectiveLimit($user->getApiRateLimitPerMinute(), 'default_api_rate_limit_per_minute', 60),
            'day' => self::effectiveLimit($user->getApiRateLimitPerDay(), 'default_api_rate_limit_per_day', 10000),
        ];
    }

    /**
     * Admin report rows for all non-admin users.
     *
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    public static function report(?int $userId = null): array
    {
        $db = MysqliDb::getInstance();
        $sql = "SELECT ID, name, email, mobile, apiRateLimitPerMinute, apiRateLimitPerDay, apiKey
                FROM User WHERE isAdmin = 0";
        $params = [];
        if ($userId !== null) {
            $sql .= " AND ID = ?";
            $params[] = $userId;
        }
        $sql .= " ORDER BY name ASC";
        $users = $params ? $db->rawQuery($sql, $params) : $db->rawQuery($sql);

        $rows = [];
        foreach ($users as $row) {
            $user = new User();
            $user->setID((int)$row['ID']);
            $user->setName($row['name']);
            $user->setEmail($row['email']);
            $user->setMobile($row['mobile'] ?? null);
            $user->setApiRateLimitPerMinute(
                $row['apiRateLimitPerMinute'] === null ? null : (int)$row['apiRateLimitPerMinute']
            );
            $user->setApiRateLimitPerDay(
                $row['apiRateLimitPerDay'] === null ? null : (int)$row['apiRateLimitPerDay']
            );
            $snap = self::snapshot($user);
            $rows[] = [
                'userID' => (int)$row['ID'],
                'name' => $row['name'],
                'email' => $row['email'],
                'mobile' => $row['mobile'],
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
                'customMinute' => $row['apiRateLimitPerMinute'],
                'customDay' => $row['apiRateLimitPerDay'],
            ];
        }
        return $rows;
    }

    /**
     * @throws Exception
     */
    public static function increment(int $userId, string $period, string $bucket): int
    {
        $db = MysqliDb::getInstance();
        $ok = $db->rawQuery(
            "INSERT INTO ApiUsage (userID, period, bucket, requestCount)
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE requestCount = requestCount + 1",
            [$userId, $period, $bucket]
        );
        if ($ok === false) {
            throw new Exception($db->getLastError() ?: 'Failed to update ApiUsage');
        }
        return self::currentCount($userId, $period, $bucket);
    }

    /**
     * @throws Exception
     */
    public static function currentCount(int $userId, string $period, ?string $bucket = null): int
    {
        if ($bucket === null) {
            $bucket = $period === self::PERIOD_DAY ? date('Y-m-d') : date('Y-m-d H:i');
        }
        $db = MysqliDb::getInstance();
        $rows = $db->rawQuery(
            "SELECT requestCount FROM ApiUsage WHERE userID = ? AND period = ? AND bucket = ? LIMIT 1",
            [$userId, $period, $bucket]
        );
        if (empty($rows)) {
            return 0;
        }
        return (int)$rows[0]['requestCount'];
    }

    /**
     * Drop old buckets (keep ~2 days of minute data and ~40 days of day data).
     */
    public static function prune(): void
    {
        try {
            $db = MysqliDb::getInstance();
            $db->rawQuery(
                "DELETE FROM ApiUsage WHERE period = 'minute' AND bucket < ?",
                [date('Y-m-d H:i', time() - 172800)]
            );
            $db->rawQuery(
                "DELETE FROM ApiUsage WHERE period = 'day' AND bucket < ?",
                [date('Y-m-d', time() - 3456000)]
            );
        } catch (Throwable $t) {
            error_log('ApiUsage prune: ' . $t->getMessage());
        }
    }

    private static function effectiveLimit(?int $userValue, string $settingKey, int $fallback): int
    {
        if ($userValue !== null) {
            return max(0, $userValue);
        }
        $setting = Setting::get($settingKey);
        if ($setting === '' || $setting === null) {
            return $fallback;
        }
        return max(0, (int)$setting);
    }

    /**
     * Parse optional POST limit: missing/empty → null (default); digit → int (0=unlimited).
     *
     * @throws Exception
     */
    public static function parseLimitPost(?string $raw, string $errorKey): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!ctype_digit($raw)) {
            throw new Exception(__($errorKey));
        }
        return (int)$raw;
    }
}
