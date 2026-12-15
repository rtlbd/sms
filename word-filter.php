<?php

/**
 * @var User $logged_in_user
 */

require_once __DIR__ . "/includes/login.php";

if (!$_SESSION["isAdmin"]) {
    require_once __DIR__ . "/includes/header.php";
    echo '<div class="content-wrapper"><section class="content"><div class="alert alert-danger">'
        . htmlentities(__("error_dialog_message"), ENT_QUOTES)
        . '</div></section></div>';
    require_once __DIR__ . "/includes/footer.php";
    exit;
}

$title = __("application_title") . " | " . __("word_filter");
$users = User::where("isAdmin", 0)->read_all();
$filterEnabled = Setting::get("word_filter_enabled") === "1";
$filterMode = Setting::get("word_filter_mode") === "mask" ? "mask" : "block";

require_once __DIR__ . "/includes/header.php";
?>
<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1><?= __("word_filter"); ?></h1>
    </section>

    <section class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <div class="callout callout-info">
                            <h4 style="color: black"><?= __("hint"); ?></h4>
                            <p style="color: black"><?= __("word_filter_instruction"); ?></p>
                            <p style="color: black">
                                <?= __("word_filter_status_label"); ?>:
                                <strong><?= $filterEnabled ? __("enabled") : __("disabled"); ?></strong>
                                · <?= __("word_filter_mode_label"); ?>:
                                <strong><?= $filterMode === "mask" ? __("word_filter_mode_mask") : __("word_filter_mode_block"); ?></strong>
                                (<a href="settings.php"><?= __("settings"); ?></a>)
                            </p>
                        </div>
                        <div class="pull-left">
                            <select title="<?= __("user"); ?>" class="form-control select2" id="user" style="min-width: 220px">
                                <option value="global" selected><?= __("word_filter_global_list"); ?></option>
                                <?php
                                foreach ($users as $user) {
                                    createOption(strval($user), $user->getID(), false);
                                }
                                ?>
                            </select>
                        </div>
                        <div class="pull-right">
                            <button type="button" class="btn btn-primary"
                                    data-toggle="modal" data-target="#modal-add"><i
                                    class="icon fa fa-plus"></i><span
                                    class="hidden-xs hidden-sm">&nbsp;<?= __("add"); ?></span></button>
                            <button type="button" id="remove-selected" class="btn btn-danger" disabled><i
                                    class="icon fa fa-remove"></i><span
                                    class="hidden-xs hidden-sm">&nbsp;<?= __("remove"); ?></span></button>
                        </div>
                    </div>
                    <div class="box-body">
                        <table id="blocked-words" class="table table-bordered table-striped">
                            <thead>
                            <tr>
                                <th>
                                    <label>
                                        <input type="checkbox" id="check-all">
                                    </label>
                                </th>
                                <th><?= __("word_filter_word"); ?></th>
                                <th><?= __("word_filter_match_type"); ?></th>
                                <th><?= __("status"); ?></th>
                            </tr>
                            </thead>
                        </table>
                    </div>
                </div>

                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title"><?= __("word_filter_test_title"); ?></h3>
                    </div>
                    <div class="box-body">
                        <form id="testForm" method="post">
                            <div class="form-group">
                                <label for="testUserInput"><?= __("word_filter_test_as_user"); ?></label>
                                <select class="form-control select2" id="testUserInput" name="userID" style="width: 100%">
                                    <option value=""><?= __("word_filter_test_current_admin"); ?></option>
                                    <?php
                                    foreach ($users as $user) {
                                        createOption(strval($user), $user->getID(), false);
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="testMessageInput"><?= __("message"); ?></label>
                                <textarea rows="3" class="form-control" name="message" id="testMessageInput"
                                          placeholder="<?= __("word_filter_test_placeholder"); ?>"
                                          required="required"></textarea>
                            </div>
                            <button type="submit" id="testButton" class="btn btn-default">
                                <i class="fa fa-search"></i>&nbsp;<?= __("word_filter_test_run"); ?>
                            </button>
                        </form>
                        <pre id="testResult" style="margin-top: 15px; display: none; white-space: pre-wrap;"></pre>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modal-add">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title"><?= __("add") ?></h4>
                    </div>
                    <form role="form" id="addForm" method="post">
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="wordsInput"><?= __("word_filter_words"); ?></label>
                                <textarea rows="4" class="form-control" name="words" id="wordsInput"
                                          placeholder="<?= __("word_filter_words_placeholder"); ?>"
                                          required="required"></textarea>
                            </div>
                            <div class="form-group">
                                <label for="matchTypeInput"><?= __("word_filter_match_type"); ?></label>
                                <select class="form-control select2" name="matchType" id="matchTypeInput"
                                        style="width: 100%">
                                    <option value="whole"><?= __("word_filter_match_whole"); ?></option>
                                    <option value="contains"><?= __("word_filter_match_contains"); ?></option>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default pull-left" data-dismiss="modal"><i
                                        class="fa fa-remove"></i>&nbsp;<?= __("close") ?>
                            </button>
                            <button type="submit" name="add" id="addButton" class="btn btn-primary"><i
                                        class="fa fa-save"></i>&nbsp;<?= __("add"); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>
<?php require_once __DIR__ . "/includes/footer.php"; ?>
<?php require_once __DIR__ . "/includes/common-js.php"; ?>

<script type="text/javascript">
    const removeSelected = $('#remove-selected');

    function toggleRemove() {
        removeSelected.prop('disabled', $('input.remove-words:checked').length === 0);
    }

    $(function () {
        const checkAllInput = $('#check-all');
        const addButton = $('#addButton');
        const wordsTable = $('#blocked-words');
        const addForm = $('#addForm');
        const testForm = $('#testForm');
        const testResult = $('#testResult');
        const selectUser = $("#user");

        addForm.submit(function (event) {
            event.preventDefault();
            let postData = addForm.serialize();
            let url = "ajax/add-blocked-word.php?user=" + encodeURIComponent(selectUser.val());
            addButton.prop('disabled', true);
            const options = {positionClass: "toast-top-center", closeButton: true};
            ajaxRequest(url, postData).then(result => {
                toastr.success(result, null, options);
                reloadWords();
                event.target.reset();
                $('#modal-add').modal('hide');
            }).catch(reason => {
                toastr.error(reason, null, options);
            }).finally(() => {
                addButton.prop('disabled', false);
            });
        });

        testForm.submit(function (event) {
            event.preventDefault();
            $('#testButton').prop('disabled', true);
            $.ajax({
                type: "POST",
                url: "ajax/test-word-filter.php",
                dataType: "json",
                data: testForm.serialize()
            }).done(function (data) {
                if (data.error) {
                    toastr.error(data.error);
                    testResult.hide();
                    return;
                }
                const matched = (data.matched || []).join(', ') || '-';
                testResult.text(
                    data.result + "\n" +
                    "mode: " + data.mode + "\n" +
                    "matched: " + matched + "\n" +
                    "output:\n" + data.filtered
                ).show();
                if (data.allowed) {
                    toastr.success(data.result);
                } else {
                    toastr.warning(data.result);
                }
            }).fail(function () {
                toastr.error("<?= __("error_dialog_message"); ?>");
            }).always(function () {
                $('#testButton').prop('disabled', false);
            });
        });

        checkAllInput.click(function () {
            $('.remove-words').prop('checked', $(this).is(':checked'));
            toggleRemove();
        });

        const table = wordsTable.DataTable({
            <?php if (isset($dataTablesLanguage)) { ?>
            language: {
                url: "//cdn.datatables.net/plug-ins/1.13.10/i18n/<?=$dataTablesLanguage?>.json"
            },
            <?php } ?>
            autoWidth: false,
            pagingType: "simple",
            responsive: true,
            columnDefs: [{orderable: false, targets: 0}]
        });

        function resetChecks() {
            $('.remove-words').prop('checked', false);
            checkAllInput.prop('checked', false);
            removeSelected.prop('disabled', true);
        }

        function reloadWords() {
            table.ajax.reload();
            resetChecks();
        }

        selectUser.change(function () {
            table.ajax.url("ajax/get-blocked-words.php?user=" + encodeURIComponent($(this).val())).load();
            resetChecks();
        });
        selectUser.change();

        wordsTable.on('page.dt length.dt', resetChecks);

        removeSelected.click(function () {
            let postData = table.$('input').serialize();
            if (postData) {
                if (confirm("<?=__("word_filter_remove_confirmation");?>")) {
                    $(this).prop('disabled', true);
                    ajaxRequest("ajax/remove-blocked-words.php", postData).then(result => {
                        toastr.success(result);
                        reloadWords();
                    }).catch(reason => {
                        toastr.error(reason);
                        $(this).prop('disabled', false);
                    });
                }
            }
        });
    });
</script>
</body>
</html>
