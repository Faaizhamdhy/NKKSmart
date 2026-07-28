<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'NKKSmart');
define('APP_URL', rtrim((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\'));
define('SESSION_NAME', 'nkksmart_admin_session');

