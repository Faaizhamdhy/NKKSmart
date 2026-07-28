<?php
declare(strict_types=1);

$hostname = getenv('DB_HOST') ?: 'db';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: 'root';
$database_name = 'zeoststo_nkksmart';

$db = mysqli_connect($hostname, $username, $password, $database_name);
if (!$db) {
    die('Koneksi database gagal: ' . mysqli_connect_error());
}

mysqli_set_charset($db, 'utf8mb4');
