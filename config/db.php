<?php
declare(strict_types=1);

require_once __DIR__ . '/koneksi.php';

function db(): PDO
{
    global $hostname, $database_name, $username, $password;

    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = $hostname ?: 'db'; // <- penting
    $dbName = $database_name ?: 'belajar_docker';
    $user = $username ?: 'root';
    $pass = $password ?: 'root';

    $dsn = "mysql:host={$host};dbname={$dbName};charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);

    $pdo->exec("SET time_zone = '+07:00'");

    return $pdo;
}