<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
if ($id < 1) {
    exit('Data tidak valid.');
}

$stmt = db()->prepare('
    SELECT a.nama, a.kelas, a.jurusan, a.nis, a.jabatan, b.kode_unik, b.qr_value
    FROM anggota a
    LEFT JOIN barcode b ON b.anggota_id = a.id
    WHERE a.id = :id
    LIMIT 1
');
$stmt->execute(['id' => $id]);
$person = $stmt->fetch();
if (!$person) {
    exit('Data tidak ditemukan.');
}
$qrUrl = 'https://quickchart.io/qr?text=' . rawurlencode((string) $person['qr_value']) . '&size=220';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kartu <?= e($person['jabatan']) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        @media print {
            .id-card.nkk-card {
                background: #fff !important;
                background-image: none !important;
                border-color: #e6e6eb !important;
            }
            .id-card.nkk-card::before {
                content: none !important;
                display: none !important;
                background: none !important;
            }
        }
    </style>
</head>
<body class="card-print">
    <section class="id-card nkk-card">
        <img src="../assets/img/nkk.png" alt="Logo NKK" class="nkk-card-header-logo">
        <h2>NKK Bahasa Jepang</h2>
        <p class="nkk-role"><?= e(strtoupper((string) $person['jabatan'])) ?></p>
        <h3><?= e($person['nama']) ?></h3>
        <p><?= e($person['kelas']) ?> <?= e($person['jurusan']) ?></p>
        <p>NIS <?= e($person['nis']) ?></p>
        <div class="qr-shell">
            <img src="<?= e($qrUrl) ?>" alt="QR Code" class="qr-image">
            <span class="qr-logo-badge">
                <img src="../assets/img/nkk.png" alt="Logo NKK">
            </span>
        </div>
        <code><?= e($person['kode_unik']) ?></code>
        <div class="print-buttons">
            <button class="btn btn-primary" onclick="window.print()">Print</button>
            <a class="btn" href="<?= e($qrUrl) ?>" download="qr-<?= e($person['kode_unik']) ?>.png">Download QR</a>
        </div>
    </section>
</body>
</html>
