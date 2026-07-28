<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

$kelasFilter = trim((string) ($_GET['kelas_filter'] ?? ''));
$jurusanFilter = trim((string) ($_GET['jurusan_filter'] ?? ''));
$jabatanFilter = trim((string) ($_GET['jabatan_filter'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));

$clauses = ['a.is_deleted = 0'];
$params = [];

if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
    $clauses[] = 'a.kelas = ?';
    $params[] = $kelasFilter;
}
if ($jurusanFilter !== '') {
    $clauses[] = "TRIM(a.jurusan) = ?";
    $params[] = $jurusanFilter;
}
if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
    $clauses[] = 'a.jabatan = ?';
    $params[] = $jabatanFilter;
}
if ($search !== '') {
    $clauses[] = '(a.nama LIKE ? OR a.nis LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$sql = '
    SELECT a.kode_qr, a.nama, a.kelas, a.jurusan, a.nis, a.jabatan, a.status
    FROM anggota a
    WHERE ' . implode(' AND ', $clauses) . '
    ORDER BY a.nama
';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="anggota-nkksmart-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['kode_qr', 'nama', 'kelas', 'jurusan', 'nis', 'jabatan', 'status']);

foreach ($rows as $row) {
    fputcsv($out, [
        $row['kode_qr'],
        $row['nama'],
        $row['kelas'],
        $row['jurusan'],
        $row['nis'],
        $row['jabatan'],
        $row['status'],
    ]);
}

fclose($out);
exit;
