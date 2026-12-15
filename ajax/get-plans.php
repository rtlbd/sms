<?php


/**
 * @noinspection BadExpressionStatementJS
 * @noinspection CommaExpressionJS
 */

try {
    require_once __DIR__ . "/../includes/ajax_protect.php";
    require_once __DIR__ . "/../includes/login.php";

    if ($_SESSION["isAdmin"]) {
        $plans = Plan::read_all();
        $data = [];
        foreach ($plans as $plan) {
            $row = [];
            $name = htmlentities($plan->name, ENT_QUOTES);
            $contacts = is_null($plan->getContacts()) ? 'null' : $plan->getContacts();
            $devices = is_null($plan->getDevices()) ? 'null' : $plan->getDevices();
            $credits = is_null($plan->getCredits()) ? 'null' : $plan->getCredits();
            $apiMinute = is_null($plan->getApiRateLimitPerMinute()) ? 'null' : $plan->getApiRateLimitPerMinute();
            $apiDay = is_null($plan->getApiRateLimitPerDay()) ? 'null' : $plan->getApiRateLimitPerDay();
            $row[] = "<label><input type='checkbox' name='plans[]' class='remove-plans' onchange='toggleRemove()' value='{$plan->getID()}'></label>";
            $row[] = "<a href=\"#plans\" onclick=\"editPlan('{$name}', {$credits}, {$devices}, {$contacts}, {$apiMinute}, {$apiDay}, {$plan->getEnabled()}, {$plan->getID()})\">{$name}</a>";
            $row[] = is_null($plan->getDevices()) ? '&infin;' : $plan->getDevices();
            $row[] = is_null($plan->getContacts()) ? '&infin;' : $plan->getContacts();
            $row[] = is_null($plan->getCredits()) ? '&infin;' : $plan->getCredits();
            $row[] = is_null($plan->getApiRateLimitPerMinute())
                ? __("default")
                : ($plan->getApiRateLimitPerMinute() === 0 ? '&infin;' : $plan->getApiRateLimitPerMinute());
            $row[] = is_null($plan->getApiRateLimitPerDay())
                ? __("default")
                : ($plan->getApiRateLimitPerDay() === 0 ? '&infin;' : $plan->getApiRateLimitPerDay());
            $row[] = "{$plan->getPrice()} {$plan->getCurrency()}";
            $frequencyUnit = ucfirst(__(strtolower($plan->getFrequencyUnit())));
            $row[] = "{$plan->getFrequency()} {$frequencyUnit}";
            $row[] = $plan->getTotalCycles() == 0 ? "&infin;" : $plan->getTotalCycles();
            $row[] = $plan->getEnabled() ? "<i class='fa fa-check'></i>" : "<i class='fa fa-close'></i>";
            $data[] = $row;
        }

        echo json_encode([
            "data" => $data
        ]);
    }
} catch (Throwable $t) {
    echo json_encode(array(
        'error' => $t->getMessage()
    ));
}

