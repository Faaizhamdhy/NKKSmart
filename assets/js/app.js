(() => {
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');
    let storedTheme = 'light';
    try {
        storedTheme = localStorage.getItem('nkk-theme') || 'light';
    } catch (e) {
        storedTheme = 'light';
    }
    root.setAttribute('data-theme', storedTheme);

    if (toggle) {
        toggle.addEventListener('click', () => {
            const current = root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try {
                localStorage.setItem('nkk-theme', next);
            } catch (e) {
                // noop: keep UI working even when storage is blocked
            }
        });
    }

    const toast = document.querySelector('.toast');
    if (toast) {
        setTimeout(() => toast.remove(), 3500);
    }

    const hamburgerBtn = document.getElementById('hamburgerBtn');
    const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
    const sidebar = document.querySelector('.sidebar');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    const closeSidebar = () => {
        sidebar?.classList.remove('is-open');
        sidebarBackdrop?.classList.remove('is-open');
        document.body.classList.remove('sidebar-open');
    };
    const openSidebar = () => {
        sidebar?.classList.add('is-open');
        sidebarBackdrop?.classList.add('is-open');
        document.body.classList.add('sidebar-open');
    };

    const toggleSidebar = (ev) => {
        if (ev) {
            ev.preventDefault();
            ev.stopPropagation();
        }
        if (!sidebar) return;
        const open = sidebar.classList.contains('is-open');
        if (open) closeSidebar();
        else openSidebar();
    };

    hamburgerBtn?.addEventListener('click', toggleSidebar);
    hamburgerBtn?.addEventListener('touchend', toggleSidebar, { passive: false });

    window.nkkToggleSidebar = toggleSidebar;
    window.nkkCloseSidebar = closeSidebar;

    sidebarBackdrop?.addEventListener('click', closeSidebar);
    sidebarCloseBtn?.addEventListener('click', closeSidebar);
    sidebarCloseBtn?.addEventListener('touchend', (ev) => {
        ev.preventDefault();
        closeSidebar();
    }, { passive: false });
    sidebar?.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', closeSidebar);
    });

    // Swipe-to-close sidebar gesture
    if (sidebar) {
        let touchStartX = 0;
        let touchStartY = 0;
        let swiping = false;
        sidebar.addEventListener('touchstart', (ev) => {
            touchStartX = ev.touches[0].clientX;
            touchStartY = ev.touches[0].clientY;
            swiping = true;
        }, { passive: true });
        sidebar.addEventListener('touchmove', (ev) => {
            if (!swiping) return;
            const dx = ev.touches[0].clientX - touchStartX;
            const dy = Math.abs(ev.touches[0].clientY - touchStartY);
            if (dy > Math.abs(dx)) { swiping = false; return; }
            if (dx < -60) {
                swiping = false;
                closeSidebar();
            }
        }, { passive: true });
        sidebar.addEventListener('touchend', () => { swiping = false; }, { passive: true });
    }

    // Escape key closes sidebar
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && sidebar?.classList.contains('is-open')) {
            closeSidebar();
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 768) {
            closeSidebar();
        }
    });

    // Add scroll shadow indicators to table wraps
    document.querySelectorAll('.table-wrap, .rekap-table-wrap').forEach((wrap) => {
        const updateShadow = () => {
            const sl = wrap.scrollLeft;
            const maxScroll = wrap.scrollWidth - wrap.clientWidth;
            wrap.classList.toggle('scroll-left', sl > 4);
            wrap.classList.toggle('scroll-right', sl < maxScroll - 4);
        };
        wrap.addEventListener('scroll', updateShadow, { passive: true });
        updateShadow();
        // Re-check after content loads
        setTimeout(updateShadow, 200);
    });

    const chartCanvas = document.getElementById('attendanceChart');
    if (chartCanvas) {
        const labels = JSON.parse(chartCanvas.dataset.labels || '[]');
        const values = JSON.parse(chartCanvas.dataset.values || '[]');
        const ctx = chartCanvas.getContext('2d');
        const width = chartCanvas.width = chartCanvas.clientWidth * window.devicePixelRatio;
        const height = chartCanvas.height = chartCanvas.clientHeight * window.devicePixelRatio;
        ctx.scale(window.devicePixelRatio, window.devicePixelRatio);

        const pad = 28;
        const w = width / window.devicePixelRatio;
        const h = height / window.devicePixelRatio;
        const max = Math.max(...values, 1);
        const stepX = (w - (pad * 2)) / Math.max(values.length - 1, 1);

        ctx.clearRect(0, 0, w, h);
        ctx.strokeStyle = '#d6d9e2';
        ctx.beginPath();
        ctx.moveTo(pad, h - pad);
        ctx.lineTo(w - pad, h - pad);
        ctx.stroke();

        ctx.beginPath();
        values.forEach((v, i) => {
            const x = pad + i * stepX;
            const y = h - pad - ((h - (pad * 2)) * (v / max));
            if (i === 0) ctx.moveTo(x, y);
            else ctx.lineTo(x, y);
        });
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#c8102e';
        ctx.stroke();

        values.forEach((v, i) => {
            const x = pad + i * stepX;
            const y = h - pad - ((h - (pad * 2)) * (v / max));
            ctx.fillStyle = '#c8102e';
            ctx.beginPath();
            ctx.arc(x, y, 3.5, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = '#50515c';
            ctx.font = '11px Lexend';
            ctx.fillText(String(v), x - 4, y - 8);
        });
    }
})();
