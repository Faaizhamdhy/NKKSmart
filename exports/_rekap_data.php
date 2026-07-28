<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

ensure_db_column('anggota', 'jenis_kelamin', "ENUM('L','P') NULL");
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');
$jkExpr = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(jenis_kelamin, ''), NULLIF(lp, ''), '-')"
    : "COALESCE(NULLIF(jenis_kelamin, ''), '-')";

$kelasFilter = trim((string) ($_GET['kelas_filter'] ?? ''));
$jurusanFilter = trim((string) ($_GET['jurusan_filter'] ?? ''));
$jabatanFilter = trim((string) ($_GET['jabatan_filter'] ?? ''));
$pertemuanFilter = (int) ($_GET['pertemuan_filter'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));

$meetingSql = 'SELECT id, nama_pertemuan, pertemuan_ke, tanggal, is_libur FROM pertemuan';
$meetingParams = [];
if ($pertemuanFilter > 0) {
    $meetingSql .= ' WHERE id = :id';
    $meetingParams['id'] = $pertemuanFilter;
}
$meetingSql .= ' ORDER BY pertemuan_ke ASC';
$meetingStmt = db()->prepare($meetingSql);
$meetingStmt->execute($meetingParams);
$meetings = $meetingStmt->fetchAll();

$sql = "
    SELECT id, nama, kelas, jurusan, nis, {$jkExpr} AS jenis_kelamin, jabatan, status
    FROM anggota
    WHERE is_deleted = 0
";
$params = [];
if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
    $sql .= ' AND kelas = :kelas';
    $params['kelas'] = $kelasFilter;
}
if ($jurusanFilter !== '') {
    $sql .= " AND TRIM(jurusan) = :jurusan";
    $params['jurusan'] = $jurusanFilter;
}
if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
    $sql .= ' AND jabatan = :jabatan';
    $params['jabatan'] = $jabatanFilter;
}
if ($search !== '') {
    $sql .= ' AND (nama LIKE :search OR nis LIKE :search)';
    $params['search'] = '%' . $search . '%';
}
$sql .= " ORDER BY CASE WHEN jabatan = 'Pengurus' THEN 0 ELSE 1 END, nama";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$anggota = $stmt->fetchAll();

$attMap = [];
if ($meetings && $anggota) {
    $memberIds = array_map(static fn($a) => (int) $a['id'], $anggota);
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
    foreach ($attStmt->fetchAll() as $row) {
        $attMap[(int) $row['anggota_id']][(int) $row['pertemuan_id']] = true;
    }
}
