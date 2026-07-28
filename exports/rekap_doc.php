<?php
declare(strict_types=1);
require __DIR__ . '/_rekap_data.php';

header('Content-Type: application/msword');
header('Content-Disposition: attachment; filename="rekap-kehadiran-' . date('Ymd-His') . '.doc"');
?>
<html lang="id">
<head><meta charset="UTF-8"><title>Rekap Kehadiran</title></head>
<body>
<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
    <img src="../assets/img/nkk.png" alt="logo" style="width:48px;height:48px;object-fit:cover;border-radius:8px;">
    <h2 style="margin:0;">Rekap Kehadiran NKKSmart</h2>
</div>
<table border="1" cellpadding="5" cellspacing="0">
    <tr>
        <th>Nama</th>
        <th>Kelas</th>
        <th>NIS</th>
        <th>Jenis Kelamin</th>
        <th>Jurusan</th>
        <?php foreach ($meetings as $m): ?>
            <?php
            $tanggal = strtotime((string) ($m['tanggal'] ?? ''));
            $bulan = $tanggal ? date('M', $tanggal) : '-';
            $tgl = $tanggal ? date('d', $tanggal) : '-';
            ?>
            <th><?= htmlspecialchars($bulan) ?><br><small><?= htmlspecialchars($tgl) ?></small></th>
        <?php endforeach; ?>
        <th>Total Hadir</th>
        <th>Persentase Hadir</th>
        <th>Jabatan</th>
    </tr>
    <?php $meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0)); ?>
    <?php foreach ($anggota as $a): ?>
        <?php
        $totalHadir = 0;
        foreach ($meetings as $m) {
            if ((int) ($m['is_libur'] ?? 0) === 1) {
                continue;
            }
            if (!empty($attMap[(int) $a['id']][(int) $m['id']])) {
                $totalHadir++;
            }
        }
        ?>
        <tr>
            <td><?= htmlspecialchars((string) $a['nama']) ?></td>
            <td><?= htmlspecialchars((string) $a['kelas']) ?></td>
            <td><?= htmlspecialchars((string) $a['nis']) ?></td>
            <td><?= htmlspecialchars((string) $a['jenis_kelamin']) ?></td>
            <td><?= htmlspecialchars((string) $a['jurusan']) ?></td>
            <?php foreach ($meetings as $m): ?>
                <td>
                    <?php if ((int) ($m['is_libur'] ?? 0) === 1): ?>
                        <span style="color:#2563eb;font-weight:bold;">●</span>
                    <?php elseif (!empty($attMap[(int) $a['id']][(int) $m['id']])): ?>
                        <span style="color:#17844c;font-weight:bold;">✔</span>
                    <?php else: ?>
                        <span style="color:#c13232;font-weight:bold;">−</span>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            <td><?= $totalHadir ?></td>
            <td><?= $meetingAktifCount > 0 ? round(($totalHadir / $meetingAktifCount) * 100, 1) : 0 ?>%</td>
            <td><?= htmlspecialchars((string) $a['jabatan']) ?></td>
        </tr>
    <?php endforeach; ?>
</table>
</body>
</html>
