<?php
declare(strict_types=1);
require __DIR__ . '/_rekap_bulanan_data.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Rekap Bulanan</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; color: #222; }
        .head { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .head img { width: 46px; height: 46px; border-radius: 8px; object-fit: cover; }
        .meta { margin: 0 0 12px; font-size: 13px; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; min-width: 840px; }
        th, td { border: 1px solid #222; padding: 6px; font-size: 12px; vertical-align: top; text-align: center; }
        th:first-child, td:first-child,
        th:nth-child(2), td:nth-child(2),
        th:nth-child(3), td:nth-child(3),
        th:nth-child(4), td:nth-child(4),
        th:nth-child(5), td:nth-child(5) { text-align: left; }
        th { background: #f2f2f2; }
        .check { color: #17844c; font-weight: 700; }
        .cross { color: #c13232; font-weight: 700; }
        .libur { color: #2563eb; font-weight: 700; }
        @media print {
            * {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
            body { margin: 12mm; }
            .table-wrap { overflow: visible; }
            table { min-width: 0; width: 100%; }
            th, td { font-size: 11px; padding: 5px; }
        }
    </style>
</head>
<body onload="window.print()">
<div class="head">
    <img src="../assets/img/nkk.png" alt="Logo NKK">
    <h2 style="margin:0;">Rekap Bulanan NKKSmart</h2>
</div>
<p class="meta"><strong>Bulan:</strong> <?= htmlspecialchars($monthNames[$selectedMonth] . ' ' . $selectedYear) ?></p>
<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>Nama</th>
            <th>Kelas</th>
            <th>NIS</th>
            <th>Jenis Kelamin</th>
            <th>Jurusan</th>
            <?php foreach ($meetings as $idx => $meeting): ?>
                <th title="<?= htmlspecialchars(date('d M Y', strtotime((string) $meeting['tanggal'])) . ' | P' . (int) $meeting['pertemuan_ke']) ?>">
                    P<?= $idx + 1 ?>
                </th>
            <?php endforeach; ?>
            <th>Total</th>
            <th>%</th>
            <th>Jabatan</th>
        </tr>
    </thead>
    <tbody>
    <?php $meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0)); ?>
    <?php if (!$members): ?>
        <tr><td colspan="<?= 8 + $meetingCount ?>" style="text-align:center;">Belum ada data anggota untuk filter ini.</td></tr>
    <?php elseif (!$meetings): ?>
        <tr><td colspan="<?= 8 + $meetingCount ?>" style="text-align:center;">Belum ada pertemuan pada bulan ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($members as $member): ?>
        <?php
        $totalHadir = 0;
        foreach ($meetings as $meeting) {
            if ((int) ($meeting['is_libur'] ?? 0) === 1) {
                continue;
            }
            if (!empty($attMap[(int) $member['id']][(int) $meeting['id']])) {
                $totalHadir++;
            }
        }
        $percent = $meetingAktifCount > 0 ? round(($totalHadir / $meetingAktifCount) * 100, 1) : 0;
        ?>
        <tr>
            <td><?= htmlspecialchars((string) $member['nama']) ?></td>
            <td><?= htmlspecialchars((string) $member['kelas']) ?></td>
            <td><?= htmlspecialchars((string) $member['nis']) ?></td>
            <td><?= htmlspecialchars((string) $member['jenis_kelamin']) ?></td>
            <td><?= htmlspecialchars((string) $member['jurusan']) ?></td>
            <?php foreach ($meetings as $meeting): ?>
                <td>
                    <?php if ((int) ($meeting['is_libur'] ?? 0) === 1): ?>
                        <span class="libur">●</span>
                    <?php elseif (!empty($attMap[(int) $member['id']][(int) $meeting['id']])): ?>
                        <span class="check">✔</span>
                    <?php else: ?>
                        <span class="cross">−</span>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            <td><?= $totalHadir ?></td>
            <td><?= $percent ?>%</td>
            <td><?= htmlspecialchars((string) $member['jabatan']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</body>
</html>
