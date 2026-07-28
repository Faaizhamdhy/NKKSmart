<?php
declare(strict_types=1);
require __DIR__ . '/_rekap_data.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="rekap-kehadiran-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
$header = ['Nama', 'Kelas', 'NIS', 'Jenis Kelamin', 'Jurusan'];
foreach ($meetings as $m) {
    $tanggal = strtotime((string) ($m['tanggal'] ?? ''));
    $bulan = $tanggal ? date('M', $tanggal) : 'Bulan';
    $tgl = $tanggal ? date('d', $tanggal) : '-';
    $header[] = $bulan . ' ' . $tgl;
}
$header[] = 'Total Hadir';
$header[] = 'Persentase Hadir';
$header[] = 'Jabatan';
fputcsv($out, $header);

$meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0));

foreach ($anggota as $a) {
    $totalHadir = 0;
    foreach ($meetings as $m) {
        if ((int) ($m['is_libur'] ?? 0) === 1) {
            continue;
        }
        $hadir = !empty($attMap[(int) $a['id']][(int) $m['id']]);
        if ($hadir) {
            $totalHadir++;
        }
    }
    $persen = $meetingAktifCount > 0 ? round(($totalHadir / $meetingAktifCount) * 100, 1) : 0;
    $row = [$a['nama'], $a['kelas'], $a['nis'], $a['jenis_kelamin'], $a['jurusan']];
    foreach ($meetings as $m) {
        if ((int) ($m['is_libur'] ?? 0) === 1) {
            $row[] = '●';
        } else {
            $row[] = !empty($attMap[(int) $a['id']][(int) $m['id']]) ? '✔' : '−';
        }
    }
    $row[] = $totalHadir;
    $row[] = $persen . '%';
    $row[] = $a['jabatan'];
    fputcsv($out, $row);
}
fclose($out);
