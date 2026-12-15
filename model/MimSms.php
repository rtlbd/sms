<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * MimSMS API V2 client for pending/queued fallback delivery + DLR polling.
 *
 * @see https://www.mimsms.com/mimsms-api-v2-release
 * @see https://apidoc.mimsms.com/
 */
class MimSms
{
    private string $userName;
    private string $apiKey;
    private string $senderName;
    private string $transactionType;
    private string $endpoint;
    private string $campaignName;
    private Client $http;

    /** Sentinel resultCode marking an SMS MimSMS already permanently failed (skip retry). */
    public const MIM_FAILED_MARK = 'MIM:FAILED';

    public function __construct(
        string $userName,
        string $apiKey,
        string $senderName,
        string $transactionType = 'T',
        string $endpoint = 'https://api.mimsms.com/api/V2/SMS',
        string $campaignName = 'SMSGateway'
    ) {
        $this->userName = $userName;
        $this->apiKey = $apiKey;
        $this->senderName = $senderName;
        $this->transactionType = strtoupper($transactionType !== '' ? $transactionType : 'T');
        $this->endpoint = $endpoint;
        $this->campaignName = $campaignName !== '' ? $campaignName : 'SMSGateway';
        $this->http = new Client([
            'timeout' => 25,
            'connect_timeout' => 12,
            'http_errors' => false,
        ]);
    }

    public static function fromConfig(): ?self
    {
        $user = defined('MIM_USER_NAME') ? (string)MIM_USER_NAME : '';
        $key = defined('MIM_API_KEY') ? (string)MIM_API_KEY : '';
        $sender = defined('MIM_SENDER_ID') ? (string)MIM_SENDER_ID : '';
        if ($user === '' || $key === '' || $sender === '') {
            return null;
        }
        $type = defined('MIM_TRANSACTION_TYPE') ? (string)MIM_TRANSACTION_TYPE : 'T';
        $endpoint = defined('MIM_API_URL') && MIM_API_URL !== ''
            ? (string)MIM_API_URL
            : 'https://api.mimsms.com/api/V2/SMS';
        $campaign = defined('MIM_CAMPAIGN_NAME') && MIM_CAMPAIGN_NAME !== ''
            ? (string)MIM_CAMPAIGN_NAME
            : 'SMSGateway';

        return new self($user, $key, $sender, $type, $endpoint, $campaign);
    }

    public static function fallbackEnabled(): bool
    {
        $setting = Setting::get('mimsms_pending_fallback_enabled');
        if ($setting !== '') {
            return $setting === '1';
        }
        return defined('MIM_FALLBACK_ENABLED') && MIM_FALLBACK_ENABLED;
    }

    public static function fallbackAfterSeconds(): int
    {
        $setting = Setting::get('mimsms_fallback_delay_seconds');
        if ($setting !== '') {
            $n = (int)$setting;
            return $n >= 1 && $n <= 86400 ? $n : 60;
        }
        if (defined('MIM_FALLBACK_AFTER_SECONDS')) {
            $n = (int)MIM_FALLBACK_AFTER_SECONDS;
            return $n >= 1 && $n <= 86400 ? $n : 60;
        }
        return 60;
    }

    public static function failedRetryEnabled(): bool
    {
        $setting = Setting::get('mimsms_failed_retry_enabled');
        if ($setting !== '') {
            return $setting === '1';
        }
        return defined('MIM_FAILED_RETRY_ENABLED') && MIM_FAILED_RETRY_ENABLED;
    }

    /**
     * Ensure Message.resultCode can store MIM:* markers (self-heal if migrate missed).
     */
    public static function ensureResultCodeColumn(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        try {
            $db = MysqliDb::getInstance();
            $row = $db->rawQueryOne(
                "SELECT DATA_TYPE AS t FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'Message'
                   AND COLUMN_NAME = 'resultCode'
                 LIMIT 1"
            );
            $type = strtolower((string)($row['t'] ?? ''));
            if ($type === '' || str_contains($type, 'char') || str_contains($type, 'text')) {
                $checked = true;
                return;
            }
            $db->rawQuery('ALTER TABLE `Message` MODIFY COLUMN `resultCode` VARCHAR(64) NULL DEFAULT NULL');
            error_log('MimSMS: widened Message.resultCode to VARCHAR(64)');
            $checked = true;
        } catch (Throwable $t) {
            error_log('MimSMS: ensureResultCodeColumn failed: ' . $t->getMessage());
            try {
                MysqliDb::getInstance()->reset();
            } catch (Throwable $ignore) {
            }
        }
    }

    /**
     * @param array<string,mixed> $fields
     */
    private static function updateMessageRaw(int $id, array $fields): void
    {
        $sets = [];
        $params = [];
        foreach ($fields as $col => $value) {
            $sets[] = "`{$col}` = ?";
            $params[] = $value;
        }
        $params[] = $id;
        MysqliDb::getInstance()->rawQuery(
            'UPDATE Message SET ' . implode(', ', $sets) . ' WHERE ID = ?',
            $params
        );
    }

    private function dlrEndpoint(): string
    {
        $dlr = preg_replace('#/SMS/?$#i', '/DlrApi', $this->endpoint);
        if (is_string($dlr) && $dlr !== '' && stripos($dlr, 'DlrApi') !== false) {
            return $dlr;
        }
        return 'https://api.mimsms.com/api/V2/DlrApi';
    }

    /**
     * Normalise a Bangladeshi MSISDN to 8801XXXXXXXXX.
     */
    public static function normalizeNumber(string $number): ?string
    {
        $raw = preg_replace('/\D+/', '', $number) ?? '';
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, '00880')) {
            $raw = substr($raw, 2);
        }
        if (preg_match('/^0(8801[3-9]\d{8})$/', $raw, $m)) {
            $raw = $m[1];
        }
        if (preg_match('/^8801[3-9]\d{8}$/', $raw)) {
            return $raw;
        }
        if (preg_match('/^8800(1[3-9]\d{8})$/', $raw, $m)) {
            return '880' . $m[1];
        }
        if (preg_match('/^01[3-9]\d{8}$/', $raw)) {
            return '880' . substr($raw, 1);
        }
        if (preg_match('/^1[3-9]\d{8}$/', $raw)) {
            return '880' . $raw;
        }
        if (strlen($raw) >= 10 && strlen($raw) <= 15) {
            return $raw;
        }
        return null;
    }

    /**
     * @return array{ok:bool,trackingId:?string,message:string,raw:?array}
     */
    public function send(string $mobileNumber, string $message): array
    {
        $mobile = self::normalizeNumber($mobileNumber);
        if ($mobile === null) {
            return [
                'ok' => false,
                'trackingId' => null,
                'message' => 'Invalid mobile number',
                'raw' => null,
            ];
        }
        if (trim($message) === '') {
            return [
                'ok' => false,
                'trackingId' => null,
                'message' => 'Empty message',
                'raw' => null,
            ];
        }

        $payload = [
            'UserName' => $this->userName,
            'Apikey' => $this->apiKey,
            'MobileNumber' => $mobile,
            'CampaignName' => $this->campaignName,
            'SenderName' => $this->senderName,
            'TransactionType' => $this->transactionType,
            'Message' => $message,
        ];
        if ($this->transactionType === 'P') {
            $payload['CampaignId'] = $this->campaignName;
        }

        try {
            $response = $this->http->post($this->endpoint, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
            ]);
        } catch (GuzzleException $e) {
            return [
                'ok' => false,
                'trackingId' => null,
                'message' => 'HTTP error: ' . $e->getMessage(),
                'raw' => null,
            ];
        }

        $body = (string)$response->getBody();
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return [
                'ok' => false,
                'trackingId' => null,
                'message' => 'Non-JSON response (HTTP ' . $response->getStatusCode() . ')',
                'raw' => null,
            ];
        }

        $statusCode = isset($json['statusCode']) ? (string)$json['statusCode'] : '';
        $status = isset($json['status']) ? strtolower((string)$json['status']) : '';
        $trackingId = self::extractTrackingId($json);

        $ok = ($response->getStatusCode() === 200)
            && ($statusCode === '200' || $statusCode === '')
            && ($status === 'success' || ($status === '' && $trackingId !== null));

        if (!$ok && $response->getStatusCode() === 200 && $trackingId !== null
            && $status !== 'failed' && $status !== 'error' && $status !== 'unauthorized') {
            $ok = true;
        }

        return [
            'ok' => $ok,
            'trackingId' => $trackingId,
            'message' => $ok ? 'SMS sent via MimSMS' : self::formatError($response->getStatusCode(), $json),
            'raw' => $json,
        ];
    }

    /**
     * Poll MimSMS Report (DLR) for a previously accepted send.
     *
     * @return array{state:string,message:string,raw:?array} state=delivered|failed|pending|unknown
     */
    public function checkDelivery(string $mobileNumber, string $trackingId): array
    {
        $mobile = self::normalizeNumber($mobileNumber);
        $trackingId = trim($trackingId);
        if ($mobile === null || $trackingId === '') {
            return ['state' => 'unknown', 'message' => 'Missing mobile or tracking id', 'raw' => null];
        }

        $payload = [
            'UserName' => $this->userName,
            'Apikey' => $this->apiKey,
            'MobileNumber' => $mobile,
            'TrackingId' => $trackingId,
        ];

        try {
            $response = $this->http->post($this->dlrEndpoint(), [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
            ]);
        } catch (GuzzleException $e) {
            return ['state' => 'unknown', 'message' => 'HTTP error: ' . $e->getMessage(), 'raw' => null];
        }

        $json = json_decode((string)$response->getBody(), true);
        if (!is_array($json)) {
            return [
                'state' => 'unknown',
                'message' => 'Non-JSON DLR response (HTTP ' . $response->getStatusCode() . ')',
                'raw' => null,
            ];
        }

        $state = self::mapDlrState($json);
        $msg = (string)($json['operatorStatus'] ?? $json['responseResult'] ?? $json['status'] ?? $state);
        return ['state' => $state, 'message' => $msg, 'raw' => $json];
    }

    /**
     * @param array $json
     */
    private static function mapDlrState(array $json): string
    {
        $hay = strtolower(trim(implode(' ', array_filter([
            isset($json['dlrCode']) ? (string)$json['dlrCode'] : '',
            isset($json['operatorStatus']) ? (string)$json['operatorStatus'] : '',
            isset($json['status']) ? (string)$json['status'] : '',
            isset($json['responseResult']) ? (string)$json['responseResult'] : '',
            isset($json['deliveryStatus']) ? (string)$json['deliveryStatus'] : '',
        ]))));

        if ($hay === '') {
            return 'unknown';
        }

        // Still waiting / accepted by operator but not phone DLR yet
        if (preg_match('/pending|waiting|submitted|enroute|accept|sent_to_operator|delivered_to_operator/', $hay)) {
            return 'pending';
        }
        if (preg_match('/undeliv|reject|fail|expired|deleted|unknown_sub|absent|barred|blacklist|unauthorized|error/', $hay)) {
            return 'failed';
        }
        if (preg_match('/\bdeliv|\bdelivered\b|success|dlvrd/', $hay)) {
            return 'delivered';
        }

        // Numeric dlrCode heuristics used by some gateways
        $code = isset($json['dlrCode']) ? (string)$json['dlrCode'] : '';
        if ($code === '2' || $code === '1') {
            return 'delivered';
        }
        if ($code === '4' || $code === '5' || $code === '8' || $code === '16') {
            return 'failed';
        }
        if ($code === '3') {
            return 'pending';
        }

        return 'unknown';
    }

    /**
     * @param array $json
     */
    private static function extractTrackingId(array $json): ?string
    {
        foreach (['trackingId', 'trxnId', 'trxId', 'TrackingId'] as $key) {
            if (!empty($json[$key])) {
                return (string)$json[$key];
            }
        }
        return null;
    }

    /**
     * Build a short operator-friendly error from MimSMS JSON.
     */
    private static function formatError(int $httpStatus, array $json): string
    {
        $parts = [];
        if (!empty($json['responseResult'])) {
            $parts[] = (string)$json['responseResult'];
        } elseif (!empty($json['status']) && !is_numeric($json['status'])) {
            $parts[] = (string)$json['status'];
        }
        if (!empty($json['errors']) && is_array($json['errors'])) {
            foreach ($json['errors'] as $field => $messages) {
                if (is_array($messages)) {
                    $parts[] = $field . ': ' . implode('; ', $messages);
                } else {
                    $parts[] = $field . ': ' . $messages;
                }
            }
        }
        if (!empty($json['error_Data'][0]['error'])) {
            $parts[] = (string)$json['error_Data'][0]['error'];
        }
        if (!empty($json['title']) && empty($parts)) {
            $parts[] = (string)$json['title'];
        }
        if (empty($parts)) {
            $parts[] = 'MimSMS send failed (HTTP ' . $httpStatus . ')';
        } elseif ($httpStatus >= 400 && !str_contains(implode(' ', $parts), (string)$httpStatus)) {
            array_unshift($parts, (string)$httpStatus);
        }
        return implode(' | ', array_unique($parts));
    }

    /**
     * Process aged Pending/Queued SMS not progressing on a device.
     *
     * Queued without MIM: usually means the Android app claimed the SMS then went offline
     * before reporting Sent/Delivered — MimSMS can take over those orphans.
     *
     * @return array{claimed:int,sent:int,failed:int}
     */
    public static function processPendingFallback(): array
    {
        $stats = ['claimed' => 0, 'sent' => 0, 'failed' => 0];
        if (!self::fallbackEnabled()) {
            return $stats;
        }
        $client = self::fromConfig();
        if ($client === null) {
            return $stats;
        }
        self::ensureResultCodeColumn();

        $after = self::fallbackAfterSeconds();
        $db = MysqliDb::getInstance();
        $now = date('Y-m-d H:i:s');

        $rows = $db->rawQuery(
            "SELECT m.ID
             FROM Message m
             LEFT JOIN Device d ON d.ID = m.deviceID
             WHERE (m.type = 'sms' OR m.type IS NULL OR m.type = '')
               AND (
                    m.status = 'Pending'
                    OR (
                        m.status = 'Queued'
                        AND (m.resultCode IS NULL OR m.resultCode NOT LIKE 'MIM:%')
                    )
               )
               AND COALESCE(m.deliveredDate, m.sentDate) <= DATE_SUB(?, INTERVAL ? SECOND)
               AND (
                    m.deviceID IS NULL
                    OR d.enabled = 0
                    OR d.lastSeenAt IS NULL
                    OR d.lastSeenAt <= DATE_SUB(?, INTERVAL ? SECOND)
               )
             ORDER BY COALESCE(m.deliveredDate, m.sentDate) ASC
             LIMIT 50",
            [$now, $after, $now, $after]
        );

        if (empty($rows)) {
            return $stats;
        }

        foreach ($rows as $row) {
            $id = (int)$row['ID'];
            try {
                $db->startTransaction();

                // Claim only if still Pending/orphaned Queued (optimistic lock vs device pickup).
                $db->where('ID', $id);
                $db->where('status', ['Pending', 'Queued'], 'IN');
                $ok = $db->update('Message', [
                    'status' => 'Queued',
                    'deliveredDate' => $now,
                ]);
                if (!$ok || (int)$db->count < 1) {
                    $db->rollback();
                    continue;
                }
                $stats['claimed']++;

                $message = Message::where('ID', $id)->read();
                if (!$message) {
                    $db->rollback();
                    continue;
                }
                // Skip if another worker already attached MimSMS tracking.
                if ($message->isFailover()) {
                    $db->rollback();
                    continue;
                }
                $db->commit();

                $result = $client->send($message->getNumber(), $message->getMessage());
                $delivered = date('Y-m-d H:i:s');

                if ($result['ok']) {
                    $tracking = $result['trackingId'] ?? '';
                    self::updateMessageRaw($id, [
                        'status' => 'Sent',
                        'deliveredDate' => $delivered,
                        'resultCode' => $tracking !== '' ? substr('MIM:' . $tracking, 0, 64) : 'MIM:',
                        'errorCode' => null,
                    ]);
                    $stats['sent']++;
                    error_log("MimSMS fallback OK messageID={$id} tracking={$tracking}");
                    try {
                        $message->setStatus('Sent');
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILOVER,
                            Telegram::formatMessageEvent(
                                'Failover',
                                $message,
                                'Route: MimSMS' . ($tracking !== '' ? "\nTracking: {$tracking}" : '')
                            )
                        );
                    } catch (Throwable $t) {
                        error_log('Telegram failover notify: ' . $t->getMessage());
                    }
                } else {
                    // Auth/IP/transient MimSMS errors: release back to Pending so the
                    // Android gateway can still deliver when online. Permanent Fail only
                    // for content/number rejection (or other non-auth API failures).
                    $err = strtolower($result['message']);
                    $transient = str_contains($err, 'ip black')
                        || str_contains($err, 'unauthorized')
                        || str_contains($err, 'http error')
                        || str_contains($err, 'non-json');
                    if ($transient) {
                        self::updateMessageRaw($id, [
                            'status' => 'Pending',
                            'deliveredDate' => null,
                            'resultCode' => null,
                            'errorCode' => null,
                        ]);
                        error_log('MimSMS fallback DEFER messageID=' . $id . ' ' . $result['message']);
                        try {
                            $message->setStatus('Pending');
                            Telegram::notifyEvent(
                                Telegram::EVENT_FAILOVER,
                                Telegram::formatMessageEvent(
                                    'Failover DEFER',
                                    $message,
                                    "Route: MimSMS\nKept Pending (device can still send)\nError: " . $result['message']
                                )
                            );
                        } catch (Throwable $t) {
                            error_log('Telegram failover notify: ' . $t->getMessage());
                        }
                    } else {
                        self::updateMessageRaw($id, [
                            'status' => 'Failed',
                            'deliveredDate' => $delivered,
                            // Mark so processFailedRetry() will not attempt MimSMS again.
                            'resultCode' => self::MIM_FAILED_MARK,
                            'errorCode' => null,
                        ]);
                        $stats['failed']++;
                        error_log('MimSMS fallback FAIL messageID=' . $id . ' ' . $result['message']);
                        try {
                            $message->setStatus('Failed');
                            Telegram::notifyEvent(
                                Telegram::EVENT_FAILOVER,
                                Telegram::formatMessageEvent(
                                    'Failover FAIL',
                                    $message,
                                    "Route: MimSMS\nError: " . $result['message']
                                )
                            );
                        } catch (Throwable $t) {
                            error_log('Telegram failover notify: ' . $t->getMessage());
                        }
                    }
                }
            } catch (Throwable $t) {
                try {
                    $db->rollback();
                } catch (Throwable $ignore) {
                }
                try {
                    $db->reset();
                } catch (Throwable $ignore) {
                }
                error_log('MimSMS fallback error messageID=' . $id . ': ' . $t->getMessage());
                try {
                    $stuck = Message::where('ID', $id)->read(false);
                    if ($stuck && $stuck->getStatus() === 'Queued' && !$stuck->isFailover()) {
                        self::updateMessageRaw($id, ['status' => 'Pending']);
                    }
                } catch (Throwable $ignore) {
                    try {
                        $db->reset();
                    } catch (Throwable $ignore2) {
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * Immediately resend selected messages via MimSMS (UI "Resend via Failover").
     *
     * Clears any prior MIM:* marker and attempts each SMS now. Does not wait for cron.
     *
     * @param Message[] $messages
     * @return array{sent:int,failed:int,skipped:int}
     * @throws Exception
     */
    public static function resendViaFailover(array $messages): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $client = self::fromConfig();
        if ($client === null) {
            throw new Exception(__('error_mimsms_not_configured'));
        }
        self::ensureResultCodeColumn();

        foreach ($messages as $message) {
            if (!$message instanceof Message) {
                $stats['skipped']++;
                continue;
            }
            $type = (string)$message->getType();
            if ($type !== '' && $type !== 'sms') {
                $stats['skipped']++;
                continue;
            }
            $id = (int)$message->getID();
            try {
                $result = $client->send((string)$message->getNumber(), (string)$message->getMessage());
                $stamp = date('Y-m-d H:i:s');
                if ($result['ok']) {
                    $tracking = $result['trackingId'] ?? '';
                    self::updateMessageRaw($id, [
                        'status' => 'Sent',
                        'sentDate' => $stamp,
                        'deliveredDate' => $stamp,
                        'resultCode' => $tracking !== '' ? substr('MIM:' . $tracking, 0, 64) : 'MIM:',
                        'errorCode' => null,
                        'retries' => $message->getRetries() + 1,
                    ]);
                    $stats['sent']++;
                    try {
                        $message->setStatus('Sent');
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILOVER,
                            Telegram::formatMessageEvent(
                                'Failover',
                                $message,
                                'Route: MimSMS (manual resend)'
                                . ($tracking !== '' ? "\nTracking: {$tracking}" : '')
                            )
                        );
                    } catch (Throwable $t) {
                        error_log('Telegram failover resend notify: ' . $t->getMessage());
                    }
                } else {
                    self::updateMessageRaw($id, [
                        'status' => 'Failed',
                        'deliveredDate' => $stamp,
                        'resultCode' => self::MIM_FAILED_MARK,
                        'errorCode' => null,
                        'retries' => $message->getRetries() + 1,
                    ]);
                    $stats['failed']++;
                    error_log('MimSMS manual resend FAIL messageID=' . $id . ' ' . $result['message']);
                    try {
                        $message->setStatus('Failed');
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILOVER,
                            Telegram::formatMessageEvent(
                                'Failover FAIL',
                                $message,
                                "Route: MimSMS (manual resend)\nError: " . $result['message']
                            )
                        );
                    } catch (Throwable $t) {
                        error_log('Telegram failover resend notify: ' . $t->getMessage());
                    }
                }
            } catch (Throwable $t) {
                $stats['failed']++;
                try {
                    MysqliDb::getInstance()->reset();
                } catch (Throwable $ignore) {
                }
                error_log('MimSMS manual resend error messageID=' . $id . ': ' . $t->getMessage());
            }
        }

        return $stats;
    }

    /**
     * Retry device-Failed SMS once through MimSMS.
     *
     * Only picks SMS the device tried and failed (resultCode not a MIM:* marker),
     * aged past the fallback window. Each message gets a single MimSMS attempt:
     * success -> Sent (DLR polled later); any failure -> stays Failed and is
     * marked (MIM:FAILED) so it is never retried again in the same failure cycle.
     * A later device auto-retry clears resultCode, making a fresh cycle eligible.
     *
     * @return array{attempted:int,sent:int,failed:int}
     */
    public static function processFailedRetry(): array
    {
        $stats = ['attempted' => 0, 'sent' => 0, 'failed' => 0];
        if (!self::failedRetryEnabled()) {
            return $stats;
        }
        $client = self::fromConfig();
        if ($client === null) {
            return $stats;
        }
        self::ensureResultCodeColumn();

        $after = self::fallbackAfterSeconds();
        $db = MysqliDb::getInstance();
        $now = date('Y-m-d H:i:s');

        $rows = $db->rawQuery(
            "SELECT ID
             FROM Message
             WHERE status = 'Failed'
               AND (type = 'sms' OR type IS NULL OR type = '')
               AND (resultCode IS NULL OR resultCode NOT LIKE 'MIM:%')
               AND COALESCE(deliveredDate, sentDate) <= DATE_SUB(?, INTERVAL ? SECOND)
             ORDER BY COALESCE(deliveredDate, sentDate) ASC
             LIMIT 50",
            [$now, $after]
        );
        if (empty($rows)) {
            return $stats;
        }

        foreach ($rows as $row) {
            $id = (int)$row['ID'];
            try {
                // Atomic claim: mark before sending so a crash mid-attempt cannot loop.
                $db->rawQuery(
                    "UPDATE Message SET resultCode = 'MIM:RETRY'
                     WHERE ID = ? AND status = 'Failed'
                       AND (resultCode IS NULL OR resultCode NOT LIKE 'MIM:%')",
                    [$id]
                );

                $message = Message::where('ID', $id)->read();
                if (!$message || $message->resultCode !== 'MIM:RETRY') {
                    // Lost the race (already claimed/changed) — skip.
                    continue;
                }
                $stats['attempted']++;

                $result = $client->send($message->getNumber(), $message->getMessage());
                $stamp = date('Y-m-d H:i:s');

                if ($result['ok']) {
                    $tracking = $result['trackingId'] ?? '';
                    self::updateMessageRaw($id, [
                        'status' => 'Sent',
                        'deliveredDate' => $stamp,
                        'resultCode' => $tracking !== '' ? substr('MIM:' . $tracking, 0, 64) : 'MIM:',
                        'errorCode' => null,
                    ]);
                    $stats['sent']++;
                    error_log("MimSMS failed-retry OK messageID={$id} tracking={$tracking}");
                    try {
                        $message->setStatus('Sent');
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILOVER,
                            Telegram::formatMessageEvent(
                                'Failover',
                                $message,
                                'Route: MimSMS (retry after device Failed)'
                                . ($tracking !== '' ? "\nTracking: {$tracking}" : '')
                            )
                        );
                    } catch (Throwable $t) {
                        error_log('Telegram failed-retry notify: ' . $t->getMessage());
                    }
                } else {
                    // Single attempt only: keep Failed and mark so it is not retried again.
                    self::updateMessageRaw($id, [
                        'status' => 'Failed',
                        'deliveredDate' => $stamp,
                        'resultCode' => self::MIM_FAILED_MARK,
                        'errorCode' => null,
                    ]);
                    $stats['failed']++;
                    error_log('MimSMS failed-retry FAIL messageID=' . $id . ' ' . $result['message']);
                    try {
                        $message->setStatus('Failed');
                        Telegram::notifyEvent(
                            Telegram::EVENT_FAILOVER,
                            Telegram::formatMessageEvent(
                                'Failover FAIL',
                                $message,
                                "Route: MimSMS (retry after device Failed)\nError: " . $result['message']
                            )
                        );
                    } catch (Throwable $t) {
                        error_log('Telegram failed-retry notify: ' . $t->getMessage());
                    }
                }
            } catch (Throwable $t) {
                try {
                    $db->reset();
                } catch (Throwable $ignore) {
                }
                error_log('MimSMS failed-retry error messageID=' . $id . ': ' . $t->getMessage());
            }
        }

        return $stats;
    }

    /**
     * Poll MimSMS DLR for failover messages still in Sent.
     *
     * @return array{checked:int,delivered:int,failed:int,pending:int}
     */
    public static function processDeliveryReports(): array
    {
        $stats = ['checked' => 0, 'delivered' => 0, 'failed' => 0, 'pending' => 0];
        $client = self::fromConfig();
        if ($client === null) {
            return $stats;
        }
        self::ensureResultCodeColumn();

        $db = MysqliDb::getInstance();
        $rows = $db->rawQuery(
            "SELECT ID, number, resultCode
             FROM Message
             WHERE status = 'Sent'
               AND resultCode LIKE 'MIM:%'
               AND resultCode <> 'MIM:'
             ORDER BY COALESCE(deliveredDate, sentDate) ASC
             LIMIT 40"
        );
        if (empty($rows)) {
            return $stats;
        }

        foreach ($rows as $row) {
            $stats['checked']++;
            $id = (int)$row['ID'];
            $tracking = substr((string)$row['resultCode'], 4);
            if ($tracking === '') {
                continue;
            }
            try {
                $dlr = $client->checkDelivery((string)$row['number'], $tracking);
                if ($dlr['state'] === 'delivered') {
                    self::updateMessageRaw($id, [
                        'status' => 'Delivered',
                        'deliveredDate' => date('Y-m-d H:i:s'),
                    ]);
                    $stats['delivered']++;
                    error_log("MimSMS DLR Delivered messageID={$id} tracking={$tracking}");
                } elseif ($dlr['state'] === 'failed') {
                    self::updateMessageRaw($id, [
                        'status' => 'Failed',
                        'deliveredDate' => date('Y-m-d H:i:s'),
                    ]);
                    $stats['failed']++;
                    error_log("MimSMS DLR Failed messageID={$id} tracking={$tracking} {$dlr['message']}");
                } else {
                    $stats['pending']++;
                }
            } catch (Throwable $t) {
                try {
                    $db->reset();
                } catch (Throwable $ignore) {
                }
                error_log("MimSMS DLR error messageID={$id}: " . $t->getMessage());
            }
        }

        return $stats;
    }
}
