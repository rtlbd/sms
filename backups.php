<?php


require_once __DIR__ . "/includes/login.php";

if (!$_SESSION["isAdmin"]) {
    http_response_code(403);
    die("HTTP Error 403 - Forbidden");
}

$title = __("application_title") . " | " . __("backups");
require_once __DIR__ . "/includes/header.php";

$files = Backup::listFiles();
$scheduleEnabled = Setting::get("backup_schedule_enabled") === "1";
$scheduleHour = Setting::get("backup_schedule_hour") !== "" ? Setting::get("backup_schedule_hour") : "3";
$keepCount = Setting::get("backup_keep_count") !== "" ? Setting::get("backup_keep_count") : "14";
?>
<div class="content-wrapper">
    <section class="content-header">
        <h1><?= __("backups"); ?></h1>
    </section>
    <section class="content">
        <div class="row">
            <div class="col-md-4">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("create_backup"); ?></h3>
                    </div>
                    <div class="box-body">
                        <p class="text-muted"><?= __("backup_help"); ?></p>
                        <button type="button" id="createBackupBtn" class="btn btn-primary">
                            <i class="fa fa-database"></i>&nbsp;<?= __("create_backup"); ?>
                        </button>
                    </div>
                </div>
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("upload_backup"); ?></h3>
                    </div>
                    <form id="uploadBackupForm" enctype="multipart/form-data">
                        <div class="box-body">
                            <input type="file" name="backup" id="backupUploadInput" accept=".gz,.sql,application/gzip" required>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-default" id="uploadBackupBtn">
                                <i class="fa fa-upload"></i>&nbsp;<?= __("upload_backup"); ?>
                            </button>
                        </div>
                    </form>
                </div>
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("backup_schedule"); ?></h3>
                    </div>
                    <div class="box-body">
                        <p>
                            <?= __("enabled"); ?>:
                            <strong><?= $scheduleEnabled ? __("yes") : __("no"); ?></strong><br>
                            <?= __("backup_schedule_hour_label"); ?>:
                            <strong><?= htmlentities($scheduleHour, ENT_QUOTES); ?>:00</strong><br>
                            <?= __("backup_keep_count_label"); ?>:
                            <strong><?= htmlentities($keepCount, ENT_QUOTES); ?></strong>
                        </p>
                        <a href="settings.php" class="btn btn-default btn-sm">
                            <i class="fa fa-gear"></i>&nbsp;<?= __("settings"); ?>
                        </a>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("local_backups"); ?></h3>
                    </div>
                    <div class="box-body table-responsive">
                        <table class="table table-bordered table-striped" id="backupsTable">
                            <thead>
                            <tr>
                                <th><?= __("file"); ?></th>
                                <th><?= __("size"); ?></th>
                                <th><?= __("date_added"); ?></th>
                                <th><?= __("actions"); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($files)) { ?>
                                <tr><td colspan="4"><?= __("no_data"); ?></td></tr>
                            <?php } ?>
                            <?php foreach ($files as $entry) { ?>
                                <tr data-file="<?= htmlentities($entry['file'], ENT_QUOTES); ?>">
                                    <td><?= htmlentities($entry['file'], ENT_QUOTES); ?></td>
                                    <td><?= htmlentities($entry['sizeLabel'], ENT_QUOTES); ?></td>
                                    <td><?= htmlentities($entry['mtimeLabel'], ENT_QUOTES); ?></td>
                                    <td>
                                        <a class="btn btn-xs btn-default"
                                           href="ajax/backup-download.php?file=<?= urlencode($entry['file']); ?>">
                                            <i class="fa fa-download"></i>
                                        </a>
                                        <button type="button" class="btn btn-xs btn-warning restore-backup">
                                            <i class="fa fa-undo"></i>
                                        </button>
                                        <button type="button" class="btn btn-xs btn-danger delete-backup">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
<?php require_once __DIR__ . "/includes/footer.php"; ?>
<?php require_once __DIR__ . "/includes/common-js.php"; ?>
<script type="text/javascript">
    $(function () {
        $('#createBackupBtn').click(function () {
            const btn = $(this);
            btn.prop('disabled', true);
            ajaxRequest('ajax/backup-create.php', new FormData()).then(function (msg) {
                toastr.success(msg);
                setTimeout(function () { location.reload(); }, 800);
            }).catch(function (err) {
                toastr.error(err);
            }).finally(function () {
                btn.prop('disabled', false);
            });
        });

        $('#uploadBackupForm').submit(function (e) {
            e.preventDefault();
            const btn = $('#uploadBackupBtn');
            btn.prop('disabled', true);
            const data = new FormData(this);
            ajaxRequest('ajax/backup-upload.php', data).then(function (msg) {
                toastr.success(msg);
                setTimeout(function () { location.reload(); }, 800);
            }).catch(function (err) {
                toastr.error(err);
            }).finally(function () {
                btn.prop('disabled', false);
            });
        });

        $(document).on('click', '.delete-backup', function () {
            const file = $(this).closest('tr').data('file');
            if (!confirm(<?= json_encode(__("backup_delete_confirm")); ?>)) {
                return;
            }
            const fd = new FormData();
            fd.append('file', file);
            ajaxRequest('ajax/backup-delete.php', fd).then(function (msg) {
                toastr.success(msg);
                setTimeout(function () { location.reload(); }, 500);
            }).catch(function (err) {
                toastr.error(err);
            });
        });

        $(document).on('click', '.restore-backup', function () {
            const file = $(this).closest('tr').data('file');
            const confirmText = prompt(<?= json_encode(__("backup_restore_prompt")); ?>);
            if (confirmText === null) {
                return;
            }
            const fd = new FormData();
            fd.append('file', file);
            fd.append('confirm', confirmText);
            ajaxRequest('ajax/backup-restore.php', fd).then(function (msg) {
                toastr.success(msg);
            }).catch(function (err) {
                toastr.error(err);
            });
        });
    });
</script>
