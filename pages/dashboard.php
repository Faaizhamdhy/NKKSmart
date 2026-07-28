<?php
declare(strict_types=1);

if (is_post() && (string) ($_POST['action'] ?? '') === 'set_status_today') {
    verify_csrf();
    $pertemuanId = (int) ($_POST['pertemuan_id'] ?? 0);
    $anggotaId = (int) ($_POST['anggota_id'] ?? 0);
    $status = (string) ($_POST['status_absen'] ?? '');
    if ($pertemuanId > 0 && $anggotaId > 0 && in_array($status, ['hadir', 'tidak_hadir'], true)) {
        $pdo = db();
        if ($status === 'hadir') {
            $bcStmt = $pdo->prepare('SELECT id FROM barcode WHERE anggota_id = :anggota_id LIMIT 1');
            $bcStmt->execute(['anggota_id' => $anggotaId]);
            $barcodeId = (int) ($bcStmt->fetchColumn() ?: 0);
            if ($barcodeId > 0) {
                $dup = $pdo->prepare('SELECT COUNT(*) FROM absensi WHERE pertemuan_id = :pertemuan_id AND anggota_id = :anggota_id');
                $dup->execute(['pertemuan_id' => $pertemuanId, 'anggota_id' => $anggotaId]);
                if ((int) $dup->fetchColumn() === 0) {
                    $ins = $pdo->prepare('
                        INSERT INTO absensi (pertemuan_id, anggota_id, pengurus_id, barcode_id, status, scan_time, waktu_scan)
                        VALUES (:pertemuan_id, :anggota_id, NULL, :barcode_id, :status, :scan_time, :waktu_scan)
                    ');
                    $time = now();
                    $ins->execute([
                        'pertemuan_id' => $pertemuanId,
                        'anggota_id' => $anggotaId,
                        'barcode_id' => $barcodeId,
                        'status' => 'hadir',
                        'scan_time' => $time,
                        'waktu_scan' => $time,
                    ]);
                }
                set_flash('success', 'Status absen berhasil diubah ke Hadir.');
            } else {
                set_flash('danger', 'Barcode anggota tidak ditemukan.');
            }
        } else {
            $del = $pdo->prepare('DELETE FROM absensi WHERE pertemuan_id = :pertemuan_id AND anggota_id = :anggota_id');
            $del->execute(['pertemuan_id' => $pertemuanId, 'anggota_id' => $anggotaId]);
            set_flash('success', 'Status absen berhasil diubah ke Tidak Hadir.');
        }
    }
    redirect('index.php?page=dashboard');
}

$stats = [
    'anggota' => (int) db()->query("SELECT COUNT(*) FROM anggota WHERE is_deleted = 0 AND jabatan = 'Anggota'")->fetchColumn(),
    'pengurus' => (int) db()->query("SELECT COUNT(*) FROM anggota WHERE is_deleted = 0 AND jabatan = 'Pengurus'")->fetchColumn(),
    'pertemuan' => (int) db()->query('SELECT COUNT(*) FROM pertemuan')->fetchColumn(),
];
$stmtToday = db()->prepare('SELECT COUNT(*) FROM absensi WHERE DATE(scan_time) = CURDATE()');
$stmtToday->execute();
$stats['hadir_hari_ini'] = (int) $stmtToday->fetchColumn();

$todayMeetingStmt = db()->query("
    SELECT *
    FROM pertemuan
    WHERE tanggal = CURDATE()
      AND COALESCE(is_libur, 0) = 0
    ORDER BY manual_active DESC, pertemuan_ke DESC, id DESC
    LIMIT 1
");
$todayMeeting = $todayMeetingStmt->fetch() ?: null;

$hadirRows = [];
$tidakHadirRows = [];
if ($todayMeeting) {
    $hadirStmt = db()->prepare("
        SELECT a.id AS anggota_id, a.nama, a.kelas, a.jurusan, a.nis, a.jabatan, COALESCE(ab.waktu_scan, ab.scan_time) AS waktu_scan
        FROM absensi ab
        INNER JOIN anggota a ON a.id = ab.anggota_id
        WHERE ab.pertemuan_id = :pertemuan_id
          AND a.is_deleted = 0
        ORDER BY CASE WHEN a.jabatan = 'Pengurus' THEN 0 ELSE 1 END, a.nama ASC
    ");
    $hadirStmt->execute(['pertemuan_id' => (int) $todayMeeting['id']]);
    $hadirRows = $hadirStmt->fetchAll();

    $tidakHadirStmt = db()->prepare("
        SELECT a.id AS anggota_id, a.nama, a.kelas, a.jurusan, a.nis, a.jabatan
        FROM anggota a
        WHERE a.is_deleted = 0
          AND a.status = 'Aktif'
          AND NOT EXISTS (
              SELECT 1
              FROM absensi ab
              WHERE ab.pertemuan_id = :pertemuan_id
                AND ab.anggota_id = a.id
          )
        ORDER BY CASE WHEN a.jabatan = 'Pengurus' THEN 0 ELSE 1 END, a.nama ASC
    ");
    $tidakHadirStmt->execute(['pertemuan_id' => (int) $todayMeeting['id']]);
    $tidakHadirRows = $tidakHadirStmt->fetchAll();
}

$chartStmt = db()->query("
    SELECT DATE(scan_time) AS tanggal, COUNT(*) AS total
    FROM absensi
    WHERE scan_time >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(scan_time)
    ORDER BY tanggal
");
$chartRows = $chartStmt->fetchAll();
$chartData = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} day"));
    $chartData[$d] = 0;
}
foreach ($chartRows as $row) {
    $chartData[$row['tanggal']] = (int) $row['total'];
}
?>
<section class="cards">
    <article class="card"><h3>Total Anggota</h3><p><?= $stats['anggota'] ?></p></article>
    <article class="card"><h3>Total Pengurus</h3><p><?= $stats['pengurus'] ?></p></article>
    <article class="card"><h3>Total Pertemuan</h3><p><?= $stats['pertemuan'] ?></p></article>
    <article class="card"><h3>Kehadiran Hari Ini</h3><p><?= $stats['hadir_hari_ini'] ?></p></article>
</section>

<section class="panel" style="display:flex;align-items:center;gap:12px;">
    <img src="assets/img/nkk.png" alt="Logo NKK" style="width:56px;height:56px;object-fit:cover;border-radius:10px;">
    <div>
        <h3 style="margin:0;">NKK Bahasa Jepang</h3>
        <p style="margin:4px 0 0;">Dashboard absensi gabungan Anggota dan Pengurus.</p>
    </div>
</section>

<section class="panel">
    <h3>Pertemuan Hari Ini</h3>
    <?php if (!$todayMeeting): ?>
        <p style="margin:6px 0 0;">Belum ada pertemuan aktif hari ini.</p>
    <?php else: ?>
        <p style="margin:6px 0;">
            <strong><?= e((string) $todayMeeting['nama_pertemuan']) ?></strong>
            (P<?= (int) $todayMeeting['pertemuan_ke'] ?>) -
            <?= e(date('d-m-Y', strtotime((string) $todayMeeting['tanggal']))) ?>,
            <?= e(substr((string) $todayMeeting['jam_mulai_scan'], 0, 5)) ?> - <?= e(substr((string) $todayMeeting['jam_akhir_scan'], 0, 5)) ?>
        </p>
        <p style="margin:0 0 10px;">
            Hadir: <strong><?= count($hadirRows) ?></strong> |
            Belum Absen: <strong><?= count($tidakHadirRows) ?></strong>
        </p>

        <div class="table-wrap" style="margin-bottom:14px;">
            <table>
                <thead>
                <tr>
                    <th colspan="6" style="text-align:left;">Daftar Sudah Absen</th>
                </tr>
                <tr>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>Jurusan</th>
                    <th>NIS</th>
                    <th>Jabatan</th>
                    <th>Jam Scan</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$hadirRows): ?>
                    <tr><td colspan="6" style="text-align:center;">Belum ada yang absen.</td></tr>
                <?php else: ?>
                    <?php foreach ($hadirRows as $row): ?>
                        <tr>
                            <td>
                                <button
                                    type="button"
                                    class="btn-link-member"
                                    data-member-id="<?= (int) $row['anggota_id'] ?>"
                                    data-member-name="<?= e((string) $row['nama']) ?>"
                                    data-current-status="hadir">
                                    <?= e((string) $row['nama']) ?>
                                </button>
                            </td>
                            <td><?= e((string) $row['kelas']) ?></td>
                            <td><?= e((string) $row['jurusan']) ?></td>
                            <td><?= e((string) $row['nis']) ?></td>
                            <td><?= e((string) $row['jabatan']) ?></td>
                            <td><?= e(date('H:i:s', strtotime((string) $row['waktu_scan']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th colspan="5" style="text-align:left;">Daftar Belum Absen</th>
                </tr>
                <tr>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>Jurusan</th>
                    <th>NIS</th>
                    <th>Jabatan</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$tidakHadirRows): ?>
                    <tr><td colspan="5" style="text-align:center;">Semua anggota aktif sudah absen.</td></tr>
                <?php else: ?>
                    <?php foreach ($tidakHadirRows as $row): ?>
                        <tr>
                            <td>
                                <button
                                    type="button"
                                    class="btn-link-member"
                                    data-member-id="<?= (int) $row['anggota_id'] ?>"
                                    data-member-name="<?= e((string) $row['nama']) ?>"
                                    data-current-status="tidak_hadir">
                                    <?= e((string) $row['nama']) ?>
                                </button>
                            </td>
                            <td><?= e((string) $row['kelas']) ?></td>
                            <td><?= e((string) $row['jurusan']) ?></td>
                            <td><?= e((string) $row['nis']) ?></td>
                            <td><?= e((string) $row['jabatan']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($todayMeeting): ?>
<div id="statusModalToday" class="status-modal" hidden>
    <div class="status-modal-backdrop" data-close-modal="1"></div>
    <div class="status-modal-content">
        <h3>Ubah Status Absen</h3>
        <p id="statusModalTodayName" style="margin-top:6px;"></p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="set_status_today">
            <input type="hidden" name="pertemuan_id" value="<?= (int) $todayMeeting['id'] ?>">
            <input type="hidden" name="anggota_id" id="statusModalTodayMemberId" value="0">
            <label>Status
                <select name="status_absen" id="statusModalTodaySelect" required>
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
    const modal = document.getElementById('statusModalToday');
    if (!modal) return;
    const nameEl = document.getElementById('statusModalTodayName');
    const memberIdEl = document.getElementById('statusModalTodayMemberId');
    const statusEl = document.getElementById('statusModalTodaySelect');

    document.querySelectorAll('.btn-link-member').forEach((btn) => {
        btn.addEventListener('click', () => {
            nameEl.textContent = `Nama: ${btn.dataset.memberName || '-'}`;
            memberIdEl.value = btn.dataset.memberId || '0';
            statusEl.value = btn.dataset.currentStatus || 'hadir';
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

<!-- <section class="panel"> -->
    <!-- <h3>Grafik Kehadiran 7 Hari</h3> -->
    <!-- <canvas id="attendanceChart" height="110" data-labels='<?= e(json_encode(array_keys($chartData))) ?>' data-values='<?= e(json_encode(array_values($chartData))) ?>'></canvas> -->
<!-- </section> -->
