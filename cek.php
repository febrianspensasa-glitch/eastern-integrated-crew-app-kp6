<?php
header('Content-Type: text/html; charset=utf-8');
$src = @file_get_contents(__DIR__ . '/api.php');
function cfg($k, $src) { return preg_match("/define\('$k','([^']*)'\)/", $src, $m) ? $m[1] : ''; }
$H = cfg('DB_HOST', $src); $N = cfg('DB_NAME', $src); $U = cfg('DB_USER', $src); $P = cfg('DB_PASS', $src);
function row($ok, $t, $d = '') { echo '<p style="font:15px Arial;margin:6px 0;color:' . ($ok ? '#0D7377' : '#E63946') . '"><b>' . ($ok ? 'OK' : 'GAGAL') . '</b> — ' . htmlspecialchars($t) . ($d ? '<br><small style="color:#334155">' . htmlspecialchars($d) . '</small>' : '') . '</p>'; }
echo '<h2 style="font-family:Arial">Cek sistem Eastern Integrated</h2>';
row(true, 'PHP versi ' . PHP_VERSION);
row(extension_loaded('pdo_mysql'), 'Ekstensi pdo_mysql aktif');
try {
  $db = new PDO("mysql:host=$H;dbname=$N;charset=utf8mb4", $U, $P, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  row(true, "Terhubung ke database $N di $H");
} catch (Exception $e) { row(false, 'Koneksi database', $e->getMessage()); exit; }
foreach (['admins','users','blocked_dates','events','penugasan'] as $t) {
  try { $n = $db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); row(true, "Tabel $t ada, isi $n baris"); }
  catch (Exception $e) { row(false, "Tabel $t", $e->getMessage()); }
}
try { $cols = $db->query("SHOW COLUMNS FROM events")->fetchAll(PDO::FETCH_COLUMN); row(true, 'Kolom events', implode(', ', $cols)); } catch (Exception $e) { row(false, 'Kolom events', $e->getMessage()); }
try {
  $db->beginTransaction();
  $db->prepare("INSERT INTO events(nama_event,tanggal_event,tanggal_angka,jam_kerja,lokasi,dresscode,pic_lapangan,divisi_dibutuhkan,kuota,honor_angka,honor_teks) VALUES(?,?,?,?,?,?,?,?,?,?,?)")
     ->execute(['Tes','2026-12-30',30,'08.00','Tes','Tes','Tes','Logistik',2,100000,'Rp 100.000']);
  $id = $db->lastInsertId();
  $c = $db->query("SELECT u.id FROM users u WHERE u.status_aktif='tersedia' AND u.id NOT IN (SELECT user_id FROM penugasan WHERE event_id=$id) AND u.id NOT IN (SELECT user_id FROM blocked_dates WHERE tanggal_blokir=30) LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
  foreach ($c as $uid) $db->exec("INSERT INTO penugasan(event_id,user_id,status) VALUES($id,$uid,'pending')");
  row(true, 'Uji simpan event dan undangan', 'Event uji id ' . $id . ' berhasil, ' . count($c) . ' kru terpilih. Data uji dibatalkan otomatis.');
  $db->rollBack();
} catch (Exception $e) { if ($db->inTransaction()) $db->rollBack(); row(false, 'Uji simpan event', $e->getMessage()); }
echo '<h3 style="font-family:Arial">Status kru</h3>';
foreach ($db->query("SELECT nama,status_aktif,(SELECT GROUP_CONCAT(tanggal_blokir) FROM blocked_dates b WHERE b.user_id=users.id) AS blok FROM users") as $u) row($u['status_aktif'] === 'tersedia', $u['nama'] . ' — ' . $u['status_aktif'], 'Tanggal diblokir: ' . ($u['blok'] ?: '-'));
try { $k = $db->query("SHOW COLUMNS FROM users LIKE 'status_akun'")->fetch(); row((bool)$k, 'Kolom pendaftaran kru (status_akun)', $k ? 'Siap' : 'Belum ada. Muat ulang halaman ini atau jalankan migrasi_registrasi.sql'); } catch (Exception $e) { row(false, 'Kolom pendaftaran', $e->getMessage()); }
foreach (['auth_sessions','event_pic','attendance_requests','audit_logs'] as $t) { try { $n = $db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); row(true, "Tabel PIC/presensi $t ada, isi $n baris"); } catch (Exception $e) { row(false, "Tabel $t belum ada", $e->getMessage()); } }
try { $k = $db->query("SHOW COLUMNS FROM penugasan LIKE 'waktu_checkout'")->fetch(); row((bool)$k, 'Kolom penugasan.waktu_checkout'); } catch (Exception $e) { row(false, 'Kolom waktu_checkout', $e->getMessage()); }
