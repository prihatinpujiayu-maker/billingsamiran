<?php
session_start();
require_once __DIR__ . '/helpers_salam.php';

salamRequireLogin();

header('Location: dashboard_salam.php');
exit;
?>
