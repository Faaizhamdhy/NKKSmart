<?php
declare(strict_types=1);

ensure_db_column('pertemuan', 'manual_active', 'TINYINT(1) NOT NULL DEFAULT 0');
ensure_db_column('pertemuan', 'is_libur', 'TINYINT(1) NOT NULL DEFAULT 0');

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? 'create';
    $pdo = db();

    if ($action === 'activate') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->beginTransaction();
            $pdo->exec('UPDATE pertemuan SET manual_active = 0');
            $stmt = $pdo->prepare('UPDATE pertemuan SET manual_active = 1 WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $pdo->commit();
            set_flash('success', 'Pertemuan berhasil diaktifkan manual.');
        }
        redirect('index.php?page=pertemuan');
    }

    if ($action === 'deactivate') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE pertemuan SET manual_active = 0 WHERE id = :id');
            $stmt->execute(['id' => $id]);
            set_flash('success', 'Pertemuan dinonaktifkan.');
        }
        redirect('index.php?page=pertemuan');
    }

    if ($action === 'set_libur') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE pertemuan SET is_libur = 1, manual_active = 0 WHERE id = :id');
            $stmt->execute(['id' => $id]);
            set_flash('success', 'Pertemuan ditandai sebagai libur.');
        }
        redirect('index.php?page=pertemuan');
    }

    if ($action === 'unset_libur') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE pertemuan SET is_libur = 0 WHERE id = :id');
            $stmt->execute(['id' => $id]);
            set_flash('success', 'Status libur dibatalkan.');
        }
        redirect('index.php?page=pertemuan');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM pertemuan WHERE id = :id');
            $stmt->execute(['id' => $id]);
            set_flash('success', 'Pertemuan berhasil dihapus.');
        }
        redirect('index.php?page=pertemuan');
    }

    $errors = validate_required([
        'nama_pertemuan' => 'Nama pertemuan',
        'pertemuan_ke' => 'Pertemuan ke',
        'tanggal' => 'Tanggal',
        'jam_mulai_scan' => 'Jam mulai scan',
        'jam_akhir_scan' => 'Jam akhir scan',
    ]);

    $ke = (int) ($_POST['pertemuan_ke'] ?? 0);
    if ($ke < 1) {
        $errors[] = 'Pertemuan ke harus lebih dari 0.';
    }
    if (strtotime((string) ($_POST['jam_akhir_scan'] ?? '')) <= strtotime((string) ($_POST['jam_mulai_scan'] ?? ''))) {
        $errors[] = 'Jam akhir scan harus lebih besar dari jam mulai.';
    }

    if (!$errors && $action === 'create') {
        $stmt = $pdo->prepare('
            INSERT INTO pertemuan (nama_pertemuan, pertemuan_ke, tanggal, jam_mulai_scan, jam_akhir_scan, keterangan, manual_active, created_at)
            VALUES (:nama_pertemuan, :pertemuan_ke, :tanggal, :jam_mulai_scan, :jam_akhir_scan, :keterangan, 0, :created_at)
        ');
        $stmt->execute([
            'nama_pertemuan' => trim((string) $_POST['nama_pertemuan']),
            'pertemuan_ke' => $ke,
            'tanggal' => $_POST['tanggal'],
            'jam_mulai_scan' => $_POST['jam_mulai_scan'],
            'jam_akhir_scan' => $_POST['jam_akhir_scan'],
            'keterangan' => trim((string) ($_POST['keterangan'] ?? '')),
            'created_at' => now(),
        ]);
        set_flash('success', 'Pertemuan berhasil dibuat.');
    } elseif (!$errors && $action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id < 1) {
            $errors[] = 'ID pertemuan tidak valid.';
        } else {
            $stmt = $pdo->prepare('
                UPDATE pertemuan
                SET nama_pertemuan = :nama_pertemuan,
                    pertemuan_ke = :pertemuan_ke,
                    tanggal = :tanggal,
                    jam_mulai_scan = :jam_mulai_scan,
                    jam_akhir_scan = :jam_akhir_scan,
                    keterangan = :keterangan
                WHERE id = :id
            ');
            $stmt->execute([
                'id' => $id,
                'nama_pertemuan' => trim((string) $_POST['nama_pertemuan']),
                'pertemuan_ke' => $ke,
                'tanggal' => $_POST['tanggal'],
                'jam_mulai_scan' => $_POST['jam_mulai_scan'],
                'jam_akhir_scan' => $_POST['jam_akhir_scan'],
                'keterangan' => trim((string) ($_POST['keterangan'] ?? '')),
            ]);
            set_flash('success', 'Pertemuan berhasil diperbarui.');
        }
    }

    if ($errors) {
        set_flash('danger', implode(' ', $errors));
    }
    redirect('index.php?page=pertemuan');
}

$editId = (int) ($_GET['edit_id'] ?? 0);
$editData = null;
if ($editId > 0) {
    $editStmt = db()->prepare('SELECT * FROM pertemuan WHERE id = :id LIMIT 1');
    $editStmt->execute(['id' => $editId]);
    $editData = $editStmt->fetch();
}

$pertemuan = db()->query('
    SELECT *,
    CASE
        WHEN is_libur = 1 THEN 0
        WHEN manual_active = 1 THEN 1
        WHEN tanggal = CURDATE() AND CURTIME() BETWEEN jam_mulai_scan AND jam_akhir_scan THEN 1
        ELSE 0
    END AS aktif
    FROM pertemuan
    ORDER BY tanggal DESC, pertemuan_ke DESC
')->fetchAll();
?>
<section class="panel">
    <h3><?= $editData ? 'Edit Pertemuan' : 'Buat Pertemuan Baru' ?></h3>
    <form method="post" class="grid-form form-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editData ? 'update' : 'create' ?>">
        <?php if ($editData): ?>
            <input type="hidden" name="id" value="<?= (int) $editData['id'] ?>">
        <?php endif; ?>
        <label>Nama Pertemuan
            <input type="text" name="nama_pertemuan" placeholder="Pertemuan 1" value="<?= e($editData['nama_pertemuan'] ?? '') ?>" required>
        </label>
        <label>Pertemuan ke-
            <input type="number" name="pertemuan_ke" min="1" value="<?= e((string) ($editData['pertemuan_ke'] ?? '')) ?>" required>
        </label>
        <label>Tanggal
            <input type="date" name="tanggal" value="<?= e((string) ($editData['tanggal'] ?? '')) ?>" required>
        </label>
        <label>Jam Mulai Scan
            <input type="time" name="jam_mulai_scan" value="<?= e(substr((string) ($editData['jam_mulai_scan'] ?? ''), 0, 5)) ?>" required>
        </label>
        <label>Jam Akhir Scan
            <input type="time" name="jam_akhir_scan" value="<?= e(substr((string) ($editData['jam_akhir_scan'] ?? ''), 0, 5)) ?>" required>
        </label>
        <label>Keterangan
            <input type="text" name="keterangan" value="<?= e($editData['keterangan'] ?? '') ?>">
        </label>
        <button class="btn btn-primary"><?= $editData ? 'Update Pertemuan' : 'Simpan Pertemuan' ?></button>
        <?php if ($editData): ?>
            <a class="btn" href="index.php?page=pertemuan">Batal Edit</a>
        <?php endif; ?>
    </form>
</section>

<section class="panel">
    <h3>Daftar Pertemuan</h3>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Nama</th>
                <th>Ke</th>
                <th>Tanggal</th>
                <th>Jam Scan</th>
                <th>Status</th>
                <th>Keterangan</th>
                <th>Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pertemuan as $row): ?>
                <tr>
                    <td><?= e($row['nama_pertemuan']) ?></td>
                    <td><?= (int) $row['pertemuan_ke'] ?></td>
                    <td><?= e(date('d-m-Y', strtotime((string) $row['tanggal']))) ?></td>
                    <td><?= e(substr((string) $row['jam_mulai_scan'], 0, 5)) ?> - <?= e(substr((string) $row['jam_akhir_scan'], 0, 5)) ?></td>
                    <td>
                        <?php if ((int) ($row['is_libur'] ?? 0) === 1): ?>
                            <span class="badge" style="background:#dbeafe;color:#1d4ed8;">Libur</span>
                        <?php elseif ((int) ($row['manual_active'] ?? 0) === 1): ?>
                            <span class="badge success">Aktif Manual</span>
                        <?php elseif ((int) $row['aktif'] === 1): ?>
                            <span class="badge success">Aktif Otomatis</span>
                        <?php else: ?>
                            <span class="badge">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($row['keterangan']) ?></td>
                    <td>
                        <div class="toolbar">
                            <?php if ((int) ($row['is_libur'] ?? 0) === 1): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="unset_libur">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button class="btn" type="submit">Batal Libur</button>
                                </form>
                            <?php elseif ((int) ($row['manual_active'] ?? 0) === 1): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="deactivate">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button class="btn" type="submit">Nonaktifkan</button>
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="activate">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button class="btn btn-primary" type="submit">Aktifkan</button>
                                </form>
                            <?php endif; ?>
                            <?php if ((int) ($row['is_libur'] ?? 0) === 0): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="set_libur">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button class="btn" type="submit">Libur</button>
                                </form>
                            <?php endif; ?>
                            <a class="btn" href="index.php?page=pertemuan&edit_id=<?= (int) $row['id'] ?>">Edit</a>
                            <form method="post" onsubmit="return confirm('Hapus pertemuan ini? Data absensi terkait juga akan terhapus.');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button class="btn" type="submit">Hapus</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
