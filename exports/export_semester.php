<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

ensure_db_column('anggota', 'jenis_kelamin', "ENUM('L','P') NULL");
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');

$tahun = (int) ($_GET['tahun'] ?? date('Y'));
$semester = (int) ($_GET['semester'] ?? 1);
if (!in_array($semester, [1, 2], true)) {
    $semester = 1;
}

$range = $semester === 1 ? [7, 12] : [1, 6];
[$monthStart, $monthEnd] = $range;
$semesterLabel = $semester === 1 ? 'Semester 1 (Juli-Desember)' : 'Semester 2 (Januari-Juni)';

$monthNames = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];

$monthColors = [
    1 => '#e3f2fd',
    2 => '#e8f5e9',
    3 => '#fff8e1',
    4 => '#f3e5f5',
    5 => '#fce4ec',
    6 => '#ede7f6',
    7 => '#e1f5fe',
    8 => '#e8f5e9',
    9 => '#fff9c4',
    10 => '#ffecb3',
    11 => '#f3e5f5',
    12 => '#e8eaf6',
];

$meetingStmt = db()->prepare("
    SELECT
        id,
        nama_pertemuan,
        pertemuan_ke,
        tanggal,
        is_libur,
        MONTH(tanggal) AS bulan
    FROM pertemuan
    WHERE YEAR(tanggal) = :tahun
      AND MONTH(tanggal) BETWEEN :month_start AND :month_end
    ORDER BY tanggal ASC, pertemuan_ke ASC, id ASC
");
$meetingStmt->execute([
    'tahun' => $tahun,
    'month_start' => $monthStart,
    'month_end' => $monthEnd,
]);
$meetings = $meetingStmt->fetchAll();

$jkExpr = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(jenis_kelamin, ''), NULLIF(lp, ''), '-')"
    : "COALESCE(NULLIF(jenis_kelamin, ''), '-')";
$memberStmt = db()->query("
    SELECT
        id,
        nama,
        kelas,
        nis,
        {$jkExpr} AS jenis_kelamin,
        jurusan,
        jabatan
    FROM anggota
    WHERE is_deleted = 0
    ORDER BY CASE WHEN jabatan = 'Pengurus' THEN 0 ELSE 1 END, nama ASC
");
$members = $memberStmt->fetchAll();

$attMap = [];
if ($members && $meetings) {
    $memberIds = array_map(static fn($m) => (int) $m['id'], $members);
    $meetingIds = array_map(static fn($m) => (int) $m['id'], $meetings);
    $memberIn = implode(',', array_fill(0, count($memberIds), '?'));
    $meetingIn = implode(',', array_fill(0, count($meetingIds), '?'));
    $attStmt = db()->prepare("
        SELECT anggota_id, pertemuan_id
        FROM absensi
        WHERE anggota_id IS NOT NULL
          AND anggota_id IN ($memberIn)
          AND pertemuan_id IN ($meetingIn)
    ");
    $attStmt->execute(array_merge($memberIds, $meetingIds));
    foreach ($attStmt->fetchAll() as $att) {
        $attMap[(int) $att['anggota_id']][(int) $att['pertemuan_id']] = true;
    }
}

$meetingIndexById = [];
$monthGroups = [];
foreach ($meetings as $idx => $meeting) {
    $meetingId = (int) $meeting['id'];
    $meetingIndexById[$meetingId] = $idx + 1;
    $month = (int) $meeting['bulan'];
    if (!isset($monthGroups[$month])) {
        $monthGroups[$month] = [];
    }
    $monthGroups[$month][] = $meeting;
}

$activeMeetingCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0));

$filename = sprintf(
    'rekap-semester-%d-%d-%s.xls',
    $semester,
    $tahun,
    date('Ymd-His')
);
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
?>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Semester</title>
    <style>
        table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; }
        th, td { border: 1px solid #333; padding: 6px; font-size: 12px; text-align: center; }
        th { font-weight: 700; }
        .left { text-align: left; }
        .title { font-size: 15px; font-weight: 700; border: 0; text-align: left; padding: 8px 0; }
        .meta { border: 0; text-align: left; padding: 2px 0 8px; }
        .month-header { font-weight: 700; }
        .fixed-header { background: #f3f4f6; }
        .hadir { color: #17844c; font-weight: 700; }
        .tidak { color: #c13232; font-weight: 700; }
        .libur { color: #2563eb; font-weight: 700; }
        .bold { font-weight: 700; }
    </style>
</head>
<body>
<table>
    <tr>
        <td class="title" colspan="<?= 7 + count($meetings) ?>">Laporan Kehadiran Semester NKKSmart</td>
    </tr>
    <tr>
        <td class="meta" colspan="<?= 7 + count($meetings) ?>">
            Tahun: <?= htmlspecialchars((string) $tahun) ?> |
            <?= htmlspecialchars($semesterLabel) ?>
        </td>
    </tr>
    <tr>
        <th class="fixed-header left" rowspan="2">Nama</th>
        <th class="fixed-header" rowspan="2">Kelas</th>
        <th class="fixed-header" rowspan="2">NIS</th>
        <th class="fixed-header" rowspan="2">Jenis Kelamin</th>
        <th class="fixed-header left" rowspan="2">Jurusan</th>
        <?php foreach ($monthGroups as $month => $items): ?>
            <?php $bg = $monthColors[(int) $month] ?? '#eef2ff'; ?>
            <th class="month-header" colspan="<?= count($items) ?>" style="background: <?= htmlspecialchars($bg) ?>;">
                <?= htmlspecialchars($monthNames[(int) $month] ?? ('Bulan ' . $month)) ?>
            </th>
        <?php endforeach; ?>
        <th class="fixed-header" rowspan="2">Total Hadir</th>
        <th class="fixed-header" rowspan="2">Persentase (%)</th>
    </tr>
    <tr>
        <?php foreach ($monthGroups as $month => $items): ?>
            <?php $bg = $monthColors[(int) $month] ?? '#eef2ff'; ?>
            <?php foreach ($items as $meeting): ?>
                <?php $idx = $meetingIndexById[(int) $meeting['id']] ?? 0; ?>
                <th style="background: <?= htmlspecialchars($bg) ?>;">P<?= $idx ?></th>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </tr>

    <?php if (!$members): ?>
        <tr>
            <td colspan="<?= 7 + count($meetings) ?>">Belum ada data anggota.</td>
        </tr>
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
        $persen = $activeMeetingCount > 0 ? round(($totalHadir / $activeMeetingCount) * 100, 1) : 0;
        ?>
        <tr>
            <td class="left"><?= htmlspecialchars((string) $member['nama']) ?></td>
            <td><?= htmlspecialchars((string) $member['kelas']) ?></td>
            <td><?= htmlspecialchars((string) $member['nis']) ?></td>
            <td><?= htmlspecialchars((string) $member['jenis_kelamin']) ?></td>
            <td class="left"><?= htmlspecialchars((string) $member['jurusan']) ?></td>
            <?php foreach ($meetings as $meeting): ?>
                <td>
                    <?php if ((int) ($meeting['is_libur'] ?? 0) === 1): ?>
                        <span class="libur">●</span>
                    <?php elseif (!empty($attMap[(int) $member['id']][(int) $meeting['id']])): ?>
                        <span class="hadir">✔</span>
                    <?php else: ?>
                        <span class="tidak"></span>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            <td class="bold"><?= $totalHadir ?></td>
            <td class="bold"><?= $persen ?>%</td>
        </tr>
    <?php endforeach; ?>
</table>
</body>
</html>
