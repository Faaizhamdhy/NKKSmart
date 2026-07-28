<!-- ini adalah md untuk menandai file apa saja yg diubah , agar ketika di upload ke cpanel tidak perlu mengupload semua nya hanya file yg berubah saja     -->

### 28 Juli 2026
- `config/helpers.php`: Memperbaiki bug kelas anggota yang kembali ke Kelas X saat halaman di-refresh. (Menambahkan try-catch pada fungsi `ensure_nkk_schema()` dan me-rename tabel `pengurus` menjadi `pengurus_migrated_backup` agar proses migrasi tidak berjalan berulang kali).
- `pages/scan.php`: Menambahkan tombol icon "Ganti Kamera" di sebelah tombol Mirror.
- `assets/js/scan.js`: Menambahkan fungsi event click untuk mengganti (cycle) opsi list kamera aktif saat tombol Ganti Kamera ditekan.