-- Migrasi AMAN untuk database lama (tidak menghapus data).
-- Tidak wajib: api.php menjalankan ini otomatis. Jalankan manual hanya jika hosting tidak mengizinkan ALTER dari PHP.
USE eastern_integrated_db;
ALTER TABLE users
 ADD COLUMN email VARCHAR(120) NULL, ADD COLUMN cv_berkas LONGTEXT NULL, ADD COLUMN cv_nama VARCHAR(150) NULL,
 ADD COLUMN status_akun ENUM('pending','aktif','ditolak') NOT NULL DEFAULT 'aktif', ADD COLUMN alasan_akun VARCHAR(255) NULL, ADD COLUMN dibuat_pada DATETIME NULL;
