CREATE DATABASE IF NOT EXISTS eastern_integrated_db CHARACTER SET utf8mb4;
USE eastern_integrated_db;
DROP TABLE IF EXISTS penugasan, blocked_dates, events, users, admins;
CREATE TABLE admins(id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) UNIQUE, password VARCHAR(100), nama_lengkap VARCHAR(100));
CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100), no_hp VARCHAR(20) UNIQUE, pin VARCHAR(20), divisi_utama VARCHAR(200) DEFAULT '', foto_profil LONGTEXT NULL, onboarding_selesai TINYINT(1) DEFAULT 0, ukuran_kaos VARCHAR(5) DEFAULT 'L', bank_ewallet VARCHAR(50) DEFAULT '', no_rekening VARCHAR(50) DEFAULT '', status_aktif ENUM('tersedia','sibuk') DEFAULT 'tersedia', terakhir_validasi DATETIME NULL, email VARCHAR(120) NULL, cv_berkas LONGTEXT NULL, cv_nama VARCHAR(150) NULL, status_akun ENUM('pending','aktif','ditolak') NOT NULL DEFAULT 'aktif', alasan_akun VARCHAR(255) NULL, dibuat_pada DATETIME NULL);
CREATE TABLE blocked_dates(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, tanggal_blokir INT, bulan_tahun VARCHAR(7), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);
CREATE TABLE events(id INT AUTO_INCREMENT PRIMARY KEY, nama_event VARCHAR(150), tanggal_event VARCHAR(50), tanggal_angka INT, jam_kerja VARCHAR(50), lokasi VARCHAR(150), dresscode VARCHAR(100), pic_lapangan VARCHAR(100), divisi_dibutuhkan VARCHAR(100), kuota INT, honor_angka INT, honor_teks VARCHAR(40));
CREATE TABLE penugasan(id INT AUTO_INCREMENT PRIMARY KEY, event_id INT, user_id INT, status ENUM('pending','diterima','ditolak') DEFAULT 'pending', alasan_tolak VARCHAR(255) NULL, checkin_gps TINYINT(1) DEFAULT 0, waktu_checkin DATETIME NULL, status_honor ENUM('Proses','Lunas') DEFAULT 'Proses', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);
INSERT INTO admins(username,password,nama_lengkap) VALUES('admin','eastern2026','Owner Eastern Integrated');
INSERT INTO users(nama,no_hp,pin,divisi_utama,onboarding_selesai,ukuran_kaos,bank_ewallet,no_rekening,terakhir_validasi) VALUES
('Andi Pratama','081244908821','1234','Production, Liaison Officer',0,'L','BRI','3419-01-029384-53-1',NOW()),
('Rizky Hidayat','081355667788','1234','Production, Floor',1,'M','BCA','7720-445-566',NOW()),
('Siti Rahmawati','085299887766','1234','Liaison Officer, Help Desk & Ticketing',1,'S','DANA','085299887766',NOW());
INSERT INTO blocked_dates(user_id,tanggal_blokir,bulan_tahun) VALUES(1,18,'2026-12'),(1,25,'2026-12');
INSERT INTO events(nama_event,tanggal_event,tanggal_angka,jam_kerja,lokasi,dresscode,pic_lapangan,divisi_dibutuhkan,kuota,honor_angka,honor_teks) VALUES
('Gathering Kampus','2026-12-05',5,'08.00 - 16.00 WITA','Auditorium Kampus, Makassar','Kaos Eastern + Celana Hitam','Kak Dewi (0812-0000-111)','Floor',2,150000,'Rp 150.000'),
('Konser Musik Akbar','2026-12-12',12,'14.00 - 23.00 WITA','Lapangan Karebosi, Makassar','Kaos Eastern + Celana Hitam','Pak Daeng (0813-0000-222)','Logistik & Kesekretariatan',2,250000,'Rp 250.000 + Konsumsi');
INSERT INTO penugasan(event_id,user_id,status) VALUES(1,1,'diterima'),(2,1,'pending');
