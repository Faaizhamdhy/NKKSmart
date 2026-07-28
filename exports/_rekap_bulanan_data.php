<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

ensure_db_column('anggota', 'jenis_kelamin', "ENUM('L','P') NULL");
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');
$jkExpr = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(a.jenis_kelamin, ''), NULLIF(a.lp, ''), '-')"
    : "COALESCE(NULLIF(a.jenis_kelamin, ''), '-')";
$jkExprMember = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(jenis_kelamin, ''), NULLIF(lp, ''), '-')"
    : "COALESCE(NULLIF(jenis_kelamin, ''), '-')";

$selectedYear = (int) ($_GET['tahun'] ?? 0);
$selectedMonth = (int) ($_GET['bulan'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));
$kelasFilter = trim((string) ($_GET['kelas_filter'] ?? ''));
$jabatanFilter = trim((string) ($_GET['jabatan_filter'] ?? ''));

if ($selectedYear < 1 || $selectedMonth < 1 || $selectedMonth > 12) {
    exit('Parameter tahun/bulan tidak valid.');
}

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

$sql = "
    SELECT
        a.nama,
        a.kelas,
        a.jabatan,
        a.nis,
        {$jkExpr} AS jenis_kelamin,
        p.tanggal,
        p.nama_pertemuan,
        p.pertemuan_ke,
        COALESCE(ab.waktu_scan, ab.scan_time) AS waktu_scan,
        ab.status
    FROM absensi ab
    INNER JOIN anggota a ON a.id = ab.anggota_id
    INNER JOIN pertemuan p ON p.id = ab.pertemuan_id
    WHERE ab.anggota_id IS NOT NULL
      AND a.is_deleted = 0
      AND YEAR(p.tanggal) = :tahun
      AND MONTH(p.tanggal) = :bulan
";
$params = [
    'tahun' => $selectedYear,
    'bulan' => $selectedMonth,
];

if ($search !== '') {
    $sql .= " AND a.nama LIKE :search ";
    $params['search'] = '%' . $search . '%';
}
if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
    $sql .= " AND a.kelas = :kelas ";
    $params['kelas'] = $kelasFilter;
}
if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
    $sql .= " AND a.jabatan = :jabatan ";
    $params['jabatan'] = $jabatanFilter;
}

$sql .= " ORDER BY p.tanggal ASC, p.pertemuan_ke ASC, CASE WHEN a.jabatan = 'Pengurus' THEN 0 ELSE 1 END, a.nama ASC ";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$meetingStmt = db()->prepare("
    SELECT id, nama_pertemuan, pertemuan_ke, tanggal, is_libur
    FROM pertemuan
    WHERE YEAR(tanggal) = :tahun
      AND MONTH(tanggal) = :bulan
    ORDER BY tanggal ASC, pertemuan_ke ASC, id ASC
");
$meetingStmt->execute([
    'tahun' => $selectedYear,
    'bulan' => $selectedMonth,
]);
$meetings = $meetingStmt->fetchAll();
$meetingCount = count($meetings);

$memberSql = "
    SELECT id, nama, kelas, jurusan, nis, {$jkExprMember} AS jenis_kelamin, jabatan
    FROM anggota
    WHERE is_deleted = 0
";
$memberParams = [];
if ($search !== '') {
    $memberSql .= " AND nama LIKE :search ";
    $memberParams['search'] = '%' . $search . '%';
}
if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
    $memberSql .= " AND kelas = :kelas ";
    $memberParams['kelas'] = $kelasFilter;
}
if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
    $memberSql .= " AND jabatan = :jabatan ";
    $memberParams['jabatan'] = $jabatanFilter;
}
$memberSql .= " ORDER BY CASE WHEN jabatan = 'Pengurus' THEN 0 ELSE 1 END, nama ASC ";
$memberStmt = db()->prepare($memberSql);
$memberStmt->execute($memberParams);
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
