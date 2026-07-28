<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    $valid = isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    if (!$valid) {
        http_response_code(419);
        exit('CSRF token tidak valid.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function db_column_exists(string $table, string $column): bool
{
    $sql = "
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
          AND COLUMN_NAME = :column_name
    ";
    $stmt = db()->prepare($sql);
    $stmt->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);
    return (int) $stmt->fetchColumn() > 0;
}

function ensure_db_column(string $table, string $column, string $definition): void
{
    if (db_column_exists($table, $column)) {
        return;
    }
    $sql = sprintf(
        'ALTER TABLE `%s` ADD COLUMN `%s` %s',
        str_replace('`', '', $table),
        str_replace('`', '', $column),
        $definition
    );
    db()->exec($sql);
}

function validate_required(array $fields): array
{
    $errors = [];
    foreach ($fields as $key => $label) {
        $value = trim((string) ($_POST[$key] ?? ''));
        if ($value === '') {
            $errors[] = $label . ' wajib diisi.';
        }
    }
    return $errors;
}

function normalize_class_level(string $className): string
{
    return stripos($className, 'XI') === 0 ? 'XI' : 'X';
}

function generate_unique_code(string $prefix = 'NKKP'): string
{
    $prefix = strtoupper(trim($prefix));
    if ($prefix === '' || $prefix === 'NKKA' || $prefix === 'NKK') {
        $prefix = 'NKKP';
    }

    $pdo = db();
    $attempts = 0;
    while ($attempts < 5) {
        $stmt = $pdo->prepare("
            SELECT MAX(CAST(SUBSTRING_INDEX(kode_unik, '-', -1) AS UNSIGNED)) AS max_num
            FROM barcode
            WHERE kode_unik REGEXP ?
        ");
        $stmt->execute(['^' . $prefix . '-[0-9]+$']);
        $maxNum = (int) ($stmt->fetchColumn() ?: 0);
        $candidate = $prefix . '-' . str_pad((string) (++$maxNum), 4, '0', STR_PAD_LEFT);

        // Check duplicate
        $check = $pdo->prepare("SELECT COUNT(*) FROM barcode WHERE kode_unik = ?");
        $check->execute([$candidate]);
        if ((int) $check->fetchColumn() === 0) {
            return $candidate;
        }
        $attempts++;
    }
    throw new RuntimeException("Failed to generate unique code for {$prefix} after 5 attempts");
}

function parse_class_and_jurusan(string $kelasInput, ?string $jurusanInput = null): array
{
    $raw = trim($kelasInput);
    $jurusan = trim((string) $jurusanInput);
    if ($raw === '') {
        return ['kelas' => 'X', 'jurusan' => $jurusan ?: '-', 'tingkat' => 'X'];
    }

    if (preg_match('/^(XII|XI|X)\s*[- ]?\s*(.*)$/i', $raw, $m)) {
        $kelas = strtoupper($m[1]);
        $tail = trim($m[2]);
        if ($jurusan === '') {
            $jurusan = $tail !== '' ? $tail : '-';
        }
        return ['kelas' => $kelas, 'jurusan' => $jurusan, 'tingkat' => $kelas];
    }

    $kelas = normalize_class_level($raw);
    return ['kelas' => $kelas, 'jurusan' => ($jurusan === '' ? $raw : $jurusan), 'tingkat' => $kelas];
}

function class_requires_nis(string $kelas): bool
{
    $kelas = strtoupper(trim($kelas));
    return in_array($kelas, ['XI', 'XII'], true);
}

function parse_anggota_markdown(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $lines = preg_split('/\r\n|\r|\n/', (string) file_get_contents($path));
    $result = [];
    $currentKelas = 'X';
    $currentJurusan = '-';

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        if (preg_match('/^(XII|XI|X)\s+(.+)$/i', $line, $m)) {
            $currentKelas = strtoupper($m[1]);
            $currentJurusan = trim($m[2]);
            continue;
        }

        if (preg_match('/^\d+\.\s*(.*?)\s*-\s*([0-9]*)\s*-\s*(Anggota|Pengurus)\s*$/i', $line, $m)) {
            $nis = trim($m[2]);
            $result[] = [
                'nama' => trim($m[1]),
                'kelas' => $currentKelas,
                'jurusan' => $currentJurusan,
                'nis' => $nis === '' ? null : $nis,
                'jenis_kelamin' => null,
                'jabatan' => ucfirst(strtolower(trim($m[3]))),
                'status' => 'Aktif',
            ];
        }
    }
    return $result;
}

function normalize_csv_headers(array $header): array
{
    return array_map(static function ($value): string {
        $value = strtolower(trim((string) $value));
        $value = preg_replace('/[^a-z0-9_]+/', '_', $value);
        return trim((string) $value, '_');
    }, $header);
}

function csv_row_to_assoc(array $headerMap, array $row): array
{
    $assoc = [];
    foreach ($headerMap as $index => $name) {
        if ($name === '') {
            continue;
        }
        $assoc[$name] = trim((string) ($row[$index] ?? ''));
    }
    return $assoc;
}

function import_anggota_assoc_rows(array $rows, array $options = []): array
{
    $fallbackNameMatch = (bool) ($options['fallback_name_match'] ?? false);
    $pdo = db();
    $inserted = 0;
    $updated = 0;
    $skipped = 0;

    foreach ($rows as $assoc) {
        if (empty($assoc)) {
            $skipped++;
            continue;
        }

        $nama = trim((string) ($assoc['nama'] ?? $assoc['nama_lengkap'] ?? ''));
        $kelasRaw = trim((string) ($assoc['kelas'] ?? ''));
        $jurusanRaw = trim((string) ($assoc['jurusan'] ?? ''));
        $nisRaw = trim((string) ($assoc['nis'] ?? ''));
        $jenisKelamin = strtoupper(trim((string) ($assoc['jenis_kelamin'] ?? $assoc['lp'] ?? '')));
        $jabatan = trim((string) ($assoc['jabatan'] ?? 'Anggota'));
        $status = trim((string) ($assoc['status'] ?? 'Aktif'));
        $kodeQr = trim((string) ($assoc['kode_qr'] ?? $assoc['kode_unik'] ?? ''));

        $parsed = parse_class_and_jurusan($kelasRaw, $jurusanRaw);
        $nis = $nisRaw === '' ? null : preg_replace('/\D+/', '', $nisRaw);

        if (!in_array($jabatan, ['Anggota', 'Pengurus'], true)) {
            $jabatan = 'Anggota';
        }
        if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
            $status = 'Aktif';
        }
        if (!in_array($jenisKelamin, ['L', 'P'], true)) {
            $jenisKelamin = null;
        }

        if ($nama === '' || !in_array($parsed['kelas'], ['X', 'XI', 'XII'], true) || $parsed['jurusan'] === '') {
            $skipped++;
            continue;
        }
        if (class_requires_nis($parsed['kelas']) && ($nis === null || strlen($nis) < 5)) {
            $skipped++;
            continue;
        }

        if ($kodeQr !== '') {
            $find = $pdo->prepare('SELECT id FROM anggota WHERE kode_qr = :kode_qr LIMIT 1');
            $find->execute(['kode_qr' => $kodeQr]);
        } elseif ($nis !== null) {
            $find = $pdo->prepare('SELECT id FROM anggota WHERE nis = :nis LIMIT 1');
            $find->execute(['nis' => $nis]);
        } elseif ($fallbackNameMatch) {
            $find = $pdo->prepare('SELECT id FROM anggota WHERE nama = :nama AND kelas = :kelas AND jurusan = :jurusan LIMIT 1');
            $find->execute([
                'nama' => $nama,
                'kelas' => $parsed['kelas'],
                'jurusan' => $parsed['jurusan'],
            ]);
        } else {
            $find = $pdo->prepare('SELECT NULL WHERE 1 = 0');
            $find->execute();
        }
        $existingId = (int) ($find->fetchColumn() ?: 0);

        $pdo->beginTransaction();
        try {
            if ($existingId > 0) {
                $update = $pdo->prepare("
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
                $update->execute([
                    'id' => $existingId,
                    'nama' => $nama,
                    'nama_lengkap' => $nama,
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                    'nis' => $nis,
                    'jenis_kelamin' => $jenisKelamin,
                    'jabatan' => $jabatan,
                    'status' => $status,
                    'is_deleted' => $status === 'Nonaktif' ? 1 : 0,
                    'updated_at' => now(),
                ]);
                $anggotaId = $existingId;
                $updated++;
            } else {
                $insert = $pdo->prepare("
                    INSERT INTO anggota (kode_qr, nama, nama_lengkap, kelas, jurusan, nis, jenis_kelamin, jabatan, status, is_deleted, created_at)
                    VALUES (:kode_qr, :nama, :nama_lengkap, :kelas, :jurusan, :nis, :jenis_kelamin, :jabatan, :status, :is_deleted, :created_at)
                ");
                $insert->execute([
                    'kode_qr' => $kodeQr !== '' ? $kodeQr : null,
                    'nama' => $nama,
                    'nama_lengkap' => $nama,
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                    'nis' => $nis,
                    'jenis_kelamin' => $jenisKelamin,
                    'jabatan' => $jabatan,
                    'status' => $status,
                    'is_deleted' => $status === 'Nonaktif' ? 1 : 0,
                    'created_at' => now(),
                ]);
                $anggotaId = (int) $pdo->lastInsertId();
                $inserted++;
            }

            $barcodeFind = $pdo->prepare('SELECT id, kode_unik FROM barcode WHERE anggota_id = :anggota_id LIMIT 1');
            $barcodeFind->execute(['anggota_id' => $anggotaId]);
            $barcode = $barcodeFind->fetch();

            if ($barcode) {
                // Barcode lama selalu dipertahankan; import tidak boleh mengubah kode yang sudah ada.
                $kodeTetap = (string) $barcode['kode_unik'];
                $pdo->prepare('UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id')->execute([
                    'kode_qr' => $kodeTetap,
                    'id' => $anggotaId,
                ]);
            } else {
                $currentKodeStmt = $pdo->prepare('SELECT kode_qr FROM anggota WHERE id = :id LIMIT 1');
                $currentKodeStmt->execute(['id' => $anggotaId]);
                $currentKode = trim((string) ($currentKodeStmt->fetchColumn() ?: ''));

                $candidateKode = $kodeQr !== '' ? $kodeQr : $currentKode;
                if ($candidateKode !== '') {
                    $kodeCheck = $pdo->prepare('SELECT COUNT(*) FROM barcode WHERE kode_unik = :kode_unik');
                    $kodeCheck->execute(['kode_unik' => $candidateKode]);
                    $alreadyUsed = (int) $kodeCheck->fetchColumn() > 0;
                    if ($alreadyUsed) {
                        $candidateKode = '';
                    }
                }

                // Jika tidak ada kode QR dari import, otomatis generate kode baru.
                $kodeBaru = $candidateKode !== '' ? $candidateKode : generate_unique_code('NKKA');
                $barcodeInsert = $pdo->prepare("
                    INSERT INTO barcode (kode_unik, qr_value, anggota_id, pengurus_id, created_at)
                    VALUES (:kode_unik, :qr_value, :anggota_id, NULL, :created_at)
                ");
                $barcodeInsert->execute([
                    'kode_unik' => $kodeBaru,
                    'qr_value' => 'NKKSMART|MEMBER|' . $kodeBaru,
                    'anggota_id' => $anggotaId,
                    'created_at' => now(),
                ]);
                $pdo->prepare('UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id')->execute([
                    'kode_qr' => $kodeBaru,
                    'id' => $anggotaId,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            $skipped++;
        }
    }

    return [
        'inserted' => $inserted,
        'updated' => $updated,
        'skipped' => $skipped,
        'total' => $inserted + $updated + $skipped,
    ];
}

function import_anggota_csv_file(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException('File CSV tidak ditemukan.');
    }

    $handle = fopen($path, 'r');
    if (!$handle) {
        throw new RuntimeException('Gagal membaca file CSV.');
    }

    $header = fgetcsv($handle);
    if ($header === false) {
        fclose($handle);
        throw new RuntimeException('Header CSV tidak valid.');
    }

    $headerMap = normalize_csv_headers($header);
    $rows = [];
    $hasIdentityHeader = in_array('kode_qr', $headerMap, true)
        || in_array('kode_unik', $headerMap, true)
        || in_array('nis', $headerMap, true);

    while (($row = fgetcsv($handle)) !== false) {
        if (!$row || count(array_filter($row, static fn($value) => trim((string) $value) !== '')) === 0) {
            continue;
        }
        $rows[] = csv_row_to_assoc($headerMap, $row);
    }

    fclose($handle);

    return import_anggota_assoc_rows($rows, [
        // Legacy file tanpa identity boleh fallback by nama+kelas+jurusan.
        'fallback_name_match' => !$hasIdentityHeader,
    ]);
}

function import_anggota_word_file(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException('File Word tidak ditemukan.');
    }

    $html = (string) file_get_contents($path);
    if (trim($html) === '') {
        throw new RuntimeException('File Word kosong atau tidak bisa dibaca.');
    }
    if (stripos($html, '<table') === false) {
        throw new RuntimeException('Format Word tidak didukung. Gunakan file Word hasil export sistem (berisi tabel HTML).');
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();

    if (!$loaded) {
        throw new RuntimeException('Format Word/HTML tidak valid.');
    }

    $tables = $dom->getElementsByTagName('table');
    if ($tables->length === 0) {
        throw new RuntimeException('Tabel anggota tidak ditemukan pada file Word.');
    }

    $rows = [];
    foreach ($tables as $table) {
        if (!$table instanceof DOMElement) {
            continue;
        }

        $trs = $table->getElementsByTagName('tr');
        if ($trs->length < 2) {
            continue;
        }

        $headerRow = $trs->item(0);
        if (!$headerRow instanceof DOMElement) {
            continue;
        }

        $headerCells = $headerRow->getElementsByTagName('th');
        if (!$headerCells || $headerCells->length === 0) {
            $headerCells = $headerRow->getElementsByTagName('td');
        }
        if (!$headerCells || $headerCells->length === 0) {
            continue;
        }

        $header = [];
        foreach ($headerCells as $cell) {
            $header[] = trim((string) $cell->textContent);
        }
        $headerMap = normalize_csv_headers($header);

        $hasNama = in_array('nama', $headerMap, true) || in_array('nama_lengkap', $headerMap, true);
        $hasKelas = in_array('kelas', $headerMap, true);
        if (!$hasNama || !$hasKelas) {
            continue;
        }

        for ($i = 1; $i < $trs->length; $i++) {
            $cells = $trs->item($i)?->getElementsByTagName('td');
            if (!$cells || $cells->length === 0) {
                continue;
            }

            $row = [];
            foreach ($cells as $cell) {
                $row[] = trim((string) $cell->textContent);
            }

            if (count(array_filter($row, static fn($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $rows[] = csv_row_to_assoc($headerMap, $row);
        }
    }

    if (!$rows) {
        throw new RuntimeException('Data anggota tidak ditemukan pada tabel Word.');
    }

    return import_anggota_assoc_rows($rows, [
        // Word export sistem selalu punya kode_qr, jadi tidak perlu fallback nama.
        'fallback_name_match' => false,
    ]);
}

function table_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = :table
        AND COLUMN_NAME = :column
    ");
    $stmt->execute(['table' => $table, 'column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function ensure_nkk_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo = db();

    $alterList = [
        ['anggota', 'nama', "ALTER TABLE anggota ADD COLUMN nama VARCHAR(120) NULL AFTER id"],
        ['anggota', 'jurusan', "ALTER TABLE anggota ADD COLUMN jurusan VARCHAR(80) NOT NULL DEFAULT '-' AFTER kelas"],
        ['anggota', 'jabatan', "ALTER TABLE anggota ADD COLUMN jabatan ENUM('Anggota','Pengurus') NOT NULL DEFAULT 'Anggota' AFTER nis"],
        ['anggota', 'status', "ALTER TABLE anggota ADD COLUMN status ENUM('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif' AFTER jabatan"],
        ['anggota', 'is_deleted', "ALTER TABLE anggota ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER status"],
        ['anggota', 'jenis_kelamin', "ALTER TABLE anggota ADD COLUMN jenis_kelamin ENUM('L','P') NULL AFTER nis"],
        ['anggota', 'kode_qr', "ALTER TABLE anggota ADD COLUMN kode_qr VARCHAR(90) NULL AFTER id"],
        ['anggota', 'updated_at', "ALTER TABLE anggota ADD COLUMN updated_at DATETIME NULL AFTER created_at"],
        ['absensi', 'waktu_scan', "ALTER TABLE absensi ADD COLUMN waktu_scan DATETIME NULL AFTER scan_time"],
        ['pertemuan', 'manual_active', "ALTER TABLE pertemuan ADD COLUMN manual_active TINYINT(1) NOT NULL DEFAULT 0 AFTER jam_akhir_scan"],
    ];
    foreach ($alterList as [$table, $column, $sql]) {
        if (!table_has_column($pdo, $table, $column)) {
            $pdo->exec($sql);
        }
    }

    try {
        $pdo->exec("ALTER TABLE anggota MODIFY nis VARCHAR(30) NULL");
    } catch (Throwable $e) {
        // Abaikan error kompatibilitas.
    }
    if (table_has_column($pdo, 'anggota', 'tingkat_kelas')) {
        try {
            $pdo->exec("ALTER TABLE anggota DROP COLUMN tingkat_kelas");
        } catch (Throwable $e) {
            // Abaikan jika DB lama masih mengunci struktur.
        }
    }

    $pdo->exec("UPDATE anggota SET nama = COALESCE(NULLIF(nama, ''), nama_lengkap)");
    $pdo->exec("UPDATE anggota SET jabatan = COALESCE(NULLIF(jabatan,''), 'Anggota')");
    $pdo->exec("UPDATE anggota SET status = COALESCE(NULLIF(status,''), 'Aktif')");
    if (table_has_column($pdo, 'anggota', 'lp') && table_has_column($pdo, 'anggota', 'jenis_kelamin')) {
        $pdo->exec("UPDATE anggota SET jenis_kelamin = lp WHERE (jenis_kelamin IS NULL OR jenis_kelamin = '') AND lp IN ('L','P')");
    }
    $pdo->exec("UPDATE absensi SET waktu_scan = scan_time WHERE waktu_scan IS NULL");

    // Sinkron kode_qr dari tabel barcode.
    $pdo->exec("
        UPDATE anggota a
        INNER JOIN barcode b ON b.anggota_id = a.id
        SET a.kode_qr = b.kode_unik
        WHERE a.kode_qr IS NULL OR a.kode_qr = ''
    ");

    // Migrasi data lama pengurus ke anggota gabungan bila belum ada.
    try {
        $pengurusRows = $pdo->query("SELECT * FROM pengurus")->fetchAll();
        if ($pengurusRows) {
            foreach ($pengurusRows as $p) {
            $parsed = parse_class_and_jurusan((string) $p['kelas']);
            $nis = trim((string) ($p['nis'] ?? ''));
            if ($nis !== '') {
                $find = $pdo->prepare("SELECT id FROM anggota WHERE nis = :nis LIMIT 1");
                $find->execute(['nis' => $nis]);
                $existingId = (int) ($find->fetchColumn() ?: 0);
            } else {
                $find = $pdo->prepare("SELECT id FROM anggota WHERE nama = :nama AND kelas = :kelas AND jurusan = :jurusan LIMIT 1");
                $find->execute([
                    'nama' => (string) $p['nama_lengkap'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan']
                ]);
                $existingId = (int) ($find->fetchColumn() ?: 0);
            }

            if ($existingId > 0) {
                $upd = $pdo->prepare("
                    UPDATE anggota
                    SET nama = :nama, kelas = :kelas, jurusan = :jurusan, jabatan = 'Pengurus'
                    WHERE id = :id
                ");
                $upd->execute([
                    'id' => $existingId,
                    'nama' => (string) $p['nama_lengkap'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                ]);
                $anggotaId = $existingId;
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO anggota (kode_qr, nama, nama_lengkap, kelas, jurusan, nis, jabatan, status, is_deleted, created_at)
                    VALUES (NULL, :nama, :nama_lengkap, :kelas, :jurusan, :nis, 'Pengurus', 'Aktif', 0, :created_at)
                ");
                $ins->execute([
                    'nama' => (string) $p['nama_lengkap'],
                    'nama_lengkap' => (string) $p['nama_lengkap'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                    'nis' => $nis !== '' ? $nis : null,
                    'created_at' => now(),
                ]);
                $anggotaId = (int) $pdo->lastInsertId();
            }

            $oldBarcode = $pdo->prepare("SELECT id, kode_unik, qr_value FROM barcode WHERE pengurus_id = :pid LIMIT 1");
            $oldBarcode->execute(['pid' => (int) $p['id']]);
            $bc = $oldBarcode->fetch();
            if ($bc) {
                $existsBarcode = $pdo->prepare("SELECT id, kode_unik FROM barcode WHERE anggota_id = :anggota_id LIMIT 1");
                $existsBarcode->execute(['anggota_id' => $anggotaId]);
                $existingBarcode = $existsBarcode->fetch();

                if ($existingBarcode && (int) $existingBarcode['id'] !== (int) $bc['id']) {
                    // Simpan barcode lama untuk histori absensi lama tanpa mengikat ke anggota aktif.
                    $pdo->prepare("UPDATE barcode SET anggota_id = NULL, pengurus_id = NULL WHERE id = :id")->execute([
                        'id' => (int) $bc['id']
                    ]);
                    $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                        'kode_qr' => (string) $existingBarcode['kode_unik'],
                        'id' => $anggotaId
                    ]);
                } else {
                    $updBC = $pdo->prepare("UPDATE barcode SET anggota_id = :anggota_id, pengurus_id = NULL WHERE id = :id");
                    $updBC->execute(['anggota_id' => $anggotaId, 'id' => (int) $bc['id']]);
                    $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                        'kode_qr' => (string) $bc['kode_unik'],
                        'id' => $anggotaId
                    ]);
                }
            } else {
                $existsBarcode = $pdo->prepare("SELECT id, kode_unik FROM barcode WHERE anggota_id = :anggota_id LIMIT 1");
                $existsBarcode->execute(['anggota_id' => $anggotaId]);
                $existingBarcode = $existsBarcode->fetch();
                if ($existingBarcode) {
                    $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                        'kode_qr' => (string) $existingBarcode['kode_unik'],
                        'id' => $anggotaId
                    ]);
                } else {
                    $kode = generate_unique_code('NKKA');
                    $qrValue = 'NKKSMART|MEMBER|' . $kode;
                    $insBC = $pdo->prepare("
                        INSERT INTO barcode (kode_unik, qr_value, anggota_id, pengurus_id, created_at)
                        VALUES (:kode_unik, :qr_value, :anggota_id, NULL, :created_at)
                    ");
                    $insBC->execute([
                        'kode_unik' => $kode,
                        'qr_value' => $qrValue,
                        'anggota_id' => $anggotaId,
                        'created_at' => now(),
                    ]);
                    $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                        'kode_qr' => $kode,
                        'id' => $anggotaId
                    ]);
                }
                }
            }
            // Hapus/rename tabel pengurus lama agar migrasi ini tidak berjalan berulang-ulang
            $pdo->exec("RENAME TABLE pengurus TO pengurus_migrated_backup");
        }
    } catch (Throwable $e) {
        // Abaikan jika tabel tidak ada
    }
}
function import_anggota_md(string $path): array
{
    $rows = parse_anggota_markdown($path);
    if (!$rows) {
        return ['inserted' => 0, 'updated' => 0, 'total' => 0];
    }

    $pdo = db();
    $inserted = 0;
    $updated = 0;
    $pdo->beginTransaction();
    try {
        foreach ($rows as $row) {
            $parsed = parse_class_and_jurusan($row['kelas'], $row['jurusan']);
            $nis = $row['nis'] ? preg_replace('/\D+/', '', (string) $row['nis']) : null;
            $jenisKelamin = strtoupper(trim((string) ($row['jenis_kelamin'] ?? $row['lp'] ?? '')));
            if (!in_array($jenisKelamin, ['L', 'P'], true)) {
                $jenisKelamin = null;
            }
            $jabatan = in_array($row['jabatan'], ['Anggota', 'Pengurus'], true) ? $row['jabatan'] : 'Anggota';

            if ($nis) {
                $find = $pdo->prepare("SELECT id FROM anggota WHERE nis = :nis LIMIT 1");
                $find->execute(['nis' => $nis]);
                $id = (int) ($find->fetchColumn() ?: 0);
            } else {
                $find = $pdo->prepare("
                    SELECT id FROM anggota
                    WHERE nama = :nama AND kelas = :kelas AND jurusan = :jurusan
                    LIMIT 1
                ");
                $find->execute([
                    'nama' => $row['nama'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan']
                ]);
                $id = (int) ($find->fetchColumn() ?: 0);
            }

            if ($id > 0) {
                $up = $pdo->prepare("
                    UPDATE anggota
                    SET nama = :nama,
                        nama_lengkap = :nama_lengkap,
                        kelas = :kelas,
                        jurusan = :jurusan,
                        nis = :nis,
                        jenis_kelamin = :jenis_kelamin,
                        jabatan = :jabatan,
                        status = 'Aktif',
                        is_deleted = 0,
                        updated_at = :updated_at
                    WHERE id = :id
                ");
                $up->execute([
                    'id' => $id,
                    'nama' => $row['nama'],
                    'nama_lengkap' => $row['nama'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                    'nis' => $nis,
                    'jenis_kelamin' => $jenisKelamin,
                    'jabatan' => $jabatan,
                    'updated_at' => now(),
                ]);
                $updated++;
                $anggotaId = $id;
            } else {
                $in = $pdo->prepare("
                    INSERT INTO anggota (kode_qr, nama, nama_lengkap, kelas, jurusan, nis, jenis_kelamin, jabatan, status, is_deleted, created_at)
                    VALUES (NULL, :nama, :nama_lengkap, :kelas, :jurusan, :nis, :jenis_kelamin, :jabatan, 'Aktif', 0, :created_at)
                ");
                $in->execute([
                    'nama' => $row['nama'],
                    'nama_lengkap' => $row['nama'],
                    'kelas' => $parsed['kelas'],
                    'jurusan' => $parsed['jurusan'],
                    'nis' => $nis,
                    'jenis_kelamin' => $jenisKelamin,
                    'jabatan' => $jabatan,
                    'created_at' => now(),
                ]);
                $inserted++;
                $anggotaId = (int) $pdo->lastInsertId();
            }

            $bcFind = $pdo->prepare("SELECT id, kode_unik FROM barcode WHERE anggota_id = :anggota_id LIMIT 1");
            $bcFind->execute(['anggota_id' => $anggotaId]);
            $bc = $bcFind->fetch();
            if (!$bc) {
                $kode = generate_unique_code('NKKA');
                $qrValue = 'NKKSMART|MEMBER|' . $kode;
                $insBC = $pdo->prepare("
                    INSERT INTO barcode (kode_unik, qr_value, anggota_id, pengurus_id, created_at)
                    VALUES (:kode_unik, :qr_value, :anggota_id, NULL, :created_at)
                ");
                $insBC->execute([
                    'kode_unik' => $kode,
                    'qr_value' => $qrValue,
                    'anggota_id' => $anggotaId,
                    'created_at' => now(),
                ]);
                $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                    'kode_qr' => $kode,
                    'id' => $anggotaId
                ]);
            } else {
                $pdo->prepare("UPDATE anggota SET kode_qr = :kode_qr WHERE id = :id")->execute([
                    'kode_qr' => (string) $bc['kode_unik'],
                    'id' => $anggotaId
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['inserted' => $inserted, 'updated' => $updated, 'total' => count($rows)];
}
