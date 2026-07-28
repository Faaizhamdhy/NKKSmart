# NKKSmart - Web Absensi Ekstrakurikuler NKK

Project absensi modern berbasis **PHP + MySQL + HTML + CSS + JavaScript Native** dengan scan **QR/Barcode** untuk anggota dan pengurus.

## Struktur

```
NKKSmart/
├── api/
├── assets/
│   ├── css/
│   ├── js/
│   └── img/
├── config/
├── database/
├── exports/
├── includes/
├── pages/
├── index.php
├── login.php
└── logout.php
```

## Setup XAMPP

1. Copy folder `NKKSmart` ke `htdocs` (atau mount docker `/var/www/html/NKKSmart`).
2. Buat database dari file:
   - `database/nkksmart.sql`
3. Pastikan konfigurasi DB di:
   - `config/db.php`
4. Jalankan:
   - `http://localhost/NKKSmart/login.php`

## Login Default

- Username: `admin`
- Password: `admin123`

Password plaintext ini akan otomatis di-upgrade ke hash saat login pertama.

## Fitur Utama

- Login admin + session protection + logout
- Dashboard statistik + grafik kehadiran
- Data anggota (kelas X/XI), auto-generate kode QR, kartu anggota
- Absensi pengurus + riwayat pengurus
- Manajemen pertemuan dengan jam scan aktif
- Halaman scan fullscreen dengan kamera + input manual + notifikasi + suara
- Validasi absensi: cek pertemuan aktif & anti double scan
- Rekap pertemuan (pivot), filter kelas, cari nama, total & persentase
- Export CSV, Word, Print PDF style
- Bonus:
  - Dark mode
  - Backup database SQL
  - Import anggota via CSV (excel-save-as-csv)
  - Print kartu massal

## Catatan Teknis

- Gunakan HTTPS di produksi agar akses kamera browser lebih stabil.
- Scanner kamera memakai `BarcodeDetector` jika tersedia, fallback ke `jsQR`.
- Untuk offline penuh, Anda bisa mengganti asset CDN (`Google Fonts`, `jsQR`) ke file lokal.

