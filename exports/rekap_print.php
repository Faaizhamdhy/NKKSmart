<?php
declare(strict_types=1);
require __DIR__ . '/_rekap_data.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Rekap</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #222; padding: 6px; font-size: 12px; text-align: center; }
        th:first-child, td:first-child,
        th:nth-child(2), td:nth-child(2),
        th:nth-child(3), td:nth-child(3),
        th:nth-child(4), td:nth-child(4),
        th:nth-child(5), td:nth-child(5) { text-align: left; }
        .ok { color: #17844c; font-weight: 700; }
        .no { color: #c13232; font-weight: 700; }
        .libur { color: #2563eb; font-weight: 700; }
    </style>
</head>
<body onload="window.print()">
<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
    <img src="../assets/img/nkk.png" alt="logo" style="width:46px;height:46px;object-fit:cover;border-radius:8px;">
    <h2 style="margin:0;">Rekap Kehadiran NKKSmart</h2>
</div>
<table>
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
        <th>Total</th>
        <th>%</th>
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
                        <span class="libur">●</span>
                    <?php elseif (!empty($attMap[(int) $a['id']][(int) $m['id']])): ?>
                        <span class="ok">✔</span>
                    <?php else: ?>
                        <span class="no">−</span>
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
