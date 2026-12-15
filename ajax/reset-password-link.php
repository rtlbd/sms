<?php


/**
 * @var User $logged_in_user
 */

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/session.php";

    $login = '';
    if (!empty($_POST["login"])) {
        $login = (string)$_POST["login"];
    } elseif (!empty($_POST["email"])) {
        $login = (string)$_POST["email"];
    }

    if ($login !== '') {
        $user = User::findByLogin($login);
        if (!$user) {
            throw new Exception(__("error_account_not_exist"));
        }

        $admin = User::getAdmin();
        $from = array($admin->getEmail(), $admin->getName());
        $to = array($user->getEmail(), $user->getName());
        $subject = __("reset_password_link_email_subject", ["app" => __("application_title")]);
        $serverURL = getServerURL();
        $code = urlencode(encrypt(time(), $user->getPassword(), $user->getDateAdded()->format(DATE_RFC850)));
        $email = urlencode($user->getEmail());
        $body = __("reset_password_link_email_body", ["app" => __("application_title"), "user" => htmlentities($user->getName(), ENT_QUOTES), "userEmail" => $email, "admin" => htmlentities($admin->getName(), ENT_QUOTES), "adminEmail" => $admin->getEmail(), "code" => $code, "server" => $serverURL]);
        try {
            sendEmail($from, $to, $subject, $body);
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            throw new Exception(__("error_send_email_reset_password") . " {$e->errorMessage()}");
        }
        echo json_encode([
            'result' => __("success_password_reset_link")
        ]);
    }
} catch (Throwable $t) {
    echo json_encode(array(
        'error' => $t->getMessage()
    ));
}
