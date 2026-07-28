USE nkksmart;

ALTER TABLE anggota ADD COLUMN kode_qr VARCHAR(90) NULL AFTER id;
ALTER TABLE anggota ADD COLUMN nama VARCHAR(120) NULL AFTER kode_qr;
ALTER TABLE anggota ADD COLUMN jurusan VARCHAR(80) NOT NULL DEFAULT '-' AFTER kelas;
ALTER TABLE anggota ADD COLUMN jenis_kelamin ENUM('L','P') NULL AFTER nis;
ALTER TABLE anggota ADD COLUMN jabatan ENUM('Anggota','Pengurus') NOT NULL DEFAULT 'Anggota' AFTER jenis_kelamin;
ALTER TABLE anggota ADD COLUMN status ENUM('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif' AFTER jabatan;
ALTER TABLE anggota ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
ALTER TABLE anggota ADD COLUMN updated_at DATETIME NULL AFTER created_at;
ALTER TABLE anggota MODIFY nis VARCHAR(30) NULL;
SET @drop_tingkat_kelas := (
    SELECT IF(
        EXISTS(
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'anggota'
              AND COLUMN_NAME = 'tingkat_kelas'
        ),
        'ALTER TABLE anggota DROP COLUMN tingkat_kelas',
        'SELECT 1'
    )
);
PREPARE stmt_drop_tingkat_kelas FROM @drop_tingkat_kelas;
EXECUTE stmt_drop_tingkat_kelas;
DEALLOCATE PREPARE stmt_drop_tingkat_kelas;

ALTER TABLE absensi ADD COLUMN waktu_scan DATETIME NULL AFTER scan_time;
UPDATE absensi SET waktu_scan = scan_time WHERE waktu_scan IS NULL;

ALTER TABLE pertemuan ADD COLUMN manual_active TINYINT(1) NOT NULL DEFAULT 0 AFTER jam_akhir_scan;
