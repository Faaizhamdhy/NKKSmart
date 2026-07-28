<?php
declare(strict_types=1);

ensure_db_column('anggota', 'jenis_kelamin', "ENUM('L','P') NULL");
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');
$jkExpr = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(jenis_kelamin, ''), NULLIF(lp, ''), '-')"
    : "COALESCE(NULLIF(jenis_kelamin, ''), '-')";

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

$selectedYear = (int) ($_GET['tahun'] ?? 0);
$selectedMonth = (int) ($_GET['bulan'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));
$kelasFilter = trim((string) ($_GET['kelas_filter'] ?? ''));
$jabatanFilter = trim((string) ($_GET['jabatan_filter'] ?? ''));

if (is_post() && (string) ($_POST['action'] ?? '') === 'set_status_bulanan') {
    verify_csrf();
    $pertemuanId = (int) ($_POST['pertemuan_id'] ?? 0);
    $anggotaId = (int) ($_POST['anggota_id'] ?? 0);
    $status = (string) ($_POST['status_absen'] ?? '');
    $redirectUrl = 'index.php?page=rekap_bulanan&tahun=' . rawurlencode((string) $selectedYear) . '&bulan=' . rawurlencode((string) $selectedMonth);
    if ($search !== '') {
        $redirectUrl .= '&search=' . rawurlencode($search);
    }
    if ($kelasFilter !== '') {
        $redirectUrl .= '&kelas_filter=' . rawurlencode($kelasFilter);
    }
    if ($jabatanFilter !== '') {
        $redirectUrl .= '&jabatan_filter=' . rawurlencode($jabatanFilter);
    }

    if ($pertemuanId > 0 && $anggotaId > 0 && in_array($status, ['hadir', 'tidak_hadir'], true)) {
        $pdo = db();
        if ($status === 'hadir') {
            $meetingCheck = $pdo->prepare('SELECT id, is_libur FROM pertemuan WHERE id = :id LIMIT 1');
            $meetingCheck->execute(['id' => $pertemuanId]);
            $meeting = $meetingCheck->fetch();
            if ($meeting && (int) ($meeting['is_libur'] ?? 0) === 0) {
                $bcStmt = $pdo->prepare('SELECT id FROM barcode WHERE anggota_id = :anggota_id LIMIT 1');
                $bcStmt->execute(['anggota_id' => $anggotaId]);
                $barcodeId = (int) ($bcStmt->fetchColumn() ?: 0);
                if ($barcodeId > 0) {
                    $dup = $pdo->prepare('SELECT COUNT(*) FROM absensi WHERE pertemuan_id = :pertemuan_id AND anggota_id = :anggota_id');
                    $dup->execute(['pertemuan_id' => $pertemuanId, 'anggota_id' => $anggotaId]);
                    if ((int) $dup->fetchColumn() === 0) {
                        $time = now();
                        $ins = $pdo->prepare('
                            INSERT INTO absensi (pertemuan_id, anggota_id, pengurus_id, barcode_id, status, scan_time, waktu_scan)
                            VALUES (:pertemuan_id, :anggota_id, NULL, :barcode_id, :status, :scan_time, :waktu_scan)
                        ');
                        $ins->execute([
                            'pertemuan_id' => $pertemuanId,
                            'anggota_id' => $anggotaId,
                            'barcode_id' => $barcodeId,
                            'status' => 'hadir',
                            'scan_time' => $time,
                            'waktu_scan' => $time,
                        ]);
                    }
                    set_flash('success', 'Status berhasil diubah ke Hadir.');
                } else {
                    set_flash('danger', 'Barcode anggota tidak ditemukan.');
                }
            } else {
                set_flash('danger', 'Pertemuan libur tidak bisa diubah menjadi hadir.');
            }
        } else {
            $del = $pdo->prepare('DELETE FROM absensi WHERE pertemuan_id = :pertemuan_id AND anggota_id = :anggota_id');
            $del->execute(['pertemuan_id' => $pertemuanId, 'anggota_id' => $anggotaId]);
            set_flash('success', 'Status berhasil diubah ke Tidak Hadir.');
        }
    }

    redirect($redirectUrl);
}

$years = db()->query("
    SELECT DISTINCT YEAR(tanggal) AS tahun
    FROM pertemuan
    ORDER BY tahun DESC
")->fetchAll(PDO::FETCH_COLUMN);

$rawStats = db()->query("
    SELECT
        YEAR(p.tanggal) AS tahun,
        MONTH(p.tanggal) AS bulan,
        COUNT(DISTINCT p.id) AS pertemuan_count,
        COUNT(ab.id) AS absensi_count
    FROM pertemuan p
    LEFT JOIN absensi ab
        ON ab.pertemuan_id = p.id
        AND ab.anggota_id IS NOT NULL
    GROUP BY YEAR(p.tanggal), MONTH(p.tanggal)
")->fetchAll();

$monthStats = [];
foreach ($rawStats as $stat) {
    $year = (int) $stat['tahun'];
    $month = (int) $stat['bulan'];
    $monthStats[$year][$month] = [
        'pertemuan_count' => (int) $stat['pertemuan_count'],
        'absensi_count' => (int) $stat['absensi_count'],
    ];
}

$isDetailMode = $selectedYear > 0 && $selectedMonth >= 1 && $selectedMonth <= 12;
$rows = [];
$meetings = [];
$attMap = [];
$meetingCount = 0;

if ($isDetailMode) {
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

    $sql = "
        SELECT id, nama, kelas, jurusan, nis, {$jkExpr} AS jenis_kelamin, jabatan
        FROM anggota
        WHERE is_deleted = 0
    ";
    $params = [];
    if ($search !== '') {
        $sql .= " AND nama LIKE :search ";
        $params['search'] = '%' . $search . '%';
    }
    if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
        $sql .= " AND kelas = :kelas ";
        $params['kelas'] = $kelasFilter;
    }
    if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
        $sql .= " AND jabatan = :jabatan ";
        $params['jabatan'] = $jabatanFilter;
    }

    $sql .= " ORDER BY CASE WHEN jabatan = 'Pengurus' THEN 0 ELSE 1 END, nama ASC ";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if ($meetings && $rows) {
        $memberIds = array_map(static fn($a) => (int) $a['id'], $rows);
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
}
$meetingAktifCount = count(array_filter($meetings, static fn($m): bool => (int) ($m['is_libur'] ?? 0) === 0));
?>

<?php if (!$isDetailMode): ?>
    <section class="panel monthly-panel">
        <?php if (!$years): ?>
            <p>Belum ada data pertemuan. Tambahkan pertemuan terlebih dahulu.</p>
        <?php endif; ?>

        <?php foreach ($years as $yearValue): ?>
            <?php $year = (int) $yearValue; ?>
            <div class="monthly-year-block">
                <div class="monthly-year-header">
                    <h3>Tahun <?= $year ?></h3>
                    <div class="toolbar">
                        <a class="btn" href="exports/export_semester.php?tahun=<?= $year ?>&semester=1">
                            <i class="fa-solid fa-file-excel"></i>&nbsp;Export Excel Semester 1 (Juli-Desember)
                        </a>
                        <a class="btn" href="exports/export_semester.php?tahun=<?= $year ?>&semester=2">
                            <i class="fa-solid fa-file-excel"></i>&nbsp;Export Excel Semester 2 (Januari-Juni)
                        </a>
                    </div>
                </div>
                <div class="monthly-grid">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <?php
                        $stats = $monthStats[$year][$m] ?? ['pertemuan_count' => 0, 'absensi_count' => 0];
                        $hasData = $stats['pertemuan_count'] > 0;
                        $monthUrl = "index.php?page=rekap_bulanan&tahun={$year}&bulan={$m}";
                        ?>
                        <a class="monthly-card <?= $hasData ? '' : 'empty' ?>" href="<?= $hasData ? e($monthUrl) : '#' ?>" <?= $hasData ? '' : 'aria-disabled="true"' ?>>
                            <h4><?= e($monthNames[$m]) ?></h4>
                            <p><?= $stats['pertemuan_count'] ?> pertemuan</p>
                            <small><?= $stats['absensi_count'] ?> data absensi</small>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
<?php else: ?>
    <?php
    $queryBase = [
        'page' => 'rekap_bulanan',
        'tahun' => $selectedYear,
        'bulan' => $selectedMonth,
        'search' => $search,
        'kelas_filter' => $kelasFilter,
        'jabatan_filter' => $jabatanFilter,
    ];
    $queryString = http_build_query($queryBase);
    ?>
    <section class="panel monthly-panel">
        <div class="monthly-detail-head">
            <div>
                <h3>Detail Rekap <?= e($monthNames[$selectedMonth]) ?> <?= $selectedYear ?></h3>
                <p class="scan-subtitle">Data absensi berdasarkan pertemuan pada bulan ini.</p>
            </div>
            <div class="toolbar">
                <a class="btn" href="index.php?page=rekap_bulanan">Kembali</a>
                <a class="btn" target="_blank" href="exports/rekap_bulanan_print.php?<?= e($queryString) ?>">
                    <i class="fa-solid fa-print"></i>&nbsp;Print
                </a>
                <a class="btn" href="exports/rekap_bulanan_doc.php?<?= e($queryString) ?>">
                    <i class="fa-solid fa-file-word"></i>&nbsp;Export Word
                </a>
                <a class="btn" href="exports/export_semester.php?tahun=<?= $selectedYear ?>&semester=1">
                    <i class="fa-solid fa-file-excel"></i>&nbsp;Export Excel Semester 1
                </a>
                <a class="btn" href="exports/export_semester.php?tahun=<?= $selectedYear ?>&semester=2">
                    <i class="fa-solid fa-file-excel"></i>&nbsp;Export Excel Semester 2
                </a>
            </div>
        </div>

        <form method="get" class="toolbar">
            <input type="hidden" name="page" value="rekap_bulanan">
            <input type="hidden" name="tahun" value="<?= $selectedYear ?>">
            <input type="hidden" name="bulan" value="<?= $selectedMonth ?>">
            <input type="search" name="search" placeholder="Cari nama" value="<?= e($search) ?>">
            <select name="kelas_filter">
                <option value="">Semua Kelas</option>
                <?php foreach (['X', 'XI', 'XII'] as $k): ?>
                    <option value="<?= $k ?>" <?= $kelasFilter === $k ? 'selected' : '' ?>><?= $k ?></option>
                <?php endforeach; ?>
            </select>
            <select name="jabatan_filter">
                <option value="">Semua Jabatan</option>
                <?php foreach (['Anggota', 'Pengurus'] as $j): ?>
                    <option value="<?= $j ?>" <?= $jabatanFilter === $j ? 'selected' : '' ?>><?= $j ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn"><i class="fa-solid fa-filter"></i>&nbsp;Filter</button>
        </form>

        <div class="table-wrap">
            <table class="rekap-matrix">
                <thead>
                <tr>
                    <th>No</th>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>NIS</th>
                    <th>Jenis Kelamin</th>
                    <th>Jurusan</th>
                    <?php foreach ($meetings as $idx => $m): ?>
                        <th title="<?= e(date('d M Y', strtotime((string) $m['tanggal'])) . ' | P' . (int) $m['pertemuan_ke']) ?>">P<?= $idx + 1 ?></th>
                    <?php endforeach; ?>
                    <th>Total Hadir</th>
                    <th>Persentase Hadir</th>
                    <th>Jabatan</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= 9 + $meetingCount ?>" style="text-align:center;">Belum ada data anggota untuk filter ini.</td>
                    </tr>
                <?php elseif (!$meetings): ?>
                    <tr>
                        <td colspan="<?= 9 + $meetingCount ?>" style="text-align:center;">Belum ada pertemuan di bulan ini.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $idx => $r): ?>
                    <?php
                    $totalHadir = 0;
                    foreach ($meetings as $m) {
                        if ((int) ($m['is_libur'] ?? 0) === 1) {
                            continue;
                        }
                        if (!empty($attMap[(int) $r['id']][(int) $m['id']])) {
                            $totalHadir++;
                        }
                    }
                    $persen = $meetingAktifCount > 0 ? round(($totalHadir / $meetingAktifCount) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td style="text-align:center;"><?= $idx + 1 ?></td>
                        <td>
                            <button
                                type="button"
                                class="btn-link-member"
                                data-member-id="<?= (int) $r['id'] ?>"
                                data-member-name="<?= e((string) $r['nama']) ?>">
                                <?= e((string) $r['nama']) ?>
                            </button>
                        </td>
                        <td><?= e((string) $r['kelas']) ?></td>
                        <td><?= e((string) $r['nis']) ?></td>
                        <td><?= e((string) $r['jenis_kelamin']) ?></td>
                        <td><?= e((string) $r['jurusan']) ?></td>
                        <?php foreach ($meetings as $m): ?>
                            <td class="rekap-cell-check">
                                <?php if ((int) ($m['is_libur'] ?? 0) === 1): ?>
                                    <span class="rekap-libur">●</span>
                                <?php elseif (!empty($attMap[(int) $r['id']][(int) $m['id']])): ?>
                                    <span class="rekap-check">✔</span>
                                <?php else: ?>
                                    <span class="rekap-cross">−</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td style="text-align:center;"><?= $totalHadir ?></td>
                        <td style="text-align:center;"><?= $persen ?>%</td>
                        <td><?= e((string) $r['jabatan']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div id="statusModalBulanan" class="status-modal" hidden>
        <div class="status-modal-backdrop" data-close-modal="1"></div>
        <div class="status-modal-content">
            <h3>Ubah Status Absen</h3>
            <p id="statusModalBulananName" style="margin-top:6px;"></p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="set_status_bulanan">
                <input type="hidden" name="anggota_id" id="statusModalBulananMemberId" value="0">
                <label>Pertemuan
                    <select name="pertemuan_id" id="statusModalBulananMeeting" required>
                        <?php foreach ($meetings as $idx => $meeting): ?>
                            <option value="<?= (int) $meeting['id'] ?>" <?= (int) ($meeting['is_libur'] ?? 0) === 1 ? 'disabled' : '' ?>>
                                P<?= $idx + 1 ?> - <?= e((string) $meeting['nama_pertemuan']) ?> (<?= e(date('d-m-Y', strtotime((string) $meeting['tanggal']))) ?>)<?= (int) ($meeting['is_libur'] ?? 0) === 1 ? ' [Libur]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Status
                    <select name="status_absen" id="statusModalBulananStatus" required>
                        <option value="hadir">Hadir</option>
                        <option value="tidak_hadir">Tidak Hadir</option>
                    </select>
                </label>
                <div class="toolbar" style="margin-top:10px;">
                    <button class="btn btn-primary" type="submit">Simpan</button>
                    <button class="btn" type="button" data-close-modal="1">Batal</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    (() => {
        const modal = document.getElementById('statusModalBulanan');
        if (!modal) return;
        const nameEl = document.getElementById('statusModalBulananName');
        const memberIdEl = document.getElementById('statusModalBulananMemberId');

        document.querySelectorAll('.btn-link-member').forEach((btn) => {
            btn.addEventListener('click', () => {
                nameEl.textContent = `Nama: ${btn.dataset.memberName || '-'}`;
                memberIdEl.value = btn.dataset.memberId || '0';
                modal.hidden = false;
            });
        });

        modal.querySelectorAll('[data-close-modal="1"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                modal.hidden = true;
            });
        });
    })();
    </script>
<?php endif; ?>
