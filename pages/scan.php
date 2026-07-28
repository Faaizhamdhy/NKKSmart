<?php
declare(strict_types=1);
?>
<section class="scan-shell" data-api-url="api/scan_absen.php" data-status-url="api/scan_absen.php?status=1" data-geofence-url="api/geofence.php" data-manual-allowed="1">
    <div class="scan-layout">
        <div class="scan-left">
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
                <button id="mirrorScan" class="btn scan-main-btn scan-icon-btn" type="button" title="Mirror Video" aria-label="Mirror Video">
                    <i class="fa-solid fa-rotate"></i>
                </button>
                <button id="switchCameraScan" class="btn scan-main-btn scan-icon-btn" type="button" title="Ganti Kamera (Depan/Belakang)" aria-label="Ganti Kamera">
                    <i class="fa-solid fa-camera-rotate"></i>
                </button>
            </div>
        </div>
        <div class="scan-right">
            <h3 class="scan-title">
                <span class="scan-icon" aria-hidden="true"><i class="fa-solid fa-camera"></i></span>
                Mode Scan Absensi
            </h3>
            <p class="scan-subtitle">Scan QR/Barcode dari kartu anggota atau pengurus secara cepat.</p>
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
                <label>Input Manual
                    <input type="text" id="manualCode" placeholder="Masukkan kode unik">
                </label>
                <button id="manualSubmit" class="btn" type="button"><i class="fa-solid fa-keyboard"></i>&nbsp;Submit Manual</button>
            </div>
            <div class="camera-state-wrap">
                <span class="camera-dot" id="cameraDot" aria-hidden="true"></span>
                <span id="cameraState">Kamera nonaktif</span>
            </div>
            <div id="scanStatus" class="scan-status neutral">Siap untuk scan.</div>
            <div id="meetingStatus" class="meeting-status">Memeriksa status pertemuan...</div>
            <div id="geoStatus" class="meeting-status">Memeriksa lokasi perangkat...</div>
            <div class="scan-log">
                <h4>Riwayat Scan Cepat</h4>
                <ul id="scanLog"></ul>
            </div>
        </div>
    </div>
</section>
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script defer src="assets/js/scan.js"></script>
