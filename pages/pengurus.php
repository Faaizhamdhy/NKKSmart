<?php
declare(strict_types=1);

$anggotaMdPath = dirname(__DIR__) . '/anggota.md';
$totalPengurus = (int) db()->query("SELECT COUNT(*) FROM anggota WHERE is_deleted = 0 AND jabatan = 'Pengurus'")->fetchColumn();
if ($totalPengurus === 0 && is_file($anggotaMdPath)) {
    try {
        import_anggota_md($anggotaMdPath);
        $totalPengurus = (int) db()->query("SELECT COUNT(*) FROM anggota WHERE is_deleted = 0 AND jabatan = 'Pengurus'")->fetchColumn();
    } catch (Throwable $e) {
        // Abaikan error import otomatis agar halaman tetap tampil.
    }
}

$rows = db()->query("
    SELECT nama
    FROM anggota
    WHERE is_deleted = 0 AND jabatan = 'Pengurus'
    ORDER BY nama
")->fetchAll();
?>

<section class="panel">
    <h3>Daftar Nama Pengurus</h3>
    <?php if (!$rows): ?>
        <p>Belum ada data pengurus. Silakan import dari <code>anggota.md</code> di menu Data Anggota.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Pengurus</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($r['nama']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

