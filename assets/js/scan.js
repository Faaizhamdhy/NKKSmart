(() => {
    const shell = document.querySelector('.scan-shell');
    const video = document.getElementById('scannerVideo');
    const canvas = document.getElementById('scannerCanvas');
    const statusBox = document.getElementById('scanStatus');
    const meetingStatus = document.getElementById('meetingStatus');
    const geoStatus = document.getElementById('geoStatus');
    const manualCode = document.getElementById('manualCode');
    const manualSubmit = document.getElementById('manualSubmit');
    const scanType = document.getElementById('scanType');
    const cameraSelect = document.getElementById('cameraSelect');
    const scanLog = document.getElementById('scanLog');
    const startBtn = document.getElementById('startScan');
    const stopBtn = document.getElementById('stopScan');
    const mirrorBtn = document.getElementById('mirrorScan');
    const switchCameraBtn = document.getElementById('switchCameraScan');
    const cameraState = document.getElementById('cameraState');
    const cameraDot = document.getElementById('cameraDot');
    const popupHost = document.getElementById('scanPopupHost');
    const tracker = document.getElementById('scanTracker');
    const loadingBadge = document.getElementById('scanLoading');
    const loadingText = document.getElementById('scanLoadingText');
    const cameraFrame = document.querySelector('.scan-camera-frame');

    if (!shell || !video || !canvas || !statusBox || !tracker || !cameraFrame) return;

    const apiUrl = shell.dataset.apiUrl || 'api/scan_absen.php';
    const statusUrl = shell.dataset.statusUrl || '';
    const geofenceUrl = shell.dataset.geofenceUrl || 'api/geofence.php';
    const manualAllowed = shell.dataset.manualAllowed === '1';
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const detector = ('BarcodeDetector' in window)
        ? new window.BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13', 'ean_8'] })
        : null;
    const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

    let stream = null;
    let running = false;
    let lock = false;
    let frameBusy = false;
    let selectedDeviceId = '';
    let lastCode = '';
    let popupTimer = null;
    let statusPollInterval = null;
    let trackerFlashTimer = null;
    let trackerLostTimer = null;
    let lastMeetingStatus = '';
    let geoAllowed = true;
    let geoReason = '';
    let geofenceConfig = null;
    let currentDistance = null;

    let successAudio = null;
    const initAudio = () => {
        if (successAudio) return;
        successAudio = new Audio('/NKKSmart/assets/audio/notif.mp3');
        successAudio.volume = 0.8;
        successAudio.preload = 'auto';
    };

    const fallbackBeep = (ok) => {
        try {
            const ac = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ac.createOscillator();
            const gain = ac.createGain();
            osc.connect(gain);
            gain.connect(ac.destination);
            osc.frequency.value = ok ? 960 : 260;
            gain.gain.value = 0.08;
            osc.start();
            setTimeout(() => {
                osc.stop();
                ac.close();
            }, ok ? 110 : 170);
        } catch (error) {
            console.warn('Fallback beep gagal:', error);
        }
    };

    const beep = (ok) => {
        initAudio();
        if (ok && successAudio) {
            successAudio.currentTime = 0;
            successAudio.play().catch(() => fallbackBeep(ok));
            return;
        }
        fallbackBeep(ok);
    };

    const setStatus = (type, text) => {
        statusBox.className = `scan-status ${type}`;
        statusBox.textContent = text;
    };

    const setMeetingStatus = (type, text) => {
        if (!meetingStatus) return;
        meetingStatus.className = `meeting-status ${type}`;
        meetingStatus.textContent = text;
    };

    const setGeoStatus = (type, text) => {
        if (!geoStatus) return;
        geoStatus.className = `meeting-status ${type}`;
        geoStatus.textContent = text;
    };

    const setCameraState = (active, text) => {
        if (cameraState) {
            cameraState.textContent = text;
        }
        if (cameraDot) {
            cameraDot.classList.toggle('active', active);
        }
    };

    const setLoading = (active, text = 'Mendeteksi QR...') => {
        if (!loadingBadge || !loadingText) return;
        loadingText.textContent = text;
        loadingBadge.classList.toggle('active', active);
    };

    const centerTracker = () => {
        tracker.style.left = '50%';
        tracker.style.top = '50%';
        tracker.style.width = '';
        tracker.style.height = '';
        tracker.style.transform = 'translate(-50%, -50%)';
        tracker.classList.remove('detected');
        tracker.classList.add('idle');
    };

    const setTrackerBox = (box, sourceWidth, sourceHeight) => {
        const frameW = cameraFrame.clientWidth || 1;
        const frameH = cameraFrame.clientHeight || 1;
        if (sourceWidth <= 0 || sourceHeight <= 0) {
            centerTracker();
            return;
        }

        const scaleX = frameW / sourceWidth;
        const scaleY = frameH / sourceHeight;
        const minSize = Math.max(72, Math.min(frameW, frameH) * 0.18);

        const width = Math.max(minSize, box.w * scaleX);
        const height = Math.max(minSize, box.h * scaleY);
        const left = Math.max(0, Math.min(frameW - width, box.x * scaleX));
        const top = Math.max(0, Math.min(frameH - height, box.y * scaleY));

        tracker.style.left = `${left}px`;
        tracker.style.top = `${top}px`;
        tracker.style.width = `${width}px`;
        tracker.style.height = `${height}px`;
        tracker.style.transform = 'translate(0, 0)';
        tracker.classList.remove('idle');
        tracker.classList.add('detected');
    };

    const flashTracker = (type) => {
        if (trackerFlashTimer) clearTimeout(trackerFlashTimer);
        tracker.classList.remove('flash-success', 'flash-error');
        tracker.classList.add(type === 'success' ? 'flash-success' : 'flash-error');
        trackerFlashTimer = setTimeout(() => {
            tracker.classList.remove('flash-success', 'flash-error');
        }, 260);
    };

    const addLog = (text, type = 'neutral') => {
        if (!scanLog) return;
        const item = document.createElement('li');
        item.className = type;
        item.textContent = `${new Date().toLocaleTimeString()} - ${text}`;
        scanLog.prepend(item);
        while (scanLog.children.length > 20) {
            scanLog.removeChild(scanLog.lastChild);
        }
    };

    const formatScanTime = (rawTime) => {
        if (!rawTime) return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        const normalized = String(rawTime).replace(' ', 'T');
        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) {
            return String(rawTime).slice(11, 16) || String(rawTime);
        }
        return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    };

    const closePopup = () => {
        if (popupTimer) {
            clearTimeout(popupTimer);
            popupTimer = null;
        }
        if (popupHost) {
            popupHost.innerHTML = '';
        }
    };

    const showPopup = (type, title, lines = []) => {
        if (!popupHost) return;
        closePopup();

        const iconClass = type === 'success'
            ? 'fa-check'
            : type === 'warning'
                ? 'fa-triangle-exclamation'
                : 'fa-xmark';

        const popup = document.createElement('div');
        popup.className = `scan-popup ${type}`;
        popup.innerHTML = `
            <div class="scan-popup-head">
                <div class="scan-popup-title">
                    <i class="fa-solid ${iconClass}"></i>
                    <span>${title}</span>
                </div>
                <button class="scan-popup-close" type="button" aria-label="Tutup popup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="scan-popup-body">
                ${lines.map((line) => `<p>${line}</p>`).join('')}
            </div>
        `;

        popup.querySelector('.scan-popup-close')?.addEventListener('click', closePopup);
        popupHost.appendChild(popup);
        popupTimer = window.setTimeout(closePopup, 2600);
    };

    const showDesktopStatusPopup = (type, title, lines = []) => {
        if (isMobile) return;
        showPopup(type, title, lines);
    };

    const stopStream = () => {
        if (!stream) return;
        stream.getTracks().forEach((track) => track.stop());
        stream = null;
    };

    const getPreferredFacing = () => (isMobile ? 'environment' : 'user');

    const listCameras = async () => {
        if (!navigator.mediaDevices?.enumerateDevices) return [];
        const devices = await navigator.mediaDevices.enumerateDevices();
        return devices.filter((device) => device.kind === 'videoinput');
    };

    const labelCamera = (cam, index) => {
        const label = (cam.label || '').toLowerCase();
        if (!cam.label) {
            return index === 0 ? 'Kamera Depan' : 'Kamera Belakang';
        }
        if (label.includes('front')) return 'Kamera Depan';
        if (label.includes('back') || label.includes('rear') || label.includes('environment')) return 'Kamera Belakang';
        return cam.label;
    };

    const renderCameraOptions = async () => {
        if (!cameraSelect) return;

        const cameras = await listCameras();
        cameraSelect.innerHTML = '';

        if (cameras.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'Kamera tidak ditemukan';
            cameraSelect.appendChild(option);
            return;
        }

        cameras.forEach((cam, index) => {
            const option = document.createElement('option');
            option.value = cam.deviceId;
            option.textContent = labelCamera(cam, index);
            cameraSelect.appendChild(option);
        });

        const preferred = cameras.find((cam) => {
            const label = (cam.label || '').toLowerCase();
            return isMobile
                ? label.includes('back') || label.includes('rear') || label.includes('environment')
                : false;
        });

        selectedDeviceId = preferred?.deviceId || selectedDeviceId || cameras[0].deviceId;
        cameraSelect.value = selectedDeviceId;
    };

    const setButtonsState = (cameraActive) => {
        startBtn?.toggleAttribute('disabled', cameraActive);
        stopBtn?.toggleAttribute('disabled', !cameraActive);
    };

    const toRad = (value) => (value * Math.PI) / 180;
    const haversineMeter = (lat1, lon1, lat2, lon2) => {
        const R = 6371000;
        const dLat = toRad(lat2 - lat1);
        const dLon = toRad(lon2 - lon1);
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2)
            + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2))
            * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return R * c;
    };

    const setGeoPermissionState = (allowed, reason) => {
        geoAllowed = allowed;
        geoReason = reason || '';
        if (!allowed) {
            if (!running) startBtn?.setAttribute('disabled', 'disabled');
            setStatus('warning', reason || 'Lokasi tidak memenuhi syarat geofence.');
            showPopup('warning', 'Diluar Area Scan', [reason || 'Lokasi kamu berada di luar radius geofence.']);
        } else {
            if (!running) startBtn?.removeAttribute('disabled');
        }
    };

    const validateGeofence = async () => {
        setGeoStatus('inactive', 'Memeriksa geofence...');
        try {
            const geoRes = await fetch(geofenceUrl, { cache: 'no-store' });
            const geoData = await geoRes.json();
            if (!geoData?.ok) {
                setGeoStatus('warning', 'Geofence tidak tersedia. Scan diizinkan.');
                setGeoPermissionState(true, '');
                return;
            }
            if (!geoData.configured) {
                setGeoStatus('warning', 'Lokasi geofence belum diset admin. Scan diizinkan.');
                setGeoPermissionState(true, '');
                return;
            }

            geofenceConfig = {
                lat: Number(geoData.lat),
                lng: Number(geoData.lng),
                radius: Number(geoData.radius) || 600
            };

            if (!navigator.geolocation) {
                setGeoStatus('error', 'Browser tidak mendukung geolocation.');
                setGeoPermissionState(false, 'Browser tidak mendukung geolocation.');
                return;
            }

            navigator.geolocation.getCurrentPosition((pos) => {
                const userLat = Number(pos.coords.latitude);
                const userLng = Number(pos.coords.longitude);
                const distance = haversineMeter(userLat, userLng, geofenceConfig.lat, geofenceConfig.lng);
                currentDistance = distance;
                const radius = geofenceConfig.radius;
                if (distance > radius) {
                    const text = `Diluar area (${Math.round(distance)} m dari titik admin, radius ${radius} m).`;
                    setGeoStatus('error', text);
                    setGeoPermissionState(false, text);
                    return;
                }
                const text = `Dalam area (${Math.round(distance)} m / radius ${radius} m).`;
                setGeoStatus('active', text);
                setGeoPermissionState(true, '');
            }, (error) => {
                let reason = 'Gagal mendapatkan lokasi.';
                if (error.code === 1) reason = 'Izinkan lokasi untuk scan.';
                if (error.code === 2) reason = 'Lokasi tidak tersedia. Aktifkan GPS.';
                if (error.code === 3) reason = 'Timeout GPS. Coba lagi.';
                setGeoStatus('error', reason);
                setGeoPermissionState(false, reason);
            }, {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 0
            });
        } catch (error) {
            setGeoStatus('warning', 'Gagal memuat pengaturan geofence. Scan diizinkan.');
            setGeoPermissionState(true, '');
        }
    };

    const startCamera = async () => {
        if (!geoAllowed) {
            setStatus('warning', geoReason || 'Scan diblokir: lokasi di luar area.');
            setGeoStatus('error', geoReason || 'Lokasi di luar area scan.');
            showPopup('warning', 'Diluar Area', [geoReason || 'Lokasi kamu di luar area yang diizinkan.']);
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            setStatus('error', 'Browser tidak mendukung akses kamera.');
            setCameraState(false, 'Kamera tidak didukung');
            showPopup('error', 'Kamera Tidak Didukung', ['Browser ini belum mendukung akses kamera.']);
            return;
        }

        stopStream();
        running = false;
        setButtonsState(false);
        setStatus('neutral', 'Membuka kamera...');
        setCameraState(false, 'Loading kamera...');
        centerTracker();
        setLoading(true, 'Mendeteksi QR...');

        try {
            const constraints = selectedDeviceId
                ? {
                    video: {
                        deviceId: { exact: selectedDeviceId },
                        width: { ideal: 1280 },
                        height: { ideal: 720 }
                    },
                    audio: false
                }
                : {
                    video: {
                        facingMode: { ideal: getPreferredFacing() },
                        width: { ideal: 1280 },
                        height: { ideal: 720 }
                    },
                    audio: false
                };

            stream = await navigator.mediaDevices.getUserMedia(constraints);
            video.srcObject = stream;
            await video.play();
            running = true;
            setButtonsState(true);
            setStatus('neutral', 'Kamera aktif. Arahkan QR/barcode ke kamera.');
            setCameraState(true, 'Kamera aktif');
            addLog('Scanner dimulai');
            showDesktopStatusPopup('success', 'Scanner Aktif', ['Kamera berhasil dibuka. Arahkan QR/barcode ke kamera.']);
            await renderCameraOptions();
            requestAnimationFrame(scanLoop);
        } catch (error) {
            setButtonsState(false);
            setStatus('error', 'Kamera tidak bisa diakses. Gunakan input manual jika admin login.');
            setCameraState(false, 'Kamera nonaktif');
            addLog('Akses kamera gagal', 'error');
            showPopup('error', 'Kamera Gagal Dibuka', ['Izin kamera ditolak atau perangkat sedang dipakai aplikasi lain.']);
            setLoading(false);
            flashTracker('error');
        }
    };

    const stopCamera = () => {
        running = false;
        stopStream();
        setButtonsState(false);
        setStatus('neutral', 'Scanner dihentikan.');
        setCameraState(false, 'Kamera nonaktif');
        addLog('Scanner dihentikan');
        setLoading(false);
        centerTracker();
        showDesktopStatusPopup('warning', 'Scanner Dihentikan', ['Kamera scan telah dimatikan.']);
    };

    const normalizeFailure = (data) => {
        const message = String(data.message || 'Scan gagal');
        const lower = message.toLowerCase();

        if (lower.includes('sudah absen')) {
            return {
                type: 'warning',
                title: 'Sudah Absen Hari Ini',
                statusText: `Sudah absen: ${data.nama || ''}`.trim(),
                lines: data.nama ? [`Nama: ${data.nama}`] : ['Peserta ini sudah tercatat hadir.']
            };
        }

        if (lower.includes('tidak terdaftar') || lower.includes('tidak dikenal')) {
            return {
                type: 'error',
                title: 'QR Tidak Terdaftar',
                statusText: 'Barcode tidak dikenal.',
                lines: ['Kode QR/barcode belum terdaftar di database.']
            };
        }

        return {
            type: lower.includes('aktif') ? 'warning' : 'error',
            title: lower.includes('aktif') ? 'Scan Belum Tersedia' : 'Scan Gagal',
            statusText: message,
            lines: [message]
        };
    };

    const submitCode = async (code, mode = 'camera') => {
        if (!code || lock) return;
        if (!geoAllowed) {
            setStatus('warning', geoReason || 'Scan diblokir: lokasi di luar area.');
            showPopup('warning', 'Diluar Area', [geoReason || 'Lokasi kamu di luar area yang diizinkan.']);
            return;
        }
        lock = true;
        setLoading(true, 'Memproses absensi...');

        try {
            const response = await fetch(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    kode: code,
                    scan_type: scanType?.value || 'auto',
                    mode
                })
            });

            const data = await response.json();

            if (data.ok) {
                const kelasDisplay = data.kelas || '-';
                const jabatanDisplay = data.jabatan || data.tipe || '-';
                setStatus('success', `${data.message}: ${data.nama} (${kelasDisplay})`);
                addLog(`SUKSES ${jabatanDisplay} - ${data.nama}`, 'success');
                showPopup('success', 'Absensi Berhasil', [
                    `Nama: ${data.nama}`,
                    `Kelas: ${kelasDisplay}`,
                    `Jabatan: ${jabatanDisplay}`,
                    `Jam: ${formatScanTime(data.waktu_scan)}`
                ]);
                flashTracker('success');
                beep(true);
                lastCode = code;
                return;
            }

            const failure = normalizeFailure(data);
            setStatus(failure.type === 'warning' ? 'warning' : 'error', failure.statusText);
            addLog(`GAGAL - ${data.message || 'Unknown error'}`, failure.type);
            showPopup(failure.type, failure.title, failure.lines);
            flashTracker('error');
            beep(false);
        } catch (error) {
            setStatus('error', 'Koneksi API gagal.');
            addLog('GAGAL - koneksi API', 'error');
            showPopup('error', 'Koneksi API Gagal', ['Periksa server PHP atau koneksi jaringan scanner.']);
            flashTracker('error');
            beep(false);
        } finally {
            setLoading(false);
            setTimeout(() => {
                lock = false;
                if (running) setLoading(true, 'Mendeteksi QR...');
            }, 700);
        }
    };

    const boxFromPoints = (points) => {
        if (!points || points.length === 0) return null;
        const xs = points.map((p) => Number(p.x));
        const ys = points.map((p) => Number(p.y));
        const minX = Math.min(...xs);
        const minY = Math.min(...ys);
        const maxX = Math.max(...xs);
        const maxY = Math.max(...ys);
        if (!Number.isFinite(minX) || !Number.isFinite(minY) || !Number.isFinite(maxX) || !Number.isFinite(maxY)) {
            return null;
        }
        return {
            x: minX,
            y: minY,
            w: Math.max(8, maxX - minX),
            h: Math.max(8, maxY - minY)
        };
    };

    const scanByDetector = async () => {
        if (!detector) return null;
        try {
            const found = await detector.detect(canvas);
            if (!found[0]?.rawValue) return null;
            return {
                code: String(found[0].rawValue).trim(),
                box: boxFromPoints(found[0].cornerPoints || [])
            };
        } catch {
            return null;
        }
    };

    const extractJsQr = (result) => {
        if (!result?.data) return null;
        const location = result.location || {};
        const points = [
            location.topLeftCorner,
            location.topRightCorner,
            location.bottomRightCorner,
            location.bottomLeftCorner
        ].filter(Boolean);
        return {
            code: String(result.data).trim(),
            box: boxFromPoints(points)
        };
    };

    const maintainTrackerFallback = () => {
        if (trackerLostTimer) clearTimeout(trackerLostTimer);
        trackerLostTimer = setTimeout(() => {
            if (!lock) centerTracker();
        }, 520);
    };

    const scanLoop = async () => {
        if (!running) return;
        if (frameBusy) {
            requestAnimationFrame(scanLoop);
            return;
        }

        frameBusy = true;
        try {
            if (video.readyState === video.HAVE_ENOUGH_DATA) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                let detected = await scanByDetector();
                if (!detected) {
                    const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    const jsqrResult = window.jsQR
                        ? window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })
                        : null;
                    detected = extractJsQr(jsqrResult);
                }

                if (detected?.box) {
                    setTrackerBox(detected.box, canvas.width, canvas.height);
                } else {
                    maintainTrackerFallback();
                }

                if (detected?.code && detected.code !== lastCode) {
                    submitCode(detected.code, 'camera');
                }
            }
        } finally {
            frameBusy = false;
            requestAnimationFrame(scanLoop);
        }
    };

    const pollMeetingStatus = async () => {
        if (!statusUrl) return;

        setMeetingStatus('inactive', 'Memuat status scan...');

        const updateStatus = async () => {
            try {
                const response = await fetch(statusUrl, { cache: 'no-store' });
                const data = await response.json();

                if (data.active) {
                    setMeetingStatus('active', data.message || 'Scan aktif');
                    if (!running && geoAllowed) startBtn?.removeAttribute('disabled');
                    if (lastMeetingStatus !== 'active') {
                        showDesktopStatusPopup('success', 'Status Scan Aktif', [data.message || 'Pertemuan sedang aktif untuk scan.']);
                        lastMeetingStatus = 'active';
                    }
                    return;
                }

                setMeetingStatus('inactive', data.message || 'Diluar jadwal scan');
                if (!running) startBtn?.setAttribute('disabled', 'disabled');
                setStatus('warning', data.message || 'Diluar jadwal scan');
                const statusKey = String(data.status || 'inactive');
                if (lastMeetingStatus !== statusKey) {
                    const popupType = statusKey === 'libur' ? 'warning' : 'error';
                    const popupTitle = statusKey === 'libur' ? 'Status Libur' : 'Status Scan Nonaktif';
                    showDesktopStatusPopup(popupType, popupTitle, [data.message || 'Diluar jadwal scan.']);
                    lastMeetingStatus = statusKey;
                }
            } catch (error) {
                setMeetingStatus('error', 'Gagal memeriksa status pertemuan.');
            }
        };

        await updateStatus();
        statusPollInterval = window.setInterval(updateStatus, 30000);
    };

    startBtn?.addEventListener('click', startCamera);
    stopBtn?.addEventListener('click', stopCamera);

    cameraSelect?.addEventListener('change', async (event) => {
        selectedDeviceId = event.target.value;
        if (running) {
            await startCamera();
        }
    });

    mirrorBtn?.addEventListener('click', () => {
        video.classList.toggle('is-mirrored');
        addLog(video.classList.contains('is-mirrored') ? 'Mirror ON' : 'Mirror OFF');
    });

    switchCameraBtn?.addEventListener('click', async () => {
        if (!cameraSelect || cameraSelect.options.length <= 1) {
            addLog('Hanya 1 kamera tersedia', 'warning');
            return;
        }
        const nextIndex = (cameraSelect.selectedIndex + 1) % cameraSelect.options.length;
        cameraSelect.selectedIndex = nextIndex;
        cameraSelect.dispatchEvent(new Event('change'));
    });

    manualSubmit?.addEventListener('click', () => {
        if (!manualAllowed || !manualCode) return;
        const code = manualCode.value.trim();
        manualCode.value = '';
        submitCode(code, 'manual');
    });

    manualCode?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        manualSubmit?.click();
    });

    window.addEventListener('beforeunload', () => {
        stopStream();
        if (statusPollInterval) clearInterval(statusPollInterval);
        if (trackerFlashTimer) clearTimeout(trackerFlashTimer);
        if (trackerLostTimer) clearTimeout(trackerLostTimer);
    });

    setButtonsState(false);
    centerTracker();
    setLoading(false);
    validateGeofence();
    renderCameraOptions().then(() => {
        setStatus('neutral', 'Tekan "Mulai Scan" untuk mengaktifkan kamera.');
    });
    pollMeetingStatus();
})();
