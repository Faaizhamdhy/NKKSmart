<?php
declare(strict_types=1);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'import_anggota_file') {
        if (!isset($_FILES['anggota_file']) || $_FILES['anggota_file']['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'File import tidak valid.');
            redirect('index.php?page=settings');
        }

        $filename = strtolower((string) ($_FILES['anggota_file']['name'] ?? ''));
        $tmpPath = (string) $_FILES['anggota_file']['tmp_name'];

        try {
            if (str_ends_with($filename, '.csv')) {
                $result = import_anggota_csv_file($tmpPath);
            } elseif (str_ends_with($filename, '.doc') || str_ends_with($filename, '.html') || str_ends_with($filename, '.htm')) {
                $result = import_anggota_word_file($tmpPath);
            } else {
                set_flash('danger', 'Format file belum didukung. Gunakan CSV atau Word (.doc) hasil export sistem.');
                redirect('index.php?page=settings');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Import gagal: ' . $e->getMessage());
            redirect('index.php?page=settings');
        }

        set_flash('success', "Import selesai. Baru: {$result['inserted']}, Update: {$result['updated']}, Skip: {$result['skipped']}.");
        redirect('index.php?page=settings');
    }
}
?>
<section class="cards">
    <article class="card">
        <h3>Backup Database</h3>
        <p>Download backup SQL cepat dari data saat ini.</p>
        <a class="btn btn-primary" href="exports/backup_sql.php">Download Backup .sql</a>
    </article>
    <article class="card">
        <h3>Import Anggota</h3>
        <p>Bisa import dari CSV atau Word tabel hasil export Data Anggota (format .doc/.html berisi tabel).</p>
        <form method="post" enctype="multipart/form-data" class="grid-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="import_anggota_file">
            <input type="file" name="anggota_file" accept=".csv,.doc,.html,.htm" required>
            <button class="btn">Import File Anggota</button>
        </form>
    </article>
    <article class="card">
        <h3>Print Kartu Massal</h3>
        <p>Cetak semua kartu anggota sekaligus.</p>
        <a class="btn" href="exports/kartu_massal.php" target="_blank">Buka Mode Print</a>
    </article>
</section>
