<?php
// ITFlow's functions on the command line - $argv[1] is the ITFlow folder
chdir($argv[1] . '/admin');
$_SERVER['DOCUMENT_ROOT'] = $argv[1];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'test';
$session_user_id = 1;
$session_name = 'Sam Taylor';
$session_ip = '127.0.0.1';
$session_user_agent = 'test';
require_once '../config.php';
require_once '../functions.php';
require_once '../includes/load_global_settings.php';
require_once '../functions/email_preview.php';
