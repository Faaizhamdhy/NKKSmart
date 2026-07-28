<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json');

db()->exec("
    CREATE TABLE IF NOT EXISTS geofence_settings (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        lat DOUBLE NULL,
        lng DOUBLE NULL,
        radius INT NOT NULL DEFAULT 600,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
db()->exec("INSERT INTO geofence_settings (id, radius, updated_at) VALUES (1, 600, NOW()) ON DUPLICATE KEY UPDATE id = id");

$stmt = db()->query("SELECT lat, lng, radius, updated_at FROM geofence_settings WHERE id = 1 LIMIT 1");
$row = $stmt->fetch() ?: null;

if (!$row || $row['lat'] === null || $row['lng'] === null) {
    echo json_encode([
        'ok' => true,
        'configured' => false,
        'message' => 'Lokasi geofence belum diset. Scan diizinkan.'
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'configured' => true,
    'lat' => (float) $row['lat'],
    'lng' => (float) $row['lng'],
    'radius' => (int) $row['radius'],
    'updated_at' => $row['updated_at'],
]);
