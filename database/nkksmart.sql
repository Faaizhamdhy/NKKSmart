CREATE DATABASE IF NOT EXISTS nkksmart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nkksmart;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS absensi;
DROP TABLE IF EXISTS barcode;
DROP TABLE IF EXISTS pertemuan;
DROP TABLE IF EXISTS anggota;
DROP TABLE IF EXISTS pengurus;
DROP TABLE IF EXISTS admin;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE admin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    last_login DATETIME NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE anggota (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_qr VARCHAR(90) NULL,
    nama VARCHAR(120) NOT NULL,
    nama_lengkap VARCHAR(120) NOT NULL,
    kelas ENUM('X','XI','XII') NOT NULL DEFAULT 'X',
    jurusan VARCHAR(80) NOT NULL,
    nis VARCHAR(30) NULL UNIQUE,
    jenis_kelamin ENUM('L','P') NULL,
    jabatan ENUM('Anggota','Pengurus') NOT NULL DEFAULT 'Anggota',
    status ENUM('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pengurus (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(120) NOT NULL,
    kelas VARCHAR(80) NOT NULL,
    tingkat_kelas ENUM('X','XI') NOT NULL,
    nis VARCHAR(30) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pertemuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_pertemuan VARCHAR(120) NOT NULL,
    pertemuan_ke INT NOT NULL,
    tanggal DATE NOT NULL,
    jam_mulai_scan TIME NOT NULL,
    jam_akhir_scan TIME NOT NULL,
    manual_active TINYINT(1) NOT NULL DEFAULT 0,
    keterangan VARCHAR(255) NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE barcode (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_unik VARCHAR(90) NOT NULL UNIQUE,
    qr_value VARCHAR(255) NOT NULL UNIQUE,
    anggota_id INT NULL UNIQUE,
    pengurus_id INT NULL UNIQUE,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_barcode_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id) ON DELETE CASCADE,
    CONSTRAINT fk_barcode_pengurus FOREIGN KEY (pengurus_id) REFERENCES pengurus(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE absensi (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    pertemuan_id INT NOT NULL,
    anggota_id INT NULL,
    pengurus_id INT NULL,
    barcode_id INT NOT NULL,
    status ENUM('hadir') NOT NULL DEFAULT 'hadir',
    scan_time DATETIME NOT NULL,
    waktu_scan DATETIME NULL,
    CONSTRAINT fk_absensi_pertemuan FOREIGN KEY (pertemuan_id) REFERENCES pertemuan(id) ON DELETE CASCADE,
    CONSTRAINT fk_absensi_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id) ON DELETE CASCADE,
    CONSTRAINT fk_absensi_pengurus FOREIGN KEY (pengurus_id) REFERENCES pengurus(id) ON DELETE CASCADE,
    CONSTRAINT fk_absensi_barcode FOREIGN KEY (barcode_id) REFERENCES barcode(id) ON DELETE CASCADE,
    UNIQUE KEY uq_absensi_anggota (pertemuan_id, anggota_id),
    UNIQUE KEY uq_absensi_pengurus (pertemuan_id, pengurus_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO admin (username, password, full_name, created_at) VALUES
('admin', 'admin123', 'Administrator NKK', NOW());

INSERT INTO pengurus (nama_lengkap, kelas, tingkat_kelas, nis, created_at) VALUES
('Arti Sugiarti', 'X PSPT 1', 'X', '12528038', NOW()),
('Isma Maulidah', 'X PSPT 1', 'X', '12528052', NOW()),
('Fardan Haidar Falah', 'X TJKT 2', 'X', '12527950', NOW()),
('Fauzy Herdiansyah', 'X TJKT 1', 'X', '12527911', NOW()),
('M. Alzena Kunum Bungai', 'X TJKT 2', 'X', '12527957', NOW()),
('Muhamad Fahri Mudzakir', 'X TJKT 2', 'X', '12527964', NOW()),
('Sansan Maulana', 'X TJKT 1', 'X', '12527932', NOW()),
('Wily Dwi Putra', 'X TJKT 1', 'X', '12527940', NOW()),
('Faaiz Hamdhy', 'X PPLG', 'X', '12527995', NOW()),
('Murobi Jidan', 'X PPLG', 'X', '12528008', NOW()),
('Rendy Ramdhani', 'X PPLG', 'X', '12528016', NOW()),
('Wahdan Maulana', 'X PPLG', 'X', '12528025', NOW()),
('Ferdi Setiyadi', 'X MT', 'X', '12527344', NOW()),
('Gani Nur Ali', 'X MT', 'X', '12527345', NOW()),
('Fitria Ramadani', 'X AV 1', 'X', '12527273', NOW()),
('Muhammad Alhafizi', 'X AV 2', 'X', '12527309', NOW()),
('Muhammad Daffa R', 'X AV 2', 'X', '12527312', NOW()),
('Muhammad Fdl', 'X AV 2', 'X', '12527304', NOW()),
('Muhammad Ihsan', 'X AV 2', 'X', '12527313', NOW()),
('Muhammad Luthfi', 'X AV 1', 'X', '12527281', NOW()),
('Mia Putri Angraeni', 'X TITL 4', 'X', '12527522', NOW()),
('Muhamad Farhan Nurdiansah', 'X TITL 3', 'X', '12527481', NOW()),
('Naufal Najdi Kusmawan', 'X TITL 3', 'X', '12527490', NOW()),
('Rathif Shidqii Permana', 'X TITL 1', 'X', '12527406', NOW()),
('Ahmad Fauzan', 'X TPM 4', 'X', '12527686', NOW()),
('Nizar Saputra', 'X TPM 4', 'X', '12527713', NOW()),
('Aufa Rizal Rais', 'X OT 4', 'X', '12527860', NOW()),
('Azzahra Dyara Putri', 'X DPIB 2', 'X', '12527125', NOW()),
('Ravi Julian Permana', 'X DPIB 1', 'X', '12527104', NOW());

INSERT INTO barcode (kode_unik, qr_value, anggota_id, pengurus_id, created_at)
SELECT
    CONCAT('NKKP-', LPAD(id, 4, '0')) AS kode_unik,
    CONCAT('NKKSMART|PENGURUS|NKKP-', LPAD(id, 4, '0')) AS qr_value,
    NULL,
    id,
    NOW()
FROM pengurus;

INSERT INTO pertemuan (nama_pertemuan, pertemuan_ke, tanggal, jam_mulai_scan, jam_akhir_scan, keterangan, created_at)
VALUES ('Pertemuan 1', 1, CURDATE(), '15:00:00', '15:30:00', 'Pertemuan awal semester', NOW());
