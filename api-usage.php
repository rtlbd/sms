<?php


require_once __DIR__ . "/includes/login.php";

if (!$_SESSION["isAdmin"]) {
    http_response_code(403);
    die("HTTP Error 403 - Forbidden");
}

$title = __("application_title") . " | " . __("api_usage_report");

require_once __DIR__ . "/includes/header.php";

$enabled = Setting::get("api_rate_limit_enabled") === "1";
$defaultMinute = Setting::get("default_api_rate_limit_per_minute") !== ""
    ? Setting::get("default_api_rate_limit_per_minute")
    : "60";
$defaultDay = Setting::get("default_api_rate_limit_per_day") !== ""
    ? Setting::get("default_api_rate_limit_per_day")
    : "10000";
$rows = ApiRateLimit::report();
?>
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            <?= __("api_usage_report"); ?>
            <small><?= $enabled ? __("enabled") : __("disabled"); ?> —
                <?= __("default_api_rate_limit_per_minute_label"); ?>: <?= htmlentities($defaultMinute, ENT_QUOTES); ?> /
                <?= __("default_api_rate_limit_per_day_label"); ?>: <?= htmlentities($defaultDay, ENT_QUOTES); ?>
            </small>
        </h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-xs-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("api_usage_report"); ?></h3>
                        <a href="manage-users.php" class="btn btn-default btn-sm pull-right">
                            <i class="fa fa-users"></i>&nbsp;<?= __("manage_users"); ?>
                        </a>
                    </div>
                    <div class="box-body table-responsive">
                        <table class="table table-bordered table-striped" id="apiUsageTable">
                            <thead>
                            <tr>
                                <th><?= __("name"); ?></th>
                                <th><?= __("email"); ?></th>
                                <th><?= __("mobile"); ?></th>
                                <th><?= __("api_usage_minute"); ?></th>
                                <th><?= __("api_usage_day"); ?></th>
                                <th><?= __("api_rate_limit_custom"); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $row) { ?>
                                <tr>
                                    <td><?= htmlentities($row["name"], ENT_QUOTES); ?></td>
                                    <td><?= htmlentities($row["email"], ENT_QUOTES); ?></td>
                                    <td><?= $row["mobile"] ? htmlentities($row["mobile"], ENT_QUOTES) : __("no_data"); ?></td>
                                    <td>
                                        <?= (int)$row["minuteUsed"]; ?> /
                                        <?= $row["minuteLimit"] > 0 ? (int)$row["minuteLimit"] : __("unlimited"); ?>
                                        <?php if ($row["minuteRemaining"] !== null) { ?>
                                            <small class="text-muted">(<?= __("remaining"); ?>: <?= (int)$row["minuteRemaining"]; ?>)</small>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?= (int)$row["dayUsed"]; ?> /
                                        <?= $row["dayLimit"] > 0 ? (int)$row["dayLimit"] : __("unlimited"); ?>
                                        <?php if ($row["dayRemaining"] !== null) { ?>
                                            <small class="text-muted">(<?= __("remaining"); ?>: <?= (int)$row["dayRemaining"]; ?>)</small>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?php
                                        $customParts = [];
                                        if ($row["customMinute"] !== null) {
                                            $customParts[] = __("api_rate_limit_per_minute_label") . ": " . (int)$row["customMinute"];
                                        }
                                        if ($row["customDay"] !== null) {
                                            $customParts[] = __("api_rate_limit_per_day_label") . ": " . (int)$row["customDay"];
                                        }
                                        echo $customParts ? htmlentities(implode(" · ", $customParts), ENT_QUOTES) : __("default");
                                        ?>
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
        $('#apiUsageTable').DataTable({
            <?php if (isset($dataTablesLanguage)) { ?>
            language: {url: "//cdn.datatables.net/plug-ins/1.13.10/i18n/<?=$dataTablesLanguage?>.json"},
            <?php } ?>
            order: [[0, "asc"]],
            pageLength: 25
        });
    });
</script>
