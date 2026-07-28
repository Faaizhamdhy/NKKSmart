<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';

ensure_nkk_schema();
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['status'])) {
    // Prioritas 1: ambil pertemuan yang benar-benar bisa dipakai scan (bukan libur).
    $activeStmt = db()->query("
        SELECT id, nama_pertemuan, pertemuan_ke, tanggal, jam_mulai_scan, jam_akhir_scan, manual_active, 'active' AS status
        FROM pertemuan
        WHERE is_libur = 0
          AND (
                manual_active = 1
                OR (tanggal = CURDATE() AND CURTIME() BETWEEN jam_mulai_scan AND jam_akhir_scan)
              )
        ORDER BY manual_active DESC, tanggal DESC, jam_mulai_scan DESC
        LIMIT 1
    ");
    $meeting = $activeStmt->fetch();

    // Prioritas 2: jika tidak ada yang aktif, tampilkan status informasi terdekat.
    if (!$meeting) {
        $fallbackStmt = db()->query("
            SELECT id, nama_pertemuan, pertemuan_ke, tanggal, jam_mulai_scan, jam_akhir_scan, manual_active,
                   CASE
                       WHEN is_libur = 1 THEN 'libur'
                       WHEN manual_active = 1 THEN 'manual'
                       WHEN tanggal = CURDATE() AND CURTIME() BETWEEN jam_mulai_scan AND jam_akhir_scan THEN 'active'
                       ELSE 'inactive'
                   END AS status
            FROM pertemuan
            ORDER BY
                CASE
                    WHEN is_libur = 1 THEN 0
                    WHEN manual_active = 1 THEN 1
                    WHEN tanggal = CURDATE() AND CURTIME() BETWEEN jam_mulai_scan AND jam_akhir_scan THEN 2
                    ELSE 3
                END,
                tanggal DESC,
                jam_mulai_scan DESC
            LIMIT 1
        ");
        $meeting = $fallbackStmt->fetch();
    }

    $isActiveMeeting = $meeting && ((string) ($meeting['status'] ?? '') === 'active');
    echo json_encode([
        'active' => $isActiveMeeting,
        'status' => $meeting['status'] ?? 'no_meeting',
        'meeting' => $meeting ?: null,
        'message' => $isActiveMeeting
            ? ((int) ($meeting['manual_active'] ?? 0) === 1 ? 'Aktif manual' : 'Scan aktif')
            : (($meeting['status'] ?? '') === 'libur' ? 'Pertemuan ini status libur.' : 'Diluar jadwal scan')
    ]);
    exit;
}

if (!is_post()) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method tidak diizinkan']);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$kode = trim((string) ($body['kode'] ?? ''));
$scanType = trim((string) ($body['scan_type'] ?? 'auto'));
$mode = trim((string) ($body['mode'] ?? 'camera'));
if (!in_array($scanType, ['auto', 'anggota', 'pengurus'], true)) {
    $scanType = 'auto';
}
if (!in_array($mode, ['camera', 'manual'], true)) {
    $mode = 'camera';
}
if ($kode === '') {
    echo json_encode(['ok' => false, 'message' => 'Kode kosong.']);
    exit;
}
if ($mode === 'manual' && current_admin() === null) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Input manual hanya untuk admin login.']);
    exit;
}

$normalizedKode = $kode;
if (str_contains($kode, '|')) {
    $parts = array_values(array_filter(array_map('trim', explode('|', $kode))));
    if (!empty($parts)) {
        $normalizedKode = (string) end($parts);
    }
}

$meetingStmt = db()->query("
    SELECT *
    FROM pertemuan
    WHERE is_libur = 0
      AND (
        manual_active = 1
        OR (tanggal = CURDATE() AND CURTIME() BETWEEN jam_mulai_scan AND jam_akhir_scan)
      )
    ORDER BY manual_active DESC, tanggal DESC, jam_mulai_scan DESC
    LIMIT 1
");
$meeting = $meetingStmt->fetch();
if (!$meeting) {
    echo json_encode(['ok' => false, 'message' => 'Tidak ada pertemuan aktif saat ini.']);
    exit;
}

$barcodeStmt = db()->prepare('
    SELECT b.id AS barcode_id, b.kode_unik, b.qr_value,
           a.id AS anggota_id, a.nama AS nama, a.kelas, a.jurusan, a.jabatan, a.status
    FROM barcode b
    INNER JOIN anggota a ON a.id = b.anggota_id
    WHERE a.is_deleted = 0
      AND (b.kode_unik IN (:k1, :k2) OR b.qr_value IN (:k3, :k4))
    LIMIT 1
');
$barcodeStmt->execute([
    'k1' => $kode,
    'k2' => $normalizedKode,
    'k3' => $kode,
    'k4' => $normalizedKode
]);
$person = $barcodeStmt->fetch();
if (!$person) {
    echo json_encode(['ok' => false, 'message' => 'Barcode tidak terdaftar.']);
    exit;
}
if ((string) $person['status'] !== 'Aktif') {
    echo json_encode(['ok' => false, 'message' => 'Akun nonaktif.']);
    exit;
}

$isPengurus = ((string) $person['jabatan']) === 'Pengurus';
if ($scanType === 'anggota' && $isPengurus) {
    echo json_encode(['ok' => false, 'message' => 'Kode ini adalah pengurus.']);
    exit;
}
if ($scanType === 'pengurus' && !$isPengurus) {
    echo json_encode(['ok' => false, 'message' => 'Kode ini adalah anggota.']);
    exit;
}

$pdo = db();
$dup = $pdo->prepare('SELECT COUNT(*) FROM absensi WHERE pertemuan_id = :pertemuan_id AND anggota_id = :anggota_id');
$dup->execute([
    'pertemuan_id' => (int) $meeting['id'],
    'anggota_id' => (int) $person['anggota_id']
]);
if ((int) $dup->fetchColumn() > 0) {
    echo json_encode(['ok' => false, 'message' => 'Sudah Absen', 'nama' => $person['nama']]);
    exit;
}

$ins = $pdo->prepare('
    INSERT INTO absensi (pertemuan_id, anggota_id, pengurus_id, barcode_id, status, scan_time, waktu_scan)
    VALUES (:pertemuan_id, :anggota_id, NULL, :barcode_id, :status, :scan_time, :waktu_scan)
');
$time = now();
$ins->execute([
    'pertemuan_id' => (int) $meeting['id'],
    'anggota_id' => (int) $person['anggota_id'],
    'barcode_id' => (int) $person['barcode_id'],
    'status' => 'hadir',
    'scan_time' => $time,
    'waktu_scan' => $time,
]);

echo json_encode([
    'ok' => true,
    'message' => 'Absensi berhasil',
    'nama' => $person['nama'],
    'kelas' => trim((string) $person['kelas'] . ' ' . $person['jurusan']),
    'jabatan' => (string) $person['jabatan'],
    'tipe' => strtolower((string) $person['jabatan']),
    'pertemuan' => $meeting['nama_pertemuan'],
    'waktu_scan' => $time
]);
