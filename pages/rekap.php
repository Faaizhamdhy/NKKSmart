<?php
declare(strict_types=1);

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
    SELECT id, nama, kelas, jurusan, nis, {$jkExpr} AS jenis_kelamin, jabatan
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
    $sql .= ' AND nama LIKE :search';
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

$jurusanList = db()->query("
    SELECT MIN(TRIM(jurusan)) AS jurusan
    FROM anggota
    WHERE is_deleted = 0
      AND jurusan IS NOT NULL
      AND jurusan != ''
    GROUP BY LOWER(TRIM(jurusan))
    ORDER BY jurusan
")->fetchAll(PDO::FETCH_COLUMN);
$meetingOptions = db()->query('SELECT id, nama_pertemuan, pertemuan_ke FROM pertemuan ORDER BY pertemuan_ke ASC')->fetchAll();
$meetingCount = count($meetings);
$meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0));
?>
<section class="panel rekap-panel">
    <p><strong>Keterangan:</strong> <span class="rekap-check">✔</span> = hadir, <span class="rekap-cross">−</span> = tidak hadir, <span class="rekap-libur">●</span> = libur.</p>
    <form method="get" class="toolbar">
        <input type="hidden" name="page" value="rekap">
        <input type="search" name="search" placeholder="Cari nama" value="<?= e($search) ?>">
        <select name="kelas_filter">
            <option value="">Semua Kelas</option>
            <?php foreach (['X', 'XI', 'XII'] as $k): ?>
                <option value="<?= $k ?>" <?= $kelasFilter === $k ? 'selected' : '' ?>><?= $k ?></option>
            <?php endforeach; ?>
        </select>
        <select name="jurusan_filter">
            <option value="">Semua Jurusan</option>
            <?php foreach ($jurusanList as $j): ?>
                <option value="<?= e((string) $j) ?>" <?= $jurusanFilter === (string) $j ? 'selected' : '' ?>><?= e((string) $j) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="jabatan_filter">
            <option value="">Semua Jabatan</option>
            <?php foreach (['Anggota', 'Pengurus'] as $j): ?>
                <option value="<?= $j ?>" <?= $jabatanFilter === $j ? 'selected' : '' ?>><?= $j ?></option>
            <?php endforeach; ?>
        </select>
        <select name="pertemuan_filter">
            <option value="0">Semua Pertemuan</option>
            <?php foreach ($meetingOptions as $opt): ?>
                <option value="<?= (int) $opt['id'] ?>" <?= $pertemuanFilter === (int) $opt['id'] ? 'selected' : '' ?>>
                    P<?= (int) $opt['pertemuan_ke'] ?> - <?= e($opt['nama_pertemuan']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn"><i class="fa-solid fa-filter"></i>&nbsp;Filter</button>
        <a class="btn" href="exports/rekap_csv.php?kelas_filter=<?= urlencode($kelasFilter) ?>&jurusan_filter=<?= urlencode($jurusanFilter) ?>&jabatan_filter=<?= urlencode($jabatanFilter) ?>&pertemuan_filter=<?= $pertemuanFilter ?>&search=<?= urlencode($search) ?>"><i class="fa-solid fa-file-csv"></i>&nbsp;Export CSV</a>
        <a class="btn" href="exports/rekap_doc.php?kelas_filter=<?= urlencode($kelasFilter) ?>&jurusan_filter=<?= urlencode($jurusanFilter) ?>&jabatan_filter=<?= urlencode($jabatanFilter) ?>&pertemuan_filter=<?= $pertemuanFilter ?>&search=<?= urlencode($search) ?>"><i class="fa-solid fa-file-word"></i>&nbsp;Export Word</a>
        <a class="btn" href="exports/rekap_print.php?kelas_filter=<?= urlencode($kelasFilter) ?>&jurusan_filter=<?= urlencode($jurusanFilter) ?>&jabatan_filter=<?= urlencode($jabatanFilter) ?>&pertemuan_filter=<?= $pertemuanFilter ?>&search=<?= urlencode($search) ?>" target="_blank"><i class="fa-solid fa-print"></i>&nbsp;Print</a>
    </form>

    <div class="table-wrap rekap-table-wrap">
        <table class="rekap-matrix">
            <thead>
            <tr>
                <th>No</th>
                <th class="sticky-col">Nama</th>
                <th>Kelas</th>
                <th>NIS</th>
                <th>Jenis Kelamin</th>
                <th>Jurusan</th>
                <th>Total Hadir</th>
                <th>Persentase Hadir</th>
                <?php foreach ($meetings as $m): ?>
                    <?php
                    $tanggal = strtotime((string) $m['tanggal']);
                    $bulan = $tanggal ? date('M', $tanggal) : '-';
                    $tgl = $tanggal ? date('d', $tanggal) : '-';
                    ?>
                    <th>
                        <?= e($bulan) ?><br>
                        <small><?= e($tgl) ?></small>
                    </th>
                <?php endforeach; ?>
                <th>Jabatan</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$anggota): ?>
                <tr>
                    <td colspan="<?= 9 + $meetingCount ?>" style="text-align:center;">Data tidak ditemukan.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($anggota as $idx => $a): ?>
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
                $persen = $meetingAktifCount > 0 ? round(($totalHadir / $meetingAktifCount) * 100, 1) : 0;
                ?>
                <tr>
                    <td style="text-align:center;"><?= $idx + 1 ?></td>
                    <td class="sticky-col"><?= e($a['nama']) ?></td>
                    <td><?= e($a['kelas']) ?></td>
                    <td><?= e((string) $a['nis']) ?></td>
                    <td><?= e((string) $a['jenis_kelamin']) ?></td>
                    <td><?= e($a['jurusan']) ?></td>
                    <td style="text-align:center;"><?= $totalHadir ?></td>
                    <td style="text-align:center;"><?= $persen ?>%</td>
                    <?php foreach ($meetings as $m): ?>
                        <td class="rekap-cell-check">
                            <?php if ((int) ($m['is_libur'] ?? 0) === 1): ?>
                                <span class="rekap-libur">●</span>
                            <?php elseif (!empty($attMap[(int) $a['id']][(int) $m['id']])): ?>
                                <span class="rekap-check">✔</span>
                            <?php else: ?>
                                <span class="rekap-cross">−</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td><?= e($a['jabatan']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
