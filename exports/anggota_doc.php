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

header('Content-Type: application/msword');
header('Content-Disposition: attachment; filename="anggota-nkksmart-' . date('Ymd-His') . '.doc"');
?>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Anggota NKKSmart</title>
</head>
<body>
<div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
    <img src="../assets/img/nkk.png" alt="logo" style="width:48px;height:48px;object-fit:cover;border-radius:8px;">
    <div>
        <h2 style="margin:0 0 4px;">Data Anggota NKKSmart</h2>
        <p style="margin:0;color:#555;">Format tabel ini bisa di-import kembali melalui menu Pengaturan.</p>
    </div>
</div>

<table border="1" cellpadding="6" cellspacing="0">
    <tr style="background:#f3f3f3;">
        <th>kode_qr</th>
        <th>nama</th>
        <th>kelas</th>
        <th>jurusan</th>
        <th>nis</th>
        <th>jabatan</th>
        <th>status</th>
    </tr>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= htmlspecialchars((string) $row['kode_qr']) ?></td>
            <td><?= htmlspecialchars((string) $row['nama']) ?></td>
            <td><?= htmlspecialchars((string) $row['kelas']) ?></td>
            <td><?= htmlspecialchars((string) $row['jurusan']) ?></td>
            <td><?= htmlspecialchars((string) $row['nis']) ?></td>
            <td><?= htmlspecialchars((string) $row['jabatan']) ?></td>
            <td><?= htmlspecialchars((string) $row['status']) ?></td>
        </tr>
    <?php endforeach; ?>
</table>
</body>
</html>
