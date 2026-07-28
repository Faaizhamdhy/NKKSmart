<?php
declare(strict_types=1);

db()->exec("
    CREATE TABLE IF NOT EXISTS geofence_settings (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        lat DOUBLE NULL,
        lng DOUBLE NULL,
        radius INT NOT NULL DEFAULT 600,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
db()->exec("INSERT INTO geofence_settings (id, radius, updated_at) VALUES (1, 600, NOW()) ON DUPLICATE KEY UPDATE id = id");

if (is_post()) {
    verify_csrf();
    $lat = isset($_POST['lat']) ? (float) $_POST['lat'] : 0.0;
    $lng = isset($_POST['lng']) ? (float) $_POST['lng'] : 0.0;
    $radius = max(50, min(10000, (int) ($_POST['radius'] ?? 600)));

    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        set_flash('danger', 'Koordinat tidak valid.');
        redirect('index.php?page=lokasi');
    }

    $stmt = db()->prepare("
        UPDATE geofence_settings
        SET lat = :lat, lng = :lng, radius = :radius, updated_at = :updated_at
        WHERE id = 1
    ");
    $stmt->execute([
        'lat' => $lat,
        'lng' => $lng,
        'radius' => $radius,
        'updated_at' => now(),
    ]);
    set_flash('success', 'Lokasi geofence berhasil disimpan.');
    redirect('index.php?page=lokasi');
}

$configStmt = db()->query("SELECT lat, lng, radius, updated_at FROM geofence_settings WHERE id = 1 LIMIT 1");
$config = $configStmt->fetch() ?: ['lat' => null, 'lng' => null, 'radius' => 600, 'updated_at' => null];
$lat = $config['lat'] !== null ? (float) $config['lat'] : -6.914744;
$lng = $config['lng'] !== null ? (float) $config['lng'] : 107.609810;
$radius = (int) ($config['radius'] ?? 600);
?>
<section class="panel">
    <h3>Set Lokasi Geofence Scan</h3>
    <p class="scan-subtitle">Klik peta untuk memilih titik pusat lokasi, lalu atur radius area scan (meter).</p>
    <form method="post" class="grid-form" id="geoForm">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Latitude
            <input type="number" step="0.000001" id="latInput" name="lat" value="<?= e((string) $lat) ?>" required>
        </label>
        <label>Longitude
            <input type="number" step="0.000001" id="lngInput" name="lng" value="<?= e((string) $lng) ?>" required>
        </label>
        <label>Radius (meter)
            <input type="number" id="radiusInput" name="radius" min="50" max="10000" value="<?= $radius ?>" required>
        </label>
        <button class="btn btn-primary" type="submit">Simpan Lokasi</button>
    </form>
    <div id="geoMap" style="height: 460px; border-radius: 16px; margin-top: 14px; border:1px solid var(--line);"></div>
    <p style="margin-top:10px;color:var(--muted);font-size:.9rem;">
        Update terakhir:
        <?= $config['updated_at'] ? e(date('d-m-Y H:i:s', strtotime((string) $config['updated_at']))) : '-' ?>
    </p>
</section>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(() => {
    const latInput = document.getElementById('latInput');
    const lngInput = document.getElementById('lngInput');
    const radiusInput = document.getElementById('radiusInput');
    const mapEl = document.getElementById('geoMap');
    if (!latInput || !lngInput || !radiusInput || !mapEl || !window.L) return;

    const initialLat = parseFloat(latInput.value) || -6.914744;
    const initialLng = parseFloat(lngInput.value) || 107.609810;
    const initialRadius = parseInt(radiusInput.value || '600', 10);

    const map = L.map('geoMap').setView([initialLat, initialLng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    let marker = L.marker([initialLat, initialLng], { draggable: true }).addTo(map);
    let circle = L.circle([initialLat, initialLng], {
        radius: initialRadius,
        color: '#e84545',
        fillColor: '#e84545',
        fillOpacity: 0.12
    }).addTo(map);

    const syncPosition = (lat, lng) => {
        latInput.value = lat.toFixed(6);
        lngInput.value = lng.toFixed(6);
        marker.setLatLng([lat, lng]);
        circle.setLatLng([lat, lng]);
    };

    map.on('click', (event) => {
        const { lat, lng } = event.latlng;
        syncPosition(lat, lng);
    });

    marker.on('dragend', (event) => {
        const pos = event.target.getLatLng();
        syncPosition(pos.lat, pos.lng);
    });

    radiusInput.addEventListener('input', () => {
        const radius = Math.max(50, Math.min(10000, parseInt(radiusInput.value || '600', 10)));
        circle.setRadius(radius);
    });
})();
</script>
