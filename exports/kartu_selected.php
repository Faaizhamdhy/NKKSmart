<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_login();

if (!is_post()) {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}
verify_csrf();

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

$selectedIdsRaw = $_POST['anggota_ids'] ?? [];
$selectedIds = [];
if (is_array($selectedIdsRaw)) {
    foreach ($selectedIdsRaw as $id) {
        $intId = (int) $id;
        if ($intId > 0) {
            $selectedIds[$intId] = $intId;
        }
    }
}
$selectedIds = array_values($selectedIds);

if (!$selectedIds) {
    exit('Tidak ada anggota yang dipilih.');
}

$placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
$stmt = db()->prepare("
    SELECT a.id, a.nama, a.kelas, a.jurusan, a.jabatan, a.nis, b.kode_unik, b.qr_value
    FROM anggota a
    INNER JOIN barcode b ON b.anggota_id = a.id
    WHERE a.is_deleted = 0
      AND a.id IN ($placeholders)
    ORDER BY a.nama
");
$stmt->execute($selectedIds);
$rows = $stmt->fetchAll();

if (!$rows) {
    exit('Data anggota terpilih tidak ditemukan.');
}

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

$pages = array_chunk($cards, 9);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Kartu Terpilih</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
        .selected-print-wrap {
            padding: 12px;
            display: grid;
            gap: 12px;
            background: #f8f8fb;
        }
        .selected-print-toolbar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: center;
        }
        .pdf-sheet {
            background: #fff;
            border: 1px solid #e3e5ee;
            border-radius: 10px;
            padding: 6mm;
            display: grid;
            grid-template-columns: repeat(3, 62mm);
            grid-template-rows: repeat(3, 88mm);
            gap: 4mm;
            justify-content: center;
            align-content: start;
        }
        .pdf-sheet .id-card {
            width: 62mm;
            height: 88mm;
            min-height: 88mm;
            padding: 9px;
            border-radius: 10px;
            page-break-inside: avoid;
            break-inside: avoid;
            overflow: hidden;
            box-shadow: none;
        }
        .pdf-sheet .id-card h2 {
            font-size: 13px;
            margin: 4px 0;
        }
        .pdf-sheet .id-card h3 {
            font-size: 12px;
            margin: 4px 0;
        }
        .pdf-sheet .id-card p,
        .pdf-sheet .id-card code {
            font-size: 10px;
            margin: 3px 0;
            line-height: 1.25;
        }
        .pdf-sheet .nkk-card-header-logo {
            width: 34px !important;
            height: 34px !important;
            margin-bottom: 4px !important;
        }
        .pdf-sheet .qr-shell {
            width: 104px;
            height: 104px;
            margin: 6px auto;
        }
        .pdf-sheet .qr-logo-badge {
            width: 16px;
            height: 16px;
            border-radius: 5px;
            border-width: 1px;
        }
        .pdf-sheet .qr-logo-badge img {
            width: 12px !important;
            height: 12px !important;
        }
        @page {
            size: A4;
            margin: 7mm;
        }
        @media print {
            * {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
            body { margin: 0; background: #fff; }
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
            .selected-print-wrap { padding: 0; background: #fff; gap: 0; }
            .selected-print-toolbar {
                display: none !important;
            }
            .pdf-sheet {
                border: 0;
                border-radius: 0;
                box-shadow: none;
                padding: 0;
                width: 100%;
                min-height: 0;
                page-break-after: always;
                break-after: page;
            }
            .pdf-sheet:last-child {
                page-break-after: auto;
                break-after: auto;
            }
            .pdf-sheet .id-card,
            .pdf-sheet .id-card *,
            .pdf-sheet .id-card::before,
            .massal-card,
            .massal-card * {
                box-shadow: none !important;
                filter: none !important;
                text-shadow: none !important;
                backdrop-filter: none !important;
            }
        }
    </style>
</head>
<body>
<main class="selected-print-wrap">
    <div class="selected-print-toolbar print-buttons">
        <button class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
        <a class="btn" href="../index.php?page=anggota">Kembali</a>
    </div>
    <?php foreach ($pages as $pageCards): ?>
        <section class="pdf-sheet">
            <?php foreach ($pageCards as $card): ?>
                <article class="id-card nkk-card massal-card">
                    <img src="../assets/img/nkk.png" alt="Logo NKK" class="nkk-card-header-logo">
                    <h2>NKK Bahasa Jepang</h2>
                    <p class="nkk-role"><?= htmlspecialchars(strtoupper($card['jabatan'])) ?></p>
                    <h3><?= htmlspecialchars($card['nama']) ?></h3>
                    <p><?= htmlspecialchars($card['kelas']) ?> <?= htmlspecialchars($card['jurusan']) ?></p>
                    <p>NIS <?= htmlspecialchars($card['nis']) ?></p>
                    <div class="qr-shell">
                        <img src="<?= htmlspecialchars($card['qr_src']) ?>" alt="QR Code" class="qr-image">
                        <span class="qr-logo-badge">
                            <img src="../assets/img/nkk.png" alt="Logo NKK">
                        </span>
                    </div>
                    <code><?= htmlspecialchars($card['kode_unik']) ?></code>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</main>
</body>
</html>
