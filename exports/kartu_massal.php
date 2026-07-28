<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

function ensureDir(string $dir): void
{
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}

function optimizeBackgroundImage(string $src, string $dest): bool
{
    if (!is_file($src)) {
        return false;
    }
    if (is_file($dest) && filemtime($dest) >= filemtime($src)) {
        return true;
    }
    if (!extension_loaded('gd')) {
        return false;
    }

    $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    if ($ext === 'jpg' || $ext === 'jpeg') {
        $img = @imagecreatefromjpeg($src);
    } elseif ($ext === 'png') {
        $img = @imagecreatefrompng($src);
    } else {
        return false;
    }

    if (!$img) {
        return false;
    }

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w <= 0 || $h <= 0) {
        imagedestroy($img);
        return false;
    }

    $targetW = min(1100, $w);
    $targetH = (int) round(($targetW / $w) * $h);
    $tmp = imagecreatetruecolor($targetW, $targetH);
    imagecopyresampled($tmp, $img, 0, 0, 0, 0, $targetW, $targetH, $w, $h);
    $ok = imagejpeg($tmp, $dest, 72);
    imagedestroy($tmp);
    imagedestroy($img);

    return (bool) $ok;
}

function resolveQrImageSrc(string $kodeUnik, string $qrValue, string $cacheDirFs, string $cacheDirWeb): string
{
    $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $kodeUnik) ?: sha1($kodeUnik);
    $targetFs = $cacheDirFs . DIRECTORY_SEPARATOR . $safeName . '.png';
    $targetWeb = $cacheDirWeb . '/' . rawurlencode($safeName) . '.png';

    if (is_file($targetFs) && filesize($targetFs) > 0) {
        return $targetWeb;
    }

    $url = 'https://quickchart.io/qr?text=' . rawurlencode($qrValue) . '&size=220&margin=0';
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 4,
            'ignore_errors' => true,
        ],
    ]);
    $png = @file_get_contents($url, false, $context);
    if (is_string($png) && strlen($png) > 100 && str_starts_with($png, "\x89PNG")) {
        @file_put_contents($targetFs, $png);
        if (is_file($targetFs) && filesize($targetFs) > 0) {
            return $targetWeb;
        }
    }

    return $url;
}

$perPage = isset($_GET['per_page']) && (int) $_GET['per_page'] === 20 ? 20 : 0;
$page = max(1, (int) ($_GET['page'] ?? 1));

$total = (int) db()->query('
    SELECT COUNT(*)
    FROM anggota a
    INNER JOIN barcode b ON b.anggota_id = a.id
    WHERE a.is_deleted = 0
')->fetchColumn();

$sql = '
    SELECT a.nama, a.kelas, a.jurusan, a.jabatan, a.nis, b.kode_unik, b.qr_value
    FROM anggota a
    INNER JOIN barcode b ON b.anggota_id = a.id
    WHERE a.is_deleted = 0
    ORDER BY a.nama
';
if ($perPage > 0) {
    $offset = ($page - 1) * $perPage;
    $sql .= ' LIMIT :limit OFFSET :offset';
    $stmt = db()->prepare($sql);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
} else {
    $rows = db()->query($sql)->fetchAll();
}

$totalPages = $perPage > 0 ? max(1, (int) ceil($total / $perPage)) : 1;

$cacheRootFs = __DIR__ . '/../assets/cache';
$cacheQrFs = $cacheRootFs . '/qr';
ensureDir($cacheQrFs);

$bgSourceFs = __DIR__ . '/../assets/img/kartu_bg.jpg';
$bgOptimizedFs = $cacheRootFs . '/kartu_bg_print.jpg';
$bgWeb = '../assets/img/kartu_bg.jpg';
if (optimizeBackgroundImage($bgSourceFs, $bgOptimizedFs)) {
    $bgWeb = '../assets/cache/kartu_bg_print.jpg';
}

$cards = [];
foreach ($rows as $r) {
    $cards[] = [
        'nama' => (string) $r['nama'],
        'kelas' => (string) $r['kelas'],
        'jurusan' => (string) $r['jurusan'],
        'jabatan' => (string) $r['jabatan'],
        'nis' => (string) $r['nis'],
        'kode_unik' => (string) $r['kode_unik'],
        'qr_src' => resolveQrImageSrc(
            (string) $r['kode_unik'],
            (string) $r['qr_value'],
            $cacheQrFs,
            '../assets/cache/qr'
        ),
    ];
}

$preloadQrs = array_slice($cards, 0, 8);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Kartu Massal</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="preload" as="image" href="<?= htmlspecialchars($bgWeb) ?>">
    <link rel="preload" as="image" href="../assets/img/nkk.png">
    <?php foreach ($preloadQrs as $p): ?>
        <link rel="preload" as="image" href="<?= htmlspecialchars($p['qr_src']) ?>">
    <?php endforeach; ?>
    <style>
        .massal-card {
            position: relative;
            overflow: hidden;
            isolation: isolate;
        }
        .massal-card-bg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center center;
            z-index: 0;
            pointer-events: none;
        }
        .massal-card::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(255,255,255,.86) 0%, rgba(255,255,255,.72) 100%);
            z-index: 1;
            pointer-events: none;
        }
        .massal-card > :not(.massal-card-bg) {
            position: relative;
            z-index: 2;
        }
        .massal-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            justify-content: space-between;
        }
        .massal-toolbar-left,
        .massal-toolbar-right {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }
        .massal-page-info {
            font-size: .88rem;
            color: #5a5a66;
            padding-inline: 4px;
        }
        @media print {
            .massal-card,
            .massal-card::before,
            .massal-card-bg {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
            .massal-card-bg {
                display: none !important;
            }
            .massal-card::before,
            .nkk-card::before {
                content: none !important;
                display: none !important;
                background: none !important;
            }
            .massal-card,
            .nkk-card {
                background: #fff !important;
                background-image: none !important;
                border-color: #e6e6eb !important;
            }
            .massal-card {
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .massal-toolbar {
                display: none !important;
            }
            .massal-card,
            .massal-card *,
            .nkk-card,
            .nkk-card *,
            .massal-card::before,
            .nkk-card::before {
                box-shadow: none !important;
                filter: none !important;
                text-shadow: none !important;
                backdrop-filter: none !important;
            }
            .massal-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 3mm;
            }
            .massal-grid .id-card {
                min-height: 84mm;
                padding: 9px;
            }
            body.massal-mode-20 .massal-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 2.2mm;
            }
            body.massal-mode-20 .massal-grid .id-card {
                min-height: 58mm;
                border-radius: 8px;
                padding: 6px;
            }
            body.massal-mode-20 .massal-grid .nkk-card-header-logo {
                width: 26px !important;
                height: 26px !important;
                margin-bottom: 2px !important;
            }
            body.massal-mode-20 .massal-grid .id-card h2 {
                font-size: 10px;
                margin: 2px 0;
            }
            body.massal-mode-20 .massal-grid .id-card h3 {
                font-size: 9px;
                margin: 2px 0;
            }
            body.massal-mode-20 .massal-grid .id-card p,
            body.massal-mode-20 .massal-grid .id-card code {
                font-size: 7.5px;
                margin: 1.5px 0;
                line-height: 1.25;
            }
            body.massal-mode-20 .massal-grid .qr-shell {
                width: 68px;
                height: 68px;
                margin: 3px auto;
            }
            body.massal-mode-20 .massal-grid .qr-logo-badge {
                width: 12px;
                height: 12px;
                border-radius: 4px;
                border-width: 1px;
            }
            body.massal-mode-20 .massal-grid .qr-logo-badge img {
                width: 8px !important;
                height: 8px !important;
            }
        }
    </style>
</head>
<body class="massal-body <?= $perPage === 20 ? 'massal-mode-20' : '' ?>">
<div class="massal-toolbar print-buttons">
    <div class="massal-toolbar-left">
        <button class="btn btn-primary" onclick="window.print()">Print</button>
        <a class="btn <?= $perPage === 0 ? 'btn-primary' : '' ?>" href="kartu_massal.php">Semua Kartu</a>
        <a class="btn <?= $perPage === 20 ? 'btn-primary' : '' ?>" href="kartu_massal.php?per_page=20&page=1">Mode 20 Kartu / Hal</a>
    </div>
    <?php if ($perPage === 20): ?>
        <div class="massal-toolbar-right">
            <a class="btn" href="kartu_massal.php?per_page=20&page=<?= max(1, $page - 1) ?>">Sebelumnya</a>
            <span class="massal-page-info">Halaman <?= $page ?> / <?= $totalPages ?></span>
            <a class="btn" href="kartu_massal.php?per_page=20&page=<?= min($totalPages, $page + 1) ?>">Berikutnya</a>
        </div>
    <?php endif; ?>
</div>
<div class="massal-grid">
    <?php foreach ($cards as $r): ?>
        <article class="id-card nkk-card massal-card">
            <img src="<?= htmlspecialchars($bgWeb) ?>" alt="" class="massal-card-bg" aria-hidden="true" loading="eager" decoding="async">
            <img src="../assets/img/nkk.png" alt="Logo NKK" class="nkk-card-header-logo">
            <h2>NKK Bahasa Jepang</h2>
            <p class="nkk-role"><?= htmlspecialchars(strtoupper($r['jabatan'])) ?></p>
            <h3><?= htmlspecialchars($r['nama']) ?></h3>
            <p><?= htmlspecialchars($r['kelas']) ?> <?= htmlspecialchars($r['jurusan']) ?></p>
            <p>NIS <?= htmlspecialchars($r['nis']) ?></p>
            <div class="qr-shell">
                <img src="<?= htmlspecialchars($r['qr_src']) ?>" alt="QR Code" class="qr-image" loading="eager" decoding="async">
                <span class="qr-logo-badge">
                    <img src="../assets/img/nkk.png" alt="Logo NKK">
                </span>
            </div>
            <code><?= htmlspecialchars($r['kode_unik']) ?></code>
        </article>
    <?php endforeach; ?>
</div>
</body>
</html>
