<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$isAdminScan = current_admin() !== null;
$styleVersion = (string) filemtime(__DIR__ . '/assets/css/style.css');
$scriptVersion = (string) filemtime(__DIR__ . '/assets/js/scan.js');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan Absensi Public - NKKSmart</title>
    <link rel="icon" type="image/png" href="assets/img/nkk.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="fa/fa/fa/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= urlencode($styleVersion) ?>">
</head>
<body class="scan-public-body">
    <main class="scan-public-wrap">
        <header class="scan-public-topbar">
            <h1 class="scan-public-brand"><img src="assets/img/nkk.png" alt="logo" class="mini-logo"> NKKSmart Scanner</h1>
            <a class="btn login-admin-btn" href="login.php">
                <i class="fa-solid fa-right-to-bracket"></i>
                <span>Login Admin</span>
            </a>
        </header>
        <section class="scan-shell scan-public" data-api-url="api/scan_absen.php" data-status-url="api/scan_absen.php?status=1" data-geofence-url="api/geofence.php" data-manual-allowed="<?= $isAdminScan ? '1' : '0' ?>">
            <div class="scan-layout">
                <div class="scan-left">
                    <div class="scan-card-glow" aria-hidden="true"></div>
                    <div class="scan-camera-header">
                        <div>
                            <p class="scan-eyebrow">Scan Absensi</p>
                            <h2>Area Kamera</h2>
                        </div>
                        <span class="scan-chip"><i class="fa-solid fa-qrcode"></i> Public</span>
                    </div>
                    <div class="scan-camera-frame">
                        <video id="scannerVideo" autoplay muted playsinline></video>
                        <div class="scan-overlay" aria-hidden="true">
                            <div id="scanTracker" class="scan-tracker idle"></div>
                            <div id="scanLoading" class="scan-loading">
                                <span class="scan-spinner"></span>
                                <span id="scanLoadingText">Mendeteksi QR...</span>
                            </div>
                        </div>
                    </div>
                    <canvas id="scannerCanvas" hidden></canvas>
                    <div class="scan-primary-actions">
                        <button id="startScan" class="btn btn-primary scan-main-btn scan-icon-btn" type="button" title="Mulai Scan" aria-label="Mulai Scan">
                            <i class="fa-solid fa-play"></i>
                        </button>
                        <button id="stopScan" class="btn scan-main-btn scan-icon-btn" type="button" title="Stop Scan" aria-label="Stop Scan">
                            <i class="fa-solid fa-stop"></i>
                        </button>
                        <button id="mirrorScan" class="btn scan-main-btn scan-icon-btn" type="button" title="Mirror / Ganti Kamera" aria-label="Mirror atau Ganti Kamera">
                            <i class="fa-solid fa-rotate"></i>
                        </button>
                    </div>
                    <div class="scan-feedback-card">
                        <div class="scan-feedback-head">
                            <div class="camera-state-wrap">
                                <span class="camera-dot" id="cameraDot" aria-hidden="true"></span>
                                <span id="cameraState">Kamera nonaktif</span>
                            </div>
                            <span class="scan-manual-badge"><?= $isAdminScan ? 'Aktif manual' : 'Public only' ?></span>
                        </div>
                        <div id="scanStatus" class="scan-status neutral">Tekan "Mulai Scan" untuk mengaktifkan kamera.</div>
                        <div id="meetingStatus" class="meeting-status">Memeriksa status pertemuan...</div>
                        <div id="geoStatus" class="meeting-status">Memeriksa lokasi perangkat...</div>
                    </div>
                </div>
                <div class="scan-right">
                    <article class="scan-info-card scan-info-hero">
                        <h3 class="scan-title">
                            <span class="scan-icon" aria-hidden="true"><i class="fa-solid fa-camera"></i></span>
                            Halaman Scan Public
                        </h3>
                        <p class="scan-subtitle">Akses scan publik tetap aman untuk absensi anggota dan pengurus, tanpa membuka dashboard admin.</p>
                    </article>

                    <article class="scan-info-card">
                        <h4 class="scan-side-title">Kontrol Scanner</h4>
                        <div class="scan-controls">
                            <label>Jenis Scan
                                <select id="scanType">
                                    <option value="auto">Auto (Anggota & Pengurus)</option>
                                    <option value="anggota">Anggota</option>
                                    <option value="pengurus">Pengurus</option>
                                </select>
                            </label>
                            <label>Kamera
                                <select id="cameraSelect"></select>
                            </label>
                            <?php if ($isAdminScan): ?>
                                <div class="manual-section" id="manualSection">
                                    <label>Input Manual (Admin)
                                        <input type="text" id="manualCode" placeholder="Masukkan kode unik">
                                    </label>
                                    <button id="manualSubmit" class="btn" type="button"><i class="fa-solid fa-keyboard"></i>&nbsp;Submit Manual</button>
                                </div>
                            <?php else: ?>
                                <p class="manual-note">Input manual hanya tersedia untuk admin login.</p>
                            <?php endif; ?>
                        </div>
                    </article>

                    <article class="scan-info-card scan-log-card">
                        <div class="scan-card-head">
                            <h4 class="scan-side-title">Riwayat Scan Cepat</h4>
                            <span class="scan-chip scan-chip-soft"><i class="fa-solid fa-bolt"></i> Live</span>
                        </div>
                        <div class="scan-log">
                            <ul id="scanLog"></ul>
                        </div>
                    </article>
                </div>
            </div>
        </section>
        <div id="scanPopupHost" class="scan-popup-host" aria-live="polite" aria-atomic="true"></div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
    <script defer src="assets/js/scan.js?v=<?= urlencode($scriptVersion) ?>"></script>
</body>
</html>
