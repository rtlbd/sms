<?php

/**
 * Outbound SMS content filter (block or mask) using global + per-user word lists.
 */
class WordFilter
{
    public const MODE_OFF = 'off';
    public const MODE_BLOCK = 'block';
    public const MODE_MASK = 'mask';

    /**
     * Effective mode for a user: off|block|mask.
     */
    public static function modeFor(User $user): string
    {
        if (Setting::get('word_filter_enabled') !== '1') {
            return self::MODE_OFF;
        }

        $override = $user->getWordFilterMode();
        if ($override !== null && $override !== '') {
            if (in_array($override, [self::MODE_OFF, self::MODE_BLOCK, self::MODE_MASK], true)) {
                return $override;
            }
        }

        if ($user->getIsAdmin() && Setting::get('word_filter_admin_bypass') === '1') {
            return self::MODE_OFF;
        }

        $mode = Setting::get('word_filter_mode');
        return $mode === self::MODE_MASK ? self::MODE_MASK : self::MODE_BLOCK;
    }

    /**
     * @return BlockedWord[]
     */
    public static function wordsFor(User $user): array
    {
        $db = MysqliDb::getInstance();
        $uid = (int)$user->getID();
        $rows = $db->rawQuery(
            "SELECT * FROM BlockedWord WHERE enabled = 1 AND (userID IS NULL OR userID = ?) ORDER BY ID ASC",
            [$uid]
        );
        if (!is_array($rows)) {
            return [];
        }
        $words = [];
        foreach ($rows as $row) {
            $entry = new BlockedWord();
            foreach ($row as $key => $value) {
                if (property_exists($entry, $key)) {
                    $entry->$key = $value;
                }
            }
            $words[] = $entry;
        }
        return $words;
    }

    /**
     * @param BlockedWord[] $words
     * @return string[] matched original word strings (unique)
     */
    public static function findMatches(string $text, array $words): array
    {
        if ($text === '' || empty($words)) {
            return [];
        }
        $matched = [];
        foreach ($words as $entry) {
            $needle = trim($entry->getWord());
            if ($needle === '') {
                continue;
            }
            if (self::matches($text, $needle, $entry->getMatchType())) {
                $matched[$needle] = $needle;
            }
        }
        return array_values($matched);
    }

    public static function matches(string $haystack, string $needle, string $matchType): bool
    {
        $needle = trim($needle);
        if ($needle === '') {
            return false;
        }
        if ($matchType === 'contains') {
            return mb_stripos($haystack, $needle, 0, 'UTF-8') !== false;
        }
        $pattern = '/(?<![\p{L}\p{N}_])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}_])/iu';
        return (bool)preg_match($pattern, $haystack);
    }

    /**
     * @param BlockedWord[] $words
     */
    public static function maskText(string $text, array $words): string
    {
        if ($text === '' || empty($words)) {
            return $text;
        }
        // Longer words first so "badword" wins over "bad".
        usort($words, static function (BlockedWord $a, BlockedWord $b) {
            return mb_strlen($b->getWord()) <=> mb_strlen($a->getWord());
        });
        foreach ($words as $entry) {
            $needle = trim($entry->getWord());
            if ($needle === '') {
                continue;
            }
            $replacement = str_repeat('*', max(3, mb_strlen($needle, 'UTF-8')));
            if ($entry->getMatchType() === 'contains') {
                $text = str_ireplace($needle, $replacement, $text);
            } else {
                $pattern = '/(?<![\p{L}\p{N}_])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}_])/iu';
                $text = preg_replace($pattern, $replacement, $text) ?? $text;
            }
        }
        return $text;
    }

    /**
     * Apply filter to outbound message payloads. Mutates message bodies in mask mode.
     *
     * @param array $messages
     * @return array
     * @throws Exception
     */
    public static function applyToMessages(array $messages, User $user): array
    {
        $mode = self::modeFor($user);
        if ($mode === self::MODE_OFF) {
            return $messages;
        }

        $words = self::wordsFor($user);
        if (empty($words)) {
            return $messages;
        }

        foreach ($messages as $i => $message) {
            if (!empty($message['ignoreWordFilter'])) {
                continue;
            }
            if (!isset($message['message']) || !is_string($message['message']) || $message['message'] === '') {
                continue;
            }
            $matches = self::findMatches($message['message'], $words);
            if (empty($matches)) {
                continue;
            }
            if ($mode === self::MODE_BLOCK) {
                self::notifyBlocked($user, $matches, $message['number'] ?? '', $message['message']);
                throw new Exception(__("error_word_filter_blocked", [
                    "words" => implode(', ', $matches)
                ]));
            }
            $messages[$i]['message'] = self::maskText($message['message'], $words);
            self::notifyMasked($user, $matches, $message['number'] ?? '', $messages[$i]['message']);
        }

        return $messages;
    }

    /**
     * @throws Exception
     */
    public static function assertClean(string $text, User $user): void
    {
        $mode = self::modeFor($user);
        if ($mode !== self::MODE_BLOCK) {
            return;
        }
        $words = self::wordsFor($user);
        $matches = self::findMatches($text, $words);
        if (!empty($matches)) {
            self::notifyBlocked($user, $matches, '', $text);
            throw new Exception(__("error_word_filter_blocked", [
                "words" => implode(', ', $matches)
            ]));
        }
    }

    /**
     * Dry-run for the admin test tool.
     *
     * @return array{mode:string,allowed:bool,matched:string[],result:string}
     */
    public static function test(string $text, User $user): array
    {
        $mode = self::modeFor($user);
        $words = self::wordsFor($user);
        $matched = self::findMatches($text, $words);
        if ($mode === self::MODE_OFF || empty($matched)) {
            return [
                'mode' => $mode,
                'allowed' => true,
                'matched' => [],
                'result' => $text,
            ];
        }
        if ($mode === self::MODE_MASK) {
            return [
                'mode' => $mode,
                'allowed' => true,
                'matched' => $matched,
                'result' => self::maskText($text, $words),
            ];
        }
        return [
            'mode' => $mode,
            'allowed' => false,
            'matched' => $matched,
            'result' => $text,
        ];
    }

    /**
     * @param string[] $matches
     */
    private static function notifyBlocked(User $user, array $matches, string $number, string $message): void
    {
        if (!Telegram::isEnabled() || !Telegram::eventEnabled(Telegram::EVENT_WORD_FILTER)) {
            return;
        }
        $preview = mb_strlen($message) > 200 ? mb_substr($message, 0, 200) . '…' : $message;
        $text = "Word filter: BLOCKED\n"
            . "User: {$user->getName()} (#{$user->getID()})\n"
            . "Words: " . implode(', ', $matches) . "\n"
            . "To: {$number}\n"
            . "Message: {$preview}";
        Telegram::notifyEvent(Telegram::EVENT_WORD_FILTER, $text);
    }

    /**
     * @param string[] $matches
     */
    private static function notifyMasked(User $user, array $matches, string $number, string $masked): void
    {
        if (!Telegram::isEnabled() || !Telegram::eventEnabled(Telegram::EVENT_WORD_FILTER)) {
            return;
        }
        $preview = mb_strlen($masked) > 200 ? mb_substr($masked, 0, 200) . '…' : $masked;
        $text = "Word filter: MASKED\n"
            . "User: {$user->getName()} (#{$user->getID()})\n"
            . "Words: " . implode(', ', $matches) . "\n"
            . "To: {$number}\n"
            . "Result: {$preview}";
        Telegram::notifyEvent(Telegram::EVENT_WORD_FILTER, $text);
    }

    public static function parseModePost(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = strtolower(trim($value));
        if (!in_array($value, [self::MODE_OFF, self::MODE_BLOCK, self::MODE_MASK], true)) {
            throw new Exception(__("error_word_filter_mode_invalid"));
        }
        return $value;
    }
}
