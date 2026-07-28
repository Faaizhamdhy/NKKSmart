<?php
declare(strict_types=1);
?>
<aside class="sidebar">
    <button id="sidebarCloseBtn" class="sidebar-close-btn" type="button" aria-label="Tutup menu"
        onclick="(window.nkkCloseSidebar?window.nkkCloseSidebar():(function(){var s=document.querySelector('.sidebar');var b=document.getElementById('sidebarBackdrop');if(s){s.classList.remove('is-open');}if(b){b.classList.remove('is-open');}document.body.classList.remove('sidebar-open');})())">
        <i class="fa-solid fa-xmark"></i>
    </button>
    <div class="brand">
        <img src="assets/img/nkk.png" alt="Logo NKK" class="brand-logo">
        <div>
            <h2>NKKSmart</h2>
            <small>Bahasa Jepang</small>
        </div>
    </div>
    <nav>
        <a href="index.php?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
        <a href="index.php?page=anggota" class="<?= $page === 'anggota' ? 'active' : '' ?>"><i class="fa-solid fa-users"></i> Data Anggota</a>
        <a href="index.php?page=pengurus" class="<?= $page === 'pengurus' ? 'active' : '' ?>"><i class="fa-solid fa-user-tie"></i> Data Pengurus</a>
        <a href="index.php?page=pertemuan" class="<?= $page === 'pertemuan' ? 'active' : '' ?>"><i class="fa-solid fa-calendar-days"></i> Pertemuan</a>
        <a href="index.php?page=lokasi" class="<?= $page === 'lokasi' ? 'active' : '' ?>"><i class="fa-solid fa-location-dot"></i> Lokasi Geofence</a>
        <a href="index.php?page=scan" class="<?= $page === 'scan' ? 'active' : '' ?>"><i class="fa-solid fa-camera"></i> Scan Absen</a>
        <a href="index.php?page=rekap" class="<?= $page === 'rekap' ? 'active' : '' ?>"><i class="fa-solid fa-table"></i> Rekap</a>
        <a href="index.php?page=rekap_bulanan" class="<?= $page === 'rekap_bulanan' ? 'active' : '' ?>"><i class="fa-solid fa-calendar-check"></i> Rekap Bulanan</a>
        <a href="index.php?page=settings" class="<?= $page === 'settings' ? 'active' : '' ?>"><i class="fa-solid fa-gear"></i> Pengaturan</a>
    </nav>
    <div class="sidebar-footer">
        <p><?= e($admin['full_name'] ?? 'Admin') ?></p>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</aside>
<div id="sidebarBackdrop" class="sidebar-backdrop" aria-hidden="true"></div>
<main class="content">
    <header class="topbar">
        <button id="hamburgerBtn" class="hamburger-btn" type="button" aria-label="Buka menu"
            onclick="(window.nkkToggleSidebar?window.nkkToggleSidebar(event):(function(){var s=document.querySelector('.sidebar');var b=document.getElementById('sidebarBackdrop');if(!s){return;}var o=s.classList.toggle('is-open');if(b){b.classList.toggle('is-open',o);}document.body.classList.toggle('sidebar-open',o);})())">
            <i class="fa-solid fa-bars"></i>
        </button>
        <h1><?= e($allowedPages[$page] ?? 'NKKSmart') ?></h1>
        <button id="themeToggle" class="btn" title="Toggle Dark Mode"><i class="fa-solid fa-circle-half-stroke"></i><span class="theme-toggle-label">&nbsp;Mode</span></button>
    </header>
