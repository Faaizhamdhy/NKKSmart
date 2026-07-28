<?php
declare(strict_types=1);

ensure_db_column('anggota', 'jenis_kelamin', "ENUM('L','P') NULL");

$anggotaMdPath = dirname(__DIR__) . '/anggota.md';
$totalAnggota = (int) db()->query("SELECT COUNT(*) FROM anggota WHERE is_deleted = 0")->fetchColumn();
if ($totalAnggota === 0 && is_file($anggotaMdPath)) {
    try {
        $sync = import_anggota_md($anggotaMdPath);
        set_flash('success', "Import awal anggota.md: {$sync['inserted']} data baru.");
        redirect('index.php?page=anggota');
    } catch (Throwable $e) {
        set_flash('danger', 'Import awal anggota.md gagal: ' . $e->getMessage());
    }
}

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $pdo = db();

    if ($action === 'import_md') {
        try {
            $sync = import_anggota_md($anggotaMdPath);
            set_flash('success', "Import manual berhasil. Insert: {$sync['inserted']}, Update: {$sync['updated']}, Total diproses: {$sync['total']}.");
        } catch (Throwable $e) {
            set_flash('danger', 'Import anggota.md gagal: ' . $e->getMessage());
        }
        redirect('index.php?page=anggota');
    }

    if ($action === 'delete_anggota') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $barcodeStmt = $pdo->prepare("SELECT kode_unik FROM barcode WHERE anggota_id = :id");
            $barcodeStmt->execute(['id' => $id]);
            $kodeUnikRows = $barcodeStmt->fetchAll(PDO::FETCH_COLUMN);

            $pdo->beginTransaction();
            try {
                $deleteStmt = $pdo->prepare("DELETE FROM anggota WHERE id = :id");
                $deleteStmt->execute(['id' => $id]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal menghapus data anggota: ' . $e->getMessage());
                redirect('index.php?page=anggota');
            }

            $deletedCache = 0;
            $cacheDir = dirname(__DIR__) . '/assets/cache/qr';
            foreach ($kodeUnikRows as $kodeUnik) {
                $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $kodeUnik) ?: sha1((string) $kodeUnik);
                $cacheFile = $cacheDir . '/' . $safeName . '.png';
                if (is_file($cacheFile) && @unlink($cacheFile)) {
                    $deletedCache++;
                }
            }

            $cacheText = $deletedCache > 0
                ? " dan {$deletedCache} file cache QR ikut dihapus."
                : '.';
            set_flash('success', 'Data anggota berhasil dihapus permanen dari database' . $cacheText);
        }
        redirect('index.php?page=anggota');
    }

    $nama = trim((string) ($_POST['nama'] ?? ''));
    $kelasRaw = trim((string) ($_POST['kelas'] ?? ''));
    $jurusanRaw = trim((string) ($_POST['jurusan'] ?? ''));
    $nisRaw = trim((string) ($_POST['nis'] ?? ''));
    $jenisKelamin = strtoupper(trim((string) ($_POST['jenis_kelamin'] ?? '')));
    $jabatan = trim((string) ($_POST['jabatan'] ?? 'Anggota'));
    $status = trim((string) ($_POST['status'] ?? 'Aktif'));

    $parsed = parse_class_and_jurusan($kelasRaw, $jurusanRaw);
    $kelas = $parsed['kelas'];
    $jurusan = $parsed['jurusan'];
    $nis = $nisRaw === '' ? null : preg_replace('/\D+/', '', $nisRaw);

    $errors = [];
    if ($nama === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if (!in_array($kelas, ['X', 'XI', 'XII'], true)) {
        $errors[] = 'Kelas harus X, XI, atau XII.';
    }
    if ($jurusan === '') {
        $errors[] = 'Jurusan wajib diisi.';
    }
    if (class_requires_nis($kelas) && ($nis === null || $nis === '')) {
        $errors[] = "NIS wajib untuk kelas {$kelas}.";
    }
    if ($nis !== null && $nis !== '' && strlen($nis) < 5) {
        $errors[] = 'NIS minimal 5 digit.';
    }
    if (!in_array($jenisKelamin, ['L', 'P'], true)) {
        $errors[] = 'Jenis Kelamin wajib dipilih (L/P).';
    }
    if (!in_array($jabatan, ['Anggota', 'Pengurus'], true)) {
        $jabatan = 'Anggota';
    }
    if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
        $status = 'Aktif';
    }

    if ($action === 'add_anggota') {
        if (!$errors && $nis !== null) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM anggota WHERE nis = :nis AND is_deleted = 0");
            $check->execute(['nis' => $nis]);
            if ((int) $check->fetchColumn() > 0) {
                $errors[] = 'NIS sudah terdaftar.';
            }
        }

        if (!$errors) {
            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("
                    INSERT INTO anggota (kode_qr, nama, nama_lengkap, kelas, jurusan, nis, jenis_kelamin, jabatan, status, is_deleted, created_at)
                    VALUES (NULL, :nama, :nama_lengkap, :kelas, :jurusan, :nis, :jenis_kelamin, :jabatan, :status, 0, :created_at)
                ");
                $ins->execute([
                    'nama' => $nama,
                    'nama_lengkap' => $nama,
                    'kelas' => $kelas,
                    'jurusan' => $jurusan,
                    'nis' => $nis,
                    'jenis_kelamin' => $jenisKelamin,
                    'jabatan' => $jabatan,
                    'status' => $status,
                    'created_at' => now(),
                ]);
                $anggotaId = (int) $pdo->lastInsertId();

                $kode = generate_unique_code('NKKA');
                $qrValue = 'NKKSMART|MEMBER|' . $kode;
                $barcode = $pdo->prepare("
                    INSERT INTO barcode (kode_unik, qr_value, anggota_id, pengurus_id, created_at)
                    VALUES (:kode_unik, :qr_value, :anggota_id, NULL, :created_at)
                ");
                $barcode->execute([
                    'kode_unik' => $kode,
                    'qr_value' => $qrValue,
                    'anggota_id' => $anggotaId,
                    'created_at' => now(),
                ]);
                $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                    'kode_qr' => $kode,
                    'id' => $anggotaId
                ]);
                $pdo->commit();
                set_flash('success', 'Data berhasil ditambahkan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log("Add anggota failed: " . $e->getMessage() . " | Data: " . json_encode([
                    'nama' => $nama, 'kelas' => $kelas, 'jurusan' => $jurusan, 'nis' => $nis
                ]));
                set_flash('danger', 'Gagal menambahkan data: ' . $e->getMessage() . '. Cek log jika perlu.');
            }
        } else {
            set_flash('danger', implode(' ', $errors));
        }
        redirect('index.php?page=anggota');
    }

    if ($action === 'edit_anggota') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id < 1) {
            $errors[] = 'ID tidak valid.';
        }
        if (!$errors && $nis !== null) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM anggota WHERE nis = :nis AND id <> :id AND is_deleted = 0");
            $check->execute(['nis' => $nis, 'id' => $id]);
            if ((int) $check->fetchColumn() > 0) {
                $errors[] = 'NIS sudah dipakai anggota lain.';
            }
        }

        if (!$errors) {
            $up = $pdo->prepare("
                UPDATE anggota
                SET nama = :nama,
                    nama_lengkap = :nama_lengkap,
                    kelas = :kelas,
                    jurusan = :jurusan,
                    nis = :nis,
                    jenis_kelamin = :jenis_kelamin,
                    jabatan = :jabatan,
                    status = :status,
                    is_deleted = :is_deleted,
                    updated_at = :updated_at
                WHERE id = :id
            ");
            $up->execute([
                'id' => $id,
                'nama' => $nama,
                'nama_lengkap' => $nama,
                'kelas' => $kelas,
                'jurusan' => $jurusan,
                'nis' => $nis,
                'jenis_kelamin' => $jenisKelamin,
                'jabatan' => $jabatan,
                'status' => $status,
                'is_deleted' => $status === 'Nonaktif' ? 1 : 0,
                'updated_at' => now(),
            ]);
            set_flash('success', 'Data berhasil diperbarui. QR tidak diubah.');
        } else {
            set_flash('danger', implode(' ', $errors));
        }
        redirect('index.php?page=anggota');
    }
}

$editId = (int) ($_GET['edit_id'] ?? 0);
$editData = null;
if ($editId > 0) {
    $ed = db()->prepare("SELECT * FROM anggota WHERE id = :id LIMIT 1");
    $ed->execute(['id' => $editId]);
    $editData = $ed->fetch();
}

$kelasFilter = trim((string) ($_GET['kelas_filter'] ?? ''));
$jurusanFilter = trim((string) ($_GET['jurusan_filter'] ?? ''));
$jabatanFilter = trim((string) ($_GET['jabatan_filter'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));

$clauses = [];
$params = [];
if (in_array($kelasFilter, ['X', 'XI', 'XII'], true)) {
    $clauses[] = "a.kelas = ?";
    $params[] = $kelasFilter;
}
if ($jurusanFilter !== '') {
    $clauses[] = "TRIM(a.jurusan) = ?";
    $params[] = $jurusanFilter;
}
if (in_array($jabatanFilter, ['Anggota', 'Pengurus'], true)) {
    $clauses[] = "a.jabatan = ?";
    $params[] = $jabatanFilter;
}
if ($search !== '') {
    $clauses[] = "(a.nama LIKE ? OR a.nis LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}
$whereClause = $clauses ? 'WHERE a.is_deleted = 0 AND ' . implode(' AND ', $clauses) : 'WHERE a.is_deleted = 0';
$jkExpr = db_column_exists('anggota', 'lp')
    ? "COALESCE(NULLIF(a.jenis_kelamin, ''), NULLIF(a.lp, ''), '-')"
    : "COALESCE(NULLIF(a.jenis_kelamin, ''), '-')";
$sql = "
    SELECT a.*, {$jkExpr} AS jenis_kelamin_view, b.kode_unik, b.qr_value
    FROM anggota a
    LEFT JOIN barcode b ON b.anggota_id = a.id
    {$whereClause}
    ORDER BY a.nama
";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$jurusanList = db()->query("
    SELECT MIN(TRIM(jurusan)) AS jurusan
    FROM anggota
    WHERE is_deleted = 0
      AND jurusan IS NOT NULL
      AND jurusan != ''
    GROUP BY LOWER(TRIM(jurusan))
    ORDER BY jurusan
")->fetchAll(PDO::FETCH_COLUMN);
?>
<section class="panel">
    <h3><?= $editData ? 'Edit Data Anggota/Pengurus' : 'Tambah Anggota/Pengurus' ?></h3>
    <form method="post" class="grid-form member-form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editData ? 'edit_anggota' : 'add_anggota' ?>">
        <?php if ($editData): ?><input type="hidden" name="id" value="<?= (int) $editData['id'] ?>"><?php endif; ?>
        <label>Nama
            <input type="text" name="nama" value="<?= e($editData['nama'] ?? '') ?>" required>
        </label>
        <label>Kelas
            <select name="kelas" id="kelasSelect" required>
                <?php foreach (['X', 'XI', 'XII'] as $k): ?>
                    <option value="<?= $k ?>" <?= (($editData['kelas'] ?? 'X') === $k) ? 'selected' : '' ?>><?= $k ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Jurusan
            <input type="text" name="jurusan" value="<?= e($editData['jurusan'] ?? '') ?>" placeholder="PPLG / TJKT 1" required>
        </label>
        <label>NIS
            <input type="text" name="nis" id="nisInput" value="<?= e($editData['nis'] ?? '') ?>" placeholder="Boleh kosong untuk kelas X">
            <small id="nisHint">Kelas X: NIS opsional. Kelas XI/XII: NIS wajib.</small>
        </label>
        <label>Jenis Kelamin
            <?php $jkValue = strtoupper((string) ($editData['jenis_kelamin'] ?? ($editData['lp'] ?? ''))); ?>
            <select name="jenis_kelamin" required>
                <option value="">Pilih</option>
                <option value="L" <?= $jkValue === 'L' ? 'selected' : '' ?>>L</option>
                <option value="P" <?= $jkValue === 'P' ? 'selected' : '' ?>>P</option>
            </select>
        </label>
        <label>Jabatan
            <select name="jabatan">
                <?php foreach (['Anggota', 'Pengurus'] as $j): ?>
                    <option value="<?= $j ?>" <?= (($editData['jabatan'] ?? 'Anggota') === $j) ? 'selected' : '' ?>><?= $j ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Status
            <select name="status">
                <?php foreach (['Aktif', 'Nonaktif'] as $s): ?>
                    <option value="<?= $s ?>" <?= (($editData['status'] ?? 'Aktif') === $s) ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-primary"><?= $editData ? 'Update Data' : 'Simpan Data' ?></button>
        <?php if ($editData): ?><a class="btn" href="index.php?page=anggota">Batal Edit</a><?php endif; ?>
    </form>
</section>

<section class="panel">
    <form method="get" class="toolbar">
        <input type="hidden" name="page" value="anggota">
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
        <input type="search" name="search" placeholder="Cari nama" value="<?= e($search) ?>">
        <button class="btn">Filter</button>
        <a class="btn" href="exports/anggota_csv.php?kelas_filter=<?= urlencode($kelasFilter) ?>&jurusan_filter=<?= urlencode($jurusanFilter) ?>&jabatan_filter=<?= urlencode($jabatanFilter) ?>&search=<?= urlencode($search) ?>">
            <i class="fa-solid fa-file-csv"></i>&nbsp;Export Anggota CSV
        </a>
        <a class="btn" href="exports/anggota_doc.php?kelas_filter=<?= urlencode($kelasFilter) ?>&jurusan_filter=<?= urlencode($jurusanFilter) ?>&jabatan_filter=<?= urlencode($jabatanFilter) ?>&search=<?= urlencode($search) ?>">
            <i class="fa-solid fa-file-word"></i>&nbsp;Export Anggota Word
        </a>
    </form>
    <form id="selectedCardForm" method="post" action="exports/kartu_selected.php" target="_blank" class="toolbar">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button class="btn btn-primary" type="submit">
            <i class="fa-solid fa-file-pdf"></i>&nbsp;Cetak PDF
        </button>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th style="width:48px;text-align:center;">
                    <input type="checkbox" id="selectAllCards" title="Pilih semua">
                </th>
                <th>QR</th>
                <th>Nama</th>
                <th>Kelas</th>
                <th>Jurusan</th>
                <th>NIS</th>
                <th>Jenis Kelamin</th>
                <th>Jabatan</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td style="text-align:center;">
                        <input
                            type="checkbox"
                            class="card-select-item"
                            name="anggota_ids[]"
                            value="<?= (int) $r['id'] ?>"
                            form="selectedCardForm">
                    </td>
                    <td><code><?= e($r['kode_unik'] ?? $r['kode_qr']) ?></code></td>
                    <td><?= e($r['nama']) ?></td>
                    <td><?= e($r['kelas']) ?></td>
                    <td><?= e($r['jurusan']) ?></td>
                    <td><?= e($r['nis']) ?></td>
                    <td><?= e((string) $r['jenis_kelamin_view']) ?></td>
                    <td><?= e($r['jabatan']) ?></td>
                    <td><?= e($r['status']) ?></td>
                    <td>
                        <div class="toolbar">
                            <a class="btn" href="index.php?page=anggota&edit_id=<?= (int) $r['id'] ?>">Edit</a>
                            <a class="btn" target="_blank" href="pages/kartu.php?type=anggota&id=<?= (int) $r['id'] ?>">Print QR</a>
                            <form method="post" onsubmit="return confirm('Hapus permanen data ini dari database?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_anggota">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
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

<script>
(() => {
    const kelasSelect = document.getElementById('kelasSelect');
    const nisInput = document.getElementById('nisInput');
    const hint = document.getElementById('nisHint');
    const selectAllCards = document.getElementById('selectAllCards');
    const cardItems = Array.from(document.querySelectorAll('.card-select-item'));
    const cardForm = document.getElementById('selectedCardForm');
    const syncNisRule = () => {
        const wajib = ['XI', 'XII'].includes(kelasSelect.value);
        nisInput.required = wajib;
        hint.textContent = wajib
            ? 'Kelas XI/XII: NIS wajib diisi.'
            : 'Kelas X: NIS opsional (boleh kosong).';
    };

    selectAllCards?.addEventListener('change', () => {
        cardItems.forEach((item) => {
            item.checked = selectAllCards.checked;
        });
    });

    cardItems.forEach((item) => {
        item.addEventListener('change', () => {
            if (!selectAllCards) return;
            const allChecked = cardItems.length > 0 && cardItems.every((el) => el.checked);
            selectAllCards.checked = allChecked;
        });
    });

    cardForm?.addEventListener('submit', (event) => {
        const selected = cardItems.filter((item) => item.checked).length;
        if (selected === 0) {
            event.preventDefault();
            alert('Pilih minimal 1 anggota untuk dicetak.');
        }
    });

    kelasSelect?.addEventListener('change', syncNisRule);
    syncNisRule();
})();
</script>
