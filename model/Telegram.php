<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Telegram Bot API notifier controlled via Settings UI.
 */
class Telegram
{
    public const EVENT_RECEIVED = 'received';
    public const EVENT_SENT = 'sent';
    public const EVENT_FAILED = 'failed';
    public const EVENT_FAILOVER = 'failover';
    public const EVENT_BACKUP = 'backup';
    public const EVENT_WORD_FILTER = 'word_filter';

    public static function isEnabled(): bool
    {
        return Setting::get('telegram_enabled') === '1';
    }

    public static function eventEnabled(string $event): bool
    {
        return Setting::get('telegram_event_' . $event) === '1';
    }

    /**
     * Send a plain text message to the configured chat.
     *
     * @return array{ok:bool,message:string,raw:?array}
     */
    public static function send(string $text, ?string $botToken = null, ?string $chatId = null): array
    {
        $token = $botToken !== null ? $botToken : (string)Setting::get('telegram_bot_token');
        $chat = $chatId !== null ? $chatId : (string)Setting::get('telegram_chat_id');
        $text = trim($text);

        if ($token === '' || $chat === '') {
            return ['ok' => false, 'message' => 'Telegram bot token or chat ID is missing', 'raw' => null];
        }
        if ($text === '') {
            return ['ok' => false, 'message' => 'Empty Telegram message', 'raw' => null];
        }

        // Telegram message limit is 4096 characters.
        if (mb_strlen($text) > 4000) {
            $text = mb_substr($text, 0, 3990) . '…';
        }

        try {
            $client = new Client([
                'timeout' => 15,
                'connect_timeout' => 8,
                'http_errors' => false,
            ]);
            $response = $client->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'json' => [
                    'chat_id' => $chat,
                    'text' => $text,
                    'disable_web_page_preview' => true,
                ],
            ]);
        } catch (GuzzleException $e) {
            return ['ok' => false, 'message' => 'HTTP error: ' . $e->getMessage(), 'raw' => null];
        }

        $body = (string)$response->getBody();
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return [
                'ok' => false,
                'message' => 'Non-JSON Telegram response (HTTP ' . $response->getStatusCode() . ')',
                'raw' => null,
            ];
        }

        $ok = !empty($json['ok']);
        return [
            'ok' => $ok,
            'message' => $ok
                ? 'Telegram message sent'
                : (string)($json['description'] ?? 'Telegram API error'),
            'raw' => $json,
        ];
    }

    /**
     * Send a local file via Telegram Bot API sendDocument.
     *
     * @return array{ok:bool,message:string,raw:?array}
     */
    public static function sendDocument(string $filePath, string $caption = '', ?string $botToken = null, ?string $chatId = null): array
    {
        $token = $botToken !== null ? $botToken : (string)Setting::get('telegram_bot_token');
        $chat = $chatId !== null ? $chatId : (string)Setting::get('telegram_chat_id');

        if ($token === '' || $chat === '') {
            return ['ok' => false, 'message' => 'Telegram bot token or chat ID is missing', 'raw' => null];
        }
        if (!is_file($filePath) || !is_readable($filePath)) {
            return ['ok' => false, 'message' => 'Backup file is not readable', 'raw' => null];
        }

        try {
            $client = new Client([
                'timeout' => 120,
                'connect_timeout' => 10,
                'http_errors' => false,
            ]);
            $multipart = [
                ['name' => 'chat_id', 'contents' => $chat],
                [
                    'name' => 'document',
                    'contents' => fopen($filePath, 'r'),
                    'filename' => basename($filePath),
                ],
            ];
            if (trim($caption) !== '') {
                $multipart[] = ['name' => 'caption', 'contents' => mb_substr(trim($caption), 0, 900)];
            }
            $response = $client->post("https://api.telegram.org/bot{$token}/sendDocument", [
                'multipart' => $multipart,
            ]);
        } catch (GuzzleException $e) {
            return ['ok' => false, 'message' => 'HTTP error: ' . $e->getMessage(), 'raw' => null];
        }

        $body = (string)$response->getBody();
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return [
                'ok' => false,
                'message' => 'Non-JSON Telegram response (HTTP ' . $response->getStatusCode() . ')',
                'raw' => null,
            ];
        }
        $ok = !empty($json['ok']);
        return [
            'ok' => $ok,
            'message' => $ok
                ? 'Telegram document sent'
                : (string)($json['description'] ?? 'Telegram API error'),
            'raw' => $json,
        ];
    }

    /**
     * Notify only when Telegram + the given event toggle are enabled.
     */
    public static function notifyEvent(string $event, string $text): bool
    {
        if (!self::isEnabled() || !self::eventEnabled($event)) {
            return false;
        }
        $result = self::send($text);
        if (!$result['ok']) {
            error_log('Telegram notify failed [' . $event . ']: ' . $result['message']);
        }
        return $result['ok'];
    }

    public static function truncateBody(?string $message, int $max = 200): string
    {
        $message = trim((string)$message);
        if ($message === '') {
            return '(empty)';
        }
        if (mb_strlen($message) <= $max) {
            return $message;
        }
        return mb_substr($message, 0, $max - 1) . '…';
    }

    public static function formatMessageEvent(string $label, Message $message, ?string $extra = null): string
    {
        $lines = [
            "[{$label}]",
            'To/From: ' . $message->getNumber(),
            'Status: ' . $message->getStatus(),
            'Msg: ' . self::truncateBody($message->getMessage()),
        ];
        if ($extra !== null && $extra !== '') {
            $lines[] = $extra;
        }
        if ($message->getID()) {
            $lines[] = 'ID: ' . $message->getID();
        }
        return implode("\n", $lines);
    }
}
