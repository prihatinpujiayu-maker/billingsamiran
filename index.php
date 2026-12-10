<?php
session_start();
require_once __DIR__ . '/helpers_samiran.php';

salamRequireLogin();

header('Location: dashboard_billing_samiran.php');
exit;
?>
