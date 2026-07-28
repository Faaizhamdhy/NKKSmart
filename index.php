<?php
declare(strict_types=1);

if (!ob_get_level()) {
    ob_start();
}

require_once __DIR__ . '/config/auth.php';
require_login();

$page = $_GET['page'] ?? 'dashboard';
$allowedPages = [
    'dashboard' => 'Dashboard',
    'anggota' => 'Data Anggota',
    'pengurus' => 'Data Pengurus',
    'pertemuan' => 'Pertemuan',
    'lokasi' => 'Lokasi Geofence',
    'scan' => 'Scan Absensi',
    'rekap' => 'Rekap Kehadiran',
    'rekap_bulanan' => 'Rekap Bulanan',
    'settings' => 'Pengaturan'
];

if (!array_key_exists($page, $allowedPages)) {
    $page = 'dashboard';
}

$pageTitle = $allowedPages[$page] . ' - NKKSmart';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/pages/' . $page . '.php';
require_once __DIR__ . '/includes/footer.php';

if (ob_get_level()) {
    ob_end_flush();
}
