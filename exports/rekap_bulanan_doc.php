<?php
declare(strict_types=1);
require __DIR__ . '/_rekap_bulanan_data.php';

header('Content-Type: application/msword');
header('Content-Disposition: attachment; filename="rekap-bulanan-' . $selectedYear . '-' . str_pad((string) $selectedMonth, 2, '0', STR_PAD_LEFT) . '.doc"');
?>
<html lang="id">
<head><meta charset="UTF-8"><title>Rekap Bulanan</title></head>
<body>
<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
    <img src="../assets/img/nkk.png" alt="logo" style="width:46px;height:46px;object-fit:cover;border-radius:8px;">
    <h2 style="margin:0;">Rekap Bulanan NKKSmart</h2>
</div>
<p><strong>Bulan:</strong> <?= htmlspecialchars($monthNames[$selectedMonth] . ' ' . $selectedYear) ?></p>
<table border="1" cellpadding="5" cellspacing="0" style="border-collapse:collapse;width:100%;">
    <tr>
        <th>Nama</th>
        <th>Kelas</th>
        <th>NIS</th>
        <th>Jenis Kelamin</th>
        <th>Jurusan</th>
        <?php foreach ($meetings as $idx => $meeting): ?>
            <th><?= htmlspecialchars(date('d M', strtotime((string) $meeting['tanggal']))) ?></th>
        <?php endforeach; ?>
        <th>Total</th>
        <th>%</th>
        <th>Jabatan</th>
    </tr>
    <?php $meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0)); ?>
    <?php if (!$members): ?>
        <tr><td colspan="<?= 8 + $meetingCount ?>" style="text-align:center;">Belum ada data absensi di bulan ini.</td></tr>
    <?php elseif (!$meetings): ?>
        <tr><td colspan="<?= 8 + $meetingCount ?>" style="text-align:center;">Belum ada pertemuan di bulan ini.</td></tr>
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
                        <span style="color:#2563eb;font-weight:bold;">●</span>
                    <?php elseif (!empty($attMap[(int) $member['id']][(int) $meeting['id']])): ?>
                        <span style="color:#17844c;font-weight:bold;">✔</span>
                    <?php else: ?>
                        <span style="color:#c13232;font-weight:bold;">−</span>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            <td><?= $totalHadir ?></td>
            <td><?= $percent ?>%</td>
            <td><?= htmlspecialchars((string) $member['jabatan']) ?></td>
        </tr>
    <?php endforeach; ?>
</table>
</body>
</html>
