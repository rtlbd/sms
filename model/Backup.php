<?php

/**
 * Local DB backup / restore with optional Telegram notification.
 */
class Backup
{
    public const DIR_NAME = 'backups';
    public const FILE_PREFIX = 'sms-';
    public const CONFIRM_RESTORE = 'RESTORE';
    public const TELEGRAM_MAX_BYTES = 45000000; // leave headroom under Telegram's 50MB

    public static function directory(): string
    {
        $dir = rtrim(__DIR__ . '/../' . self::DIR_NAME, '/');
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new Exception(__('error_backup_directory'));
            }
        }
        // Block web access if served somehow
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /**
     * @return array{ok:bool,file:?string,path:?string,size:int,message:string}
     */
    public static function create(bool $notify = true, string $source = 'manual'): array
    {
        $dir = self::directory();
        $stamp = date('Ymd-His');
        $filename = self::FILE_PREFIX . $stamp . '.sql.gz';
        $path = $dir . '/' . $filename;
        $tmpSql = $dir . '/.' . $filename . '.tmp.sql';

        try {
            self::runDump($tmpSql);
            if (!is_file($tmpSql) || filesize($tmpSql) < 32) {
                throw new Exception(__('error_backup_empty'));
            }
            self::gzipFile($tmpSql, $path);
            @unlink($tmpSql);

            self::prune();
            $size = (int)filesize($path);
            $message = __('success_backup_created', [
                'file' => $filename,
                'size' => self::formatBytes($size),
            ]);

            if ($notify) {
                self::notifyTelegram(true, $filename, $size, $source, null, $path);
            }

            return [
                'ok' => true,
                'file' => $filename,
                'path' => $path,
                'size' => $size,
                'message' => $message,
            ];
        } catch (Throwable $t) {
            @unlink($tmpSql);
            @unlink($path);
            if ($notify) {
                self::notifyTelegram(false, $filename, 0, $source, $t->getMessage(), null);
            }
            return [
                'ok' => false,
                'file' => null,
                'path' => null,
                'size' => 0,
                'message' => $t->getMessage(),
            ];
        }
    }

    /**
     * @return array<int, array{file:string,size:int,mtime:int,sizeLabel:string,mtimeLabel:string}>
     */
    public static function listFiles(): array
    {
        $dir = self::directory();
        $files = glob($dir . '/' . self::FILE_PREFIX . '*.sql.gz') ?: [];
        $out = [];
        foreach ($files as $path) {
            $file = basename($path);
            if (!self::isSafeFilename($file)) {
                continue;
            }
            $size = (int)filesize($path);
            $mtime = (int)filemtime($path);
            $out[] = [
                'file' => $file,
                'size' => $size,
                'mtime' => $mtime,
                'sizeLabel' => self::formatBytes($size),
                'mtimeLabel' => date('Y-m-d H:i:s', $mtime),
            ];
        }
        usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    public static function resolvePath(string $filename): string
    {
        $filename = basename($filename);
        if (!self::isSafeFilename($filename)) {
            throw new Exception(__('error_backup_invalid_file'));
        }
        $path = self::directory() . '/' . $filename;
        if (!is_file($path)) {
            throw new Exception(__('error_backup_not_found'));
        }
        return $path;
    }

    public static function delete(string $filename): void
    {
        $path = self::resolvePath($filename);
        if (!@unlink($path)) {
            throw new Exception(__('error_backup_delete'));
        }
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function restore(string $filename, string $confirm, bool $notify = true): array
    {
        if (trim($confirm) !== self::CONFIRM_RESTORE) {
            return ['ok' => false, 'message' => __('error_backup_restore_confirm')];
        }

        try {
            $path = self::resolvePath($filename);
            $tmpSql = self::directory() . '/.restore-' . uniqid('', true) . '.sql';
            self::gunzipFile($path, $tmpSql);
            self::runImport($tmpSql);
            @unlink($tmpSql);

            $message = __('success_backup_restored', ['file' => basename($path)]);
            if ($notify) {
                self::notifyTelegram(true, basename($path), (int)filesize($path), 'restore', null, null);
            }
            return ['ok' => true, 'message' => $message];
        } catch (Throwable $t) {
            if (!empty($tmpSql)) {
                @unlink($tmpSql);
            }
            if ($notify) {
                self::notifyTelegram(false, $filename, 0, 'restore', $t->getMessage(), null);
            }
            return ['ok' => false, 'message' => $t->getMessage()];
        }
    }

    /**
     * Save an uploaded backup into the local directory.
     *
     * @return array{ok:bool,file:?string,message:string}
     */
    public static function storeUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new Exception(__('error_backup_upload'));
        }
        $original = basename((string)($file['name'] ?? ''));
        if (!preg_match('/\.sql(\.gz)?$/i', $original)) {
            throw new Exception(__('error_backup_invalid_file'));
        }

        $stamp = date('Ymd-His');
        $filename = self::FILE_PREFIX . 'upload-' . $stamp . (str_ends_with(strtolower($original), '.gz') ? '.sql.gz' : '.sql');
        if (!str_ends_with($filename, '.gz')) {
            // normalize to .sql.gz
            $tmp = self::directory() . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $tmp)) {
                throw new Exception(__('error_backup_upload'));
            }
            $gzName = $filename . '.gz';
            self::gzipFile($tmp, self::directory() . '/' . $gzName);
            @unlink($tmp);
            $filename = $gzName;
        } else {
            $dest = self::directory() . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                throw new Exception(__('error_backup_upload'));
            }
        }

        self::prune();
        return [
            'ok' => true,
            'file' => $filename,
            'message' => __('success_backup_uploaded', ['file' => $filename]),
        ];
    }

    public static function prune(): void
    {
        $keep = (int)(Setting::get('backup_keep_count') ?: 14);
        if ($keep < 1) {
            $keep = 14;
        }
        $files = self::listFiles();
        foreach (array_slice($files, $keep) as $entry) {
            @unlink(self::directory() . '/' . $entry['file']);
        }
    }

    /**
     * Run at most once per calendar day when scheduled hour is reached.
     */
    public static function maybeRunScheduled(): void
    {
        if (Setting::get('backup_schedule_enabled') !== '1') {
            return;
        }
        $hour = (int)(Setting::get('backup_schedule_hour') !== '' ? Setting::get('backup_schedule_hour') : 3);
        $hour = max(0, min(23, $hour));
        if ((int)date('G') !== $hour) {
            return;
        }
        $today = date('Y-m-d');
        if (Setting::get('backup_last_run_date') === $today) {
            return;
        }
        $result = self::create(true, 'schedule');
        Setting::apply(['backup_last_run_date' => $today]);
        if (!$result['ok']) {
            error_log('Scheduled backup failed: ' . $result['message']);
        }
    }

    public static function isSafeFilename(string $filename): bool
    {
        return (bool)preg_match('/^' . preg_quote(self::FILE_PREFIX, '/') . '[A-Za-z0-9._-]+\.sql\.gz$/', $filename);
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 2) . ' MB';
    }

    private static function runDump(string $outSql): void
    {
        $bin = self::findBinary(['mariadb-dump', 'mysqldump']);
        if ($bin === null) {
            throw new Exception(__('error_backup_client_missing'));
        }
        $errFile = $outSql . '.err';
        $cmd = sprintf(
            '%s --single-transaction --quick --routines --triggers -h%s -P%d -u%s %s > %s 2>%s',
            escapeshellarg($bin),
            escapeshellarg(DB_SERVER),
            3306,
            escapeshellarg(DB_USER),
            escapeshellarg(DB_NAME),
            escapeshellarg($outSql),
            escapeshellarg($errFile)
        );
        $prev = getenv('MYSQL_PWD');
        putenv('MYSQL_PWD=' . DB_PASS);
        $exit = 0;
        system($cmd, $exit);
        if ($prev === false) {
            putenv('MYSQL_PWD');
        } else {
            putenv('MYSQL_PWD=' . $prev);
        }
        $err = is_file($errFile) ? trim((string)file_get_contents($errFile)) : '';
        @unlink($errFile);
        if ($exit !== 0) {
            throw new Exception(__('error_backup_dump') . ($err !== '' ? ': ' . $err : ''));
        }
    }

    private static function runImport(string $sqlFile): void
    {
        $bin = self::findBinary(['mariadb', 'mysql']);
        if ($bin === null) {
            throw new Exception(__('error_backup_client_missing'));
        }
        $errFile = $sqlFile . '.err';
        $cmd = sprintf(
            '%s -h%s -P%d -u%s %s < %s 2>%s',
            escapeshellarg($bin),
            escapeshellarg(DB_SERVER),
            3306,
            escapeshellarg(DB_USER),
            escapeshellarg(DB_NAME),
            escapeshellarg($sqlFile),
            escapeshellarg($errFile)
        );
        $prev = getenv('MYSQL_PWD');
        putenv('MYSQL_PWD=' . DB_PASS);
        $exit = 0;
        system($cmd, $exit);
        if ($prev === false) {
            putenv('MYSQL_PWD');
        } else {
            putenv('MYSQL_PWD=' . $prev);
        }
        $err = is_file($errFile) ? trim((string)file_get_contents($errFile)) : '';
        @unlink($errFile);
        if ($exit !== 0) {
            throw new Exception(__('error_backup_restore') . ($err !== '' ? ': ' . $err : ''));
        }
    }

    private static function findBinary(array $names): ?string
    {
        foreach ($names as $name) {
            $path = trim((string)shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
            if ($path !== '') {
                return $path;
            }
        }
        return null;
    }

    private static function gzipFile(string $src, string $dest): void
    {
        $in = fopen($src, 'rb');
        $out = gzopen($dest, 'wb9');
        if (!$in || !$out) {
            throw new Exception(__('error_backup_compress'));
        }
        while (!feof($in)) {
            $chunk = fread($in, 1048576);
            if ($chunk === false) {
                break;
            }
            gzwrite($out, $chunk);
        }
        fclose($in);
        gzclose($out);
    }

    private static function gunzipFile(string $src, string $dest): void
    {
        $in = gzopen($src, 'rb');
        $out = fopen($dest, 'wb');
        if (!$in || !$out) {
            throw new Exception(__('error_backup_decompress'));
        }
        while (!gzeof($in)) {
            $chunk = gzread($in, 1048576);
            if ($chunk === false) {
                break;
            }
            fwrite($out, $chunk);
        }
        gzclose($in);
        fclose($out);
    }

    private static function notifyTelegram(
        bool $ok,
        string $filename,
        int $size,
        string $source,
        ?string $error,
        ?string $path
    ): void {
        try {
            $status = $ok ? 'OK' : 'FAIL';
            $lines = [
                "[Backup {$status}]",
                'Source: ' . $source,
                'File: ' . $filename,
                'Size: ' . self::formatBytes($size),
                'Time: ' . date('Y-m-d H:i:s T'),
            ];
            if ($error) {
                $lines[] = 'Error: ' . $error;
            }
            $text = implode("\n", $lines);
            Telegram::notifyEvent(Telegram::EVENT_BACKUP, $text);

            if (
                $ok
                && $path
                && is_file($path)
                && Setting::get('backup_telegram_send_file') === '1'
                && Telegram::isEnabled()
                && Telegram::eventEnabled(Telegram::EVENT_BACKUP)
                && filesize($path) > 0
                && filesize($path) <= self::TELEGRAM_MAX_BYTES
            ) {
                Telegram::sendDocument($path, "SMS backup: {$filename}");
            }
        } catch (Throwable $t) {
            error_log('Backup Telegram notify: ' . $t->getMessage());
        }
    }
}
