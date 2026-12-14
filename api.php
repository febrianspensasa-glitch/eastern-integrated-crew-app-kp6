<?php
// === ISI SESUAI HOSTING (XAMPP: biarkan default) ===
// Set false hanya untuk uji coba agar presensi bisa diajukan di luar hari event
define('PRESENSI_WAJIB_HARI_EVENT', true);
define('DB_HOST','localhost'); define('DB_NAME','eastern_integrated_db'); define('DB_USER','root'); define('DB_PASS','');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
date_default_timezone_set('Asia/Makassar');
ini_set('display_errors','0'); error_reporting(E_ALL);
set_exception_handler(function($e){ http_response_code(500); echo json_encode(['status'=>'error','message'=>'Error server: '.$e->getMessage()]); });
try {
  $db = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec("SET time_zone='+08:00'");
} catch (Exception $e) { http_response_code(500); echo json_encode(['status'=>'error','message'=>'Koneksi database gagal: '.$e->getMessage()]); exit; }
// Migrasi otomatis (aman, tidak menghapus data): kolom pendaftaran kru
try { if (!$db->query("SHOW COLUMNS FROM users LIKE 'status_akun'")->fetch()) {
  $db->exec("ALTER TABLE users ADD COLUMN email VARCHAR(120) NULL, ADD COLUMN cv_berkas LONGTEXT NULL, ADD COLUMN cv_nama VARCHAR(150) NULL, ADD COLUMN status_akun ENUM('pending','aktif','ditolak') NOT NULL DEFAULT 'aktif', ADD COLUMN alasan_akun VARCHAR(255) NULL, ADD COLUMN dibuat_pada DATETIME NULL");
} } catch (Exception $e) {}
// Migrasi PIC dan presensi (aman, aditif)
try {
 $db->exec("CREATE TABLE IF NOT EXISTS auth_sessions(token VARCHAR(64) PRIMARY KEY, peran ENUM('admin','crew') NOT NULL, ref_id INT NOT NULL, expires_at DATETIME NOT NULL, KEY(expires_at))");
 $db->exec("CREATE TABLE IF NOT EXISTS event_pic(id INT AUTO_INCREMENT PRIMARY KEY, event_id INT NOT NULL, user_id INT NOT NULL, assigned_by INT NULL, start_at DATETIME NULL, end_at DATETIME NULL, status ENUM('aktif','dicabut') NOT NULL DEFAULT 'aktif', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, KEY(event_id), KEY(user_id), FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
 $db->exec("CREATE TABLE IF NOT EXISTS attendance_requests(id INT AUTO_INCREMENT PRIMARY KEY, penugasan_id INT NOT NULL, jenis ENUM('checkin','checkout') NOT NULL, diajukan_pada DATETIME NOT NULL, status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu', diputuskan_oleh INT NULL, peran_pemutus ENUM('pic','admin') NULL, diputuskan_pada DATETIME NULL, catatan VARCHAR(255) NULL, KEY(penugasan_id,jenis,status), FOREIGN KEY(penugasan_id) REFERENCES penugasan(id) ON DELETE CASCADE)");
 $db->exec("CREATE TABLE IF NOT EXISTS audit_logs(id INT AUTO_INCREMENT PRIMARY KEY, peran VARCHAR(10), aktor_id INT NULL, aksi VARCHAR(40), objek VARCHAR(30), objek_id INT NULL, detail VARCHAR(255) NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP)");
 if (!$db->query("SHOW COLUMNS FROM penugasan LIKE 'waktu_checkout'")->fetch()) $db->exec("ALTER TABLE penugasan ADD COLUMN waktu_checkout DATETIME NULL");
} catch (Exception $e) {}
// Migrasi pelanggaran, vakum akun, notifikasi (aman, aditif)
try {
 $db->exec("CREATE TABLE IF NOT EXISTS pelanggaran(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, penugasan_id INT NULL, jenis VARCHAR(40) NOT NULL, bobot INT NOT NULL, catatan VARCHAR(255) NULL, dicatat_oleh INT NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, KEY(user_id,dibuat_pada), UNIQUE KEY uq_pel_otomatis(penugasan_id,jenis), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
 $db->exec("CREATE TABLE IF NOT EXISTS notifikasi(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, judul VARCHAR(120) NOT NULL, isi VARCHAR(255) NOT NULL, tipe VARCHAR(20) DEFAULT 'info', dibaca TINYINT(1) DEFAULT 0, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, KEY(user_id,id), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
 $col = $db->query("SHOW COLUMNS FROM users LIKE 'status_akun'")->fetch();
 if ($col && strpos($col['Type'], 'vakum') === false) $db->exec("ALTER TABLE users MODIFY status_akun ENUM('pending','aktif','ditolak','vakum') NOT NULL DEFAULT 'aktif'");
 if (!$db->query("SHOW COLUMNS FROM users LIKE 'vakum_sampai'")->fetch()) $db->exec("ALTER TABLE users ADD COLUMN vakum_sampai DATETIME NULL");
 $db->exec("UPDATE users SET status_akun='aktif', vakum_sampai=NULL, alasan_akun=NULL WHERE status_akun='vakum' AND vakum_sampai IS NOT NULL AND vakum_sampai<NOW()");
} catch (Exception $e) {}
// Migrasi event per divisi, evaluasi, laporan PIC (aman, aditif)
try {
 $add = function($t, $c, $d) use ($db) { if (!$db->query("SHOW COLUMNS FROM $t LIKE '$c'")->fetch()) $db->exec("ALTER TABLE $t ADD COLUMN $c $d"); };
 $add('events','deskripsi','TEXT NULL'); $add('events','arahan','TEXT NULL'); $add('events','mulai_pada','DATETIME NULL'); $add('events','selesai_pada','DATETIME NULL');
 $add('penugasan','divisi','VARCHAR(80) NULL'); $add('penugasan','honor_angka','INT NULL');
 $db->exec("CREATE TABLE IF NOT EXISTS event_divisi(id INT AUTO_INCREMENT PRIMARY KEY, event_id INT NOT NULL, divisi VARCHAR(80) NOT NULL, kuota INT NOT NULL DEFAULT 1, honor INT NOT NULL DEFAULT 0, deskripsi VARCHAR(500) NULL, UNIQUE KEY uq_ev_div(event_id,divisi), FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE)");
 $db->exec("CREATE TABLE IF NOT EXISTS evaluasi(id INT AUTO_INCREMENT PRIMARY KEY, penugasan_id INT NOT NULL UNIQUE, dinilai_oleh INT NULL, peran VARCHAR(10), r_waktu TINYINT NOT NULL, r_tanggung TINYINT NOT NULL, r_kerjasama TINYINT NOT NULL, r_sop TINYINT NOT NULL, catatan VARCHAR(500) NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(penugasan_id) REFERENCES penugasan(id) ON DELETE CASCADE)");
 $db->exec("CREATE TABLE IF NOT EXISTS laporan_pelanggaran(id INT AUTO_INCREMENT PRIMARY KEY, penugasan_id INT NOT NULL, user_id INT NOT NULL, jenis VARCHAR(40) NOT NULL, catatan VARCHAR(500) NULL, pelapor_id INT NOT NULL, status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu', diputus_pada DATETIME NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, KEY(penugasan_id), FOREIGN KEY(penugasan_id) REFERENCES penugasan(id) ON DELETE CASCADE)");
} catch (Exception $e) {}
// Migrasi konfirmasi PIC dan standar kelayakan (aman, aditif)
try {
 $c2 = $db->query("SHOW COLUMNS FROM event_pic LIKE 'status'")->fetch();
 if ($c2 && strpos($c2['Type'], 'menunggu') === false) $db->exec("ALTER TABLE event_pic MODIFY status ENUM('menunggu','aktif','dicabut','ditolak') NOT NULL DEFAULT 'menunggu'");
 foreach (['skor'=>'TINYINT NULL','rincian'=>'TEXT NULL','catatan'=>'VARCHAR(255) NULL','dijawab_pada'=>'DATETIME NULL','alasan_tolak'=>'VARCHAR(255) NULL'] as $k => $d) { if (!$db->query("SHOW COLUMNS FROM event_pic LIKE '$k'")->fetch()) $db->exec("ALTER TABLE event_pic ADD COLUMN $k $d"); }
} catch (Exception $e) {}
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$a = $_GET['action'] ?? '';
function q($sql, $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }
function out($d) { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail($m) { out(['status'=>'error','message'=>$m]); }
// kandidat pengganti / penerima undangan
function candidates($eid, $tgl, $limit) {
  return q("SELECT u.id FROM users u WHERE u.status_akun='aktif' AND u.status_aktif='tersedia'
    AND u.id NOT IN (SELECT user_id FROM penugasan WHERE event_id=?)
    AND u.id NOT IN (SELECT user_id FROM blocked_dates WHERE tanggal_blokir=?)
    AND (NOT EXISTS (SELECT 1 FROM event_divisi WHERE event_id=?) OR EXISTS (SELECT 1 FROM event_divisi ed WHERE ed.event_id=? AND u.divisi_utama LIKE CONCAT('%', ed.divisi, '%')))
    ORDER BY (SELECT COUNT(*) FROM penugasan px WHERE px.user_id=u.id AND px.status='diterima'), u.id LIMIT " . (int)$limit, [$eid, $tgl, $eid, $eid])->fetchAll(PDO::FETCH_COLUMN);
}
// Jenis pelanggaran dan bobot poin (dihitung dari 90 hari terakhir). Ubah di sini bila aturan mitra berubah.
define('JENIS_PELANGGARAN', ['terlambat'=>['Terlambat hadir (lebih dari 15 menit)',1],'terlambat_berat'=>['Terlambat lebih dari 60 menit',2],'tidak_hadir'=>['Tidak hadir tanpa kabar',5],'batal_mendadak'=>['Membatalkan tugas mendadak',3],'langgar_sop'=>['Melanggar SOP atau aturan mitra',3],'sikap'=>['Sikap tidak profesional',2],'berat'=>['Pelanggaran berat',10]]);
function notif($uid, $judul, $isi, $tipe = 'info') { try { q("INSERT INTO notifikasi(user_id,judul,isi,tipe) VALUES(?,?,?,?)", [$uid, $judul, substr($isi, 0, 250), $tipe]); } catch (Exception $e) {} }
// Tutup undangan kru yang semua divisi kompetensinya sudah penuh (siapa cepat dia dapat)
function tutupUndangan($eid) {
  try {
    $ds = q("SELECT ed.divisi,(ed.kuota-(SELECT COUNT(*) FROM penugasan x WHERE x.event_id=ed.event_id AND x.divisi=ed.divisi AND x.status='diterima')) AS sisa FROM event_divisi ed WHERE ed.event_id=?", [$eid])->fetchAll();
    if (!$ds) return;
    $buka = array_column(array_filter($ds, fn($d) => (int)$d['sisa'] > 0), 'divisi');
    foreach (q("SELECT p.id,p.user_id,u.divisi_utama FROM penugasan p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.status='pending'", [$eid])->fetchAll() as $r) {
      $ada = false; foreach ($buka as $dv) if (stripos((string)$r['divisi_utama'], $dv) !== false) $ada = true;
      if (!$ada) { q("UPDATE penugasan SET status='ditolak', alasan_tolak='Slot penuh (otomatis)', updated_at=NOW() WHERE id=? AND status='pending'", [$r['id']]); notif($r['user_id'], 'Undangan ditutup', 'Slot untuk divisi Anda sudah terisi oleh kru lain.', 'info'); }
    }
  } catch (Exception $e) {}
}
function audit($peran, $id, $aksi, $objek, $oid, $detail = '') { q("INSERT INTO audit_logs(peran,aktor_id,aksi,objek,objek_id,detail) VALUES(?,?,?,?,?,?)", [$peran, $id, $aksi, $objek, $oid, substr($detail, 0, 250)]); }
function newToken($peran, $ref) { $t = bin2hex(random_bytes(24)); q("INSERT INTO auth_sessions(token,peran,ref_id,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))", [$t, $peran, $ref]); return $t; }
function authz($peran) { global $in; $t = $in['token'] ?? ($_GET['token'] ?? ''); $r = $t ? q("SELECT ref_id FROM auth_sessions WHERE token=? AND peran=? AND expires_at>NOW()", [$t, $peran])->fetch() : false;
  if (!$r) { http_response_code(401); fail('Sesi berakhir atau tidak sah. Silakan login ulang.'); }
  if ($peran === 'crew' && q("SELECT status_akun FROM users WHERE id=?", [$r['ref_id']])->fetchColumn() !== 'aktif') { http_response_code(401); fail('Sesi berakhir: akun Anda tidak aktif. Hubungi admin.'); }
  return (int)$r['ref_id']; }
function picOf($uid, $eid) { return q("SELECT id FROM event_pic WHERE user_id=? AND event_id=? AND status='aktif' AND (start_at IS NULL OR start_at<=NOW()) AND (end_at IS NULL OR end_at>=NOW())", [$uid, $eid])->fetch(); }
function picCount($uid) { return (int)q("SELECT COUNT(*) FROM event_pic WHERE user_id=? AND status='aktif' AND (start_at IS NULL OR start_at<=NOW()) AND (end_at IS NULL OR end_at>=NOW())", [$uid])->fetchColumn(); }
// Standar kelayakan PIC (ubah angka di sini bila kebijakan perusahaan berubah)
define('PIC_STANDAR', ['min_event'=>1,'min_hadir'=>80,'min_nilai'=>3.5,'maks_poin'=>2]);
define('PIC_SEBELUM_JAM', 2); define('PIC_SESUDAH_JAM', 12);
function picMetrik($uid, $eid) {
  $r = q("SELECT COUNT(*) n, SUM(p.checkin_gps=1) h FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.user_id=? AND p.status='diterima' AND e.tanggal_event<?", [$uid, date('Y-m-d')])->fetch();
  $n = (int)$r['n']; $h = (int)$r['h'];
  $nilai = q("SELECT AVG((ev.r_waktu+ev.r_tanggung+ev.r_kerjasama+ev.r_sop)/4) FROM evaluasi ev JOIN penugasan p ON p.id=ev.penugasan_id WHERE p.user_id=?", [$uid])->fetchColumn();
  $poin = (int)q("SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=? AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)", [$uid])->fetchColumn();
  $pic = (int)q("SELECT COUNT(*) FROM event_pic WHERE user_id=? AND status='aktif'", [$uid])->fetchColumn();
  $hp = $n ? (int)round($h * 100 / $n) : null; $nv = ($nilai !== null && $nilai !== false) ? round((float)$nilai, 1) : null;
  $sN = $nv !== null ? (int)round($nv / 5 * 100) : 50; $sH = $hp !== null ? $hp : 50; $sD = max(0, 100 - $poin * 20); $sP = min(100, $n * 20 + $pic * 20);
  $gagal = [];
  if ($n < PIC_STANDAR['min_event']) $gagal[] = 'pengalaman kurang dari ' . PIC_STANDAR['min_event'] . ' event';
  if ($hp !== null && $hp < PIC_STANDAR['min_hadir']) $gagal[] = 'kehadiran di bawah ' . PIC_STANDAR['min_hadir'] . '%';
  if ($nv !== null && $nv < PIC_STANDAR['min_nilai']) $gagal[] = 'nilai evaluasi di bawah ' . PIC_STANDAR['min_nilai'];
  if ($poin > PIC_STANDAR['maks_poin']) $gagal[] = 'poin pelanggaran melebihi ' . PIC_STANDAR['maks_poin'];
  return ['event'=>$n,'hadir'=>$hp,'nilai'=>$nv,'poin'=>$poin,'pic'=>$pic,'skor'=>(int)round($sN * .30 + $sH * .25 + $sD * .25 + $sP * .20),'rincian'=>['nilai'=>$sN,'hadir'=>$sH,'disiplin'=>$sD,'pengalaman'=>$sP],'gagal'=>$gagal,'memenuhi'=>!$gagal];
}
function decide($id, $k, $alasan, $peran, $aktor) { global $db;
  if (!in_array($k, ['setujui', 'tolak'])) return 'Keputusan tidak valid';
  if ($k === 'tolak' && trim($alasan) === '') return 'Alasan penolakan wajib diisi';
  $db->beginTransaction();
  $r = q("SELECT a.*, p.user_id AS crew_id, p.event_id, e.nama_event, e.tanggal_event, e.jam_kerja FROM attendance_requests a JOIN penugasan p ON p.id=a.penugasan_id JOIN events e ON e.id=p.event_id WHERE a.id=? FOR UPDATE", [$id])->fetch();
  if (!$r) { $db->rollBack(); return 'Pengajuan tidak ditemukan'; }
  if ($r['status'] !== 'menunggu') { $db->rollBack(); return 'Pengajuan sudah diproses'; }
  if ($peran === 'pic') {
    if ((int)$r['crew_id'] === $aktor) { $db->rollBack(); return 'PIC tidak boleh memvalidasi presensinya sendiri'; }
    if (!picOf($aktor, $r['event_id'])) { $db->rollBack(); return 'Anda tidak berwenang untuk event ini'; }
  }
  q("UPDATE attendance_requests SET status=?, diputuskan_oleh=?, peran_pemutus=?, diputuskan_pada=NOW(), catatan=? WHERE id=?", [$k === 'setujui' ? 'disetujui' : 'ditolak', $aktor, $peran, $k === 'tolak' ? $alasan : null, $id]);
  if ($k === 'setujui') {
    if ($r['jenis'] === 'checkin') q("UPDATE penugasan SET checkin_gps=1, waktu_checkin=? WHERE id=?", [$r['diajukan_pada'], $r['penugasan_id']]);
    else q("UPDATE penugasan SET waktu_checkout=? WHERE id=?", [$r['diajukan_pada'], $r['penugasan_id']]);
  }
  if ($k === 'setujui' && $r['jenis'] === 'checkin' && $r['tanggal_event'] === date('Y-m-d', strtotime($r['diajukan_pada'])) && preg_match('/(\d{1,2})[.:](\d{2})/', $r['jam_kerja'], $m)) {
    $telat = (int)floor((strtotime($r['diajukan_pada']) - strtotime($r['tanggal_event'] . ' ' . sprintf('%02d:%02d:00', $m[1], $m[2]))) / 60);
    if ($telat > 15) { $jn = $telat > 60 ? 'terlambat_berat' : 'terlambat';
      try { q("INSERT IGNORE INTO pelanggaran(user_id,penugasan_id,jenis,bobot,catatan) VALUES(?,?,?,?,?)", [$r['crew_id'], $r['penugasan_id'], $jn, JENIS_PELANGGARAN[$jn][1], "Otomatis: terlambat $telat menit pada " . $r['nama_event']]);
        notif($r['crew_id'], 'Poin keterlambatan', "Check-in terlambat $telat menit (+" . JENIS_PELANGGARAN[$jn][1] . " poin) pada " . $r['nama_event'], 'peringatan'); } catch (Exception $e) {} } }
  notif($r['crew_id'], $k === 'setujui' ? 'Presensi disetujui' : 'Presensi ditolak', ($r['jenis'] === 'checkin' ? 'Check-in ' : 'Check-out ') . $r['nama_event'] . ($k === 'tolak' ? ': ' . $alasan : ''), 'presensi');
  audit($peran, $aktor, $k === 'setujui' ? 'presensi_setuju' : 'presensi_tolak', 'attendance', $id, $r['jenis'] . ($alasan ? ': ' . $alasan : ''));
  $db->commit(); return null; }
switch ($a) {
case 'admin_login':
  $r = q("SELECT id,username,nama_lengkap FROM admins WHERE username=? AND password=?", [$in['username'] ?? '', $in['password'] ?? ''])->fetch();
  $r ? out(['status'=>'success','admin'=>$r,'token'=>newToken('admin',(int)$r['id'])]) : fail('Username atau password salah');
case 'login':
  $r = q("SELECT id,nama,no_hp,divisi_utama,ukuran_kaos,bank_ewallet,no_rekening,status_aktif,foto_profil,onboarding_selesai,terakhir_validasi,status_akun,alasan_akun FROM users WHERE no_hp=? AND pin=?", [$in['no_hp'] ?? '', $in['pin'] ?? ''])->fetch();
  if ($r && $r['status_akun'] === 'pending') fail('Pendaftaran Anda sedang menunggu persetujuan admin.');
  if ($r && $r['status_akun'] === 'ditolak') fail('Pendaftaran ditolak' . ($r['alasan_akun'] ? ': ' . $r['alasan_akun'] : '') . '. Hubungi admin.');
  if ($r && $r['status_akun'] === 'vakum') fail('Akun Anda sedang divakumkan' . ($r['alasan_akun'] ? ': ' . $r['alasan_akun'] : '') . '. Hubungi admin.');
  $r ? out(['status'=>'success','user'=>$r,'token'=>newToken('crew',(int)$r['id'])]) : fail('No. HP atau PIN salah');
case 'register':
  $nama = trim($in['nama'] ?? ''); $hp = preg_replace('/\D/', '', $in['no_hp'] ?? ''); $em = trim($in['email'] ?? ''); $pin = $in['pin'] ?? '';
  $dv = trim($in['divisi_utama'] ?? ''); $ft = $in['foto_profil'] ?? ''; $cv = $in['cv_berkas'] ?? '';
  if (strlen($nama) < 3) fail('Nama lengkap wajib diisi');
  if (strlen($hp) < 9 || strlen($hp) > 15) fail('Nomor HP tidak valid');
  if (!filter_var($em, FILTER_VALIDATE_EMAIL)) fail('Alamat Gmail tidak valid');
  if (!preg_match('/^\d{4,6}$/', $pin)) fail('PIN harus 4 sampai 6 angka');
  if ($dv === '') fail('Pilih minimal satu divisi');
  if (strpos($ft, 'data:image/') !== 0) fail('Foto profil wajib diunggah');
  if (strlen($ft) > 400000) fail('Ukuran foto terlalu besar');
  if ($cv !== '' && (strpos($cv, 'data:') !== 0 || strlen($cv) > 900000)) fail('Berkas CV maksimal sekitar 600 KB');
  if (q("SELECT id FROM users WHERE no_hp=?", [$hp])->fetch()) fail('Nomor HP sudah terdaftar');
  q("INSERT INTO users(nama,no_hp,pin,divisi_utama,foto_profil,onboarding_selesai,bank_ewallet,no_rekening,email,cv_berkas,cv_nama,status_akun,dibuat_pada,terakhir_validasi) VALUES(?,?,?,?,?,1,?,?,?,?,?,'pending',NOW(),NOW())",
    [$nama, $hp, $pin, $dv, $ft, $in['bank_ewallet'] ?? '', $in['no_rekening'] ?? '', $em, $cv ?: null, $in['cv_nama'] ?? null]);
  out(['status'=>'success']);
case 'review_crew':
  $ok = ($in['keputusan'] ?? '') === 'setujui';
  q("UPDATE users SET status_akun=?, alasan_akun=?, terakhir_validasi=NOW() WHERE id=?", [$ok ? 'aktif' : 'ditolak', $ok ? null : ($in['alasan'] ?? ''), (int)$in['user_id']]);
  out(['status'=>'success']);
case 'get_cv':
  $r = q("SELECT cv_berkas,cv_nama FROM users WHERE id=?", [(int)($_GET['user_id'] ?? 0)])->fetch();
  ($r && $r['cv_berkas']) ? out(['status'=>'success','cv'=>$r['cv_berkas'],'nama'=>$r['cv_nama']]) : fail('CV tidak tersedia');
case 'get_crew_data':
  $uid = (int)($_GET['user_id'] ?? 0);
  $u = q("SELECT id,nama,no_hp,divisi_utama,ukuran_kaos,bank_ewallet,no_rekening,status_aktif,foto_profil,onboarding_selesai,terakhir_validasi,status_akun,alasan_akun FROM users WHERE id=?", [$uid])->fetch();
  if (!$u) fail('Kru tidak ditemukan');
  if ($u['status_akun'] !== 'aktif') fail('Akun Anda ' . ($u['status_akun'] === 'vakum' ? 'sedang divakumkan' : 'tidak aktif') . ($u['alasan_akun'] ? ': ' . $u['alasan_akun'] : '') . '. Hubungi admin.');
  $p = q("SELECT p.id AS penugasan_id,e.id AS event_id,p.divisi,p.honor_angka AS honor_ambil,e.deskripsi,e.arahan,p.status,e.nama_event,e.tanggal_event,e.tanggal_angka,e.jam_kerja,e.lokasi,e.dresscode,e.pic_lapangan,e.divisi_dibutuhkan,e.honor_angka,e.honor_teks,e.kuota,(SELECT COUNT(*) FROM penugasan x WHERE x.event_id=e.id AND x.status='diterima') AS terisi,p.checkin_gps,p.waktu_checkin,p.status_honor
    FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.user_id=? ORDER BY e.tanggal_event", [$uid])->fetchAll();
  foreach ($p as &$r) {
    if ($r['honor_ambil'] !== null) { $r['honor_angka'] = (int)$r['honor_ambil']; $r['honor_teks'] = 'Rp ' . number_format((int)$r['honor_ambil'], 0, ',', '.'); }
    $r['pic'] = q("SELECT u2.nama,u2.no_hp FROM event_pic ep JOIN users u2 ON u2.id=ep.user_id WHERE ep.event_id=? AND ep.status='aktif'", [$r['event_id']])->fetchAll();
    $r['divisi_event'] = [];
    foreach (q("SELECT ed.divisi,ed.kuota,ed.honor,ed.deskripsi,(SELECT COUNT(*) FROM penugasan x WHERE x.event_id=ed.event_id AND x.divisi=ed.divisi AND x.status='diterima') AS terisi FROM event_divisi ed WHERE ed.event_id=? ORDER BY ed.id", [$r['event_id']])->fetchAll() as $dd) {
      $dd['sisa'] = max(0, (int)$dd['kuota'] - (int)$dd['terisi']); $dd['cocok'] = stripos((string)$u['divisi_utama'], $dd['divisi']) !== false; $r['divisi_event'][] = $dd; }
  }
  unset($r);
  $b = array_map('intval', q("SELECT tanggal_blokir FROM blocked_dates WHERE user_id=?", [$uid])->fetchAll(PDO::FETCH_COLUMN));
  out(['status'=>'success','user'=>$u,'penugasan'=>$p,'blocked_dates'=>$b]);
case 'update_status':
  $s = ($in['status_aktif'] ?? '') === 'sibuk' ? 'sibuk' : 'tersedia';
  q("UPDATE users SET status_aktif=?, terakhir_validasi=NOW() WHERE id=?", [$s, (int)$in['user_id']]);
  out(['status'=>'success','status_aktif'=>$s]);
case 'toggle_block_date':
  $uid = (int)$in['user_id']; $t = (int)$in['tanggal'];
  $ex = q("SELECT id FROM blocked_dates WHERE user_id=? AND tanggal_blokir=?", [$uid, $t])->fetch();
  if ($ex) q("DELETE FROM blocked_dates WHERE id=?", [$ex['id']]);
  else q("INSERT INTO blocked_dates(user_id,tanggal_blokir,bulan_tahun) VALUES(?,?,?)", [$uid, $t, date('Y-m')]);
  out(['status'=>'success','blocked'=>!$ex]);
case 'update_profile':
  q("UPDATE users SET nama=?,no_hp=?,ukuran_kaos=?,bank_ewallet=?,no_rekening=?,divisi_utama=? WHERE id=?",
    [$in['nama'], $in['no_hp'], $in['ukuran_kaos'], $in['bank_ewallet'], $in['no_rekening'], $in['divisi_utama'], (int)$in['user_id']]);
  if (!empty($in['foto_profil'])) q("UPDATE users SET foto_profil=? WHERE id=?", [$in['foto_profil'], (int)$in['user_id']]);
  out(['status'=>'success']);
case 'complete_onboarding':
  q("UPDATE users SET divisi_utama=?, foto_profil=?, onboarding_selesai=1, terakhir_validasi=NOW() WHERE id=?", [$in['divisi_utama'] ?? '', $in['foto_profil'] ?? '', (int)$in['user_id']]);
  out(['status'=>'success']);
case 'respond_offer':
  $me = authz('crew'); $pid = (int)($in['penugasan_id'] ?? 0);
  $pg = q("SELECT id,event_id,status FROM penugasan WHERE id=? AND user_id=?", [$pid, $me])->fetch();
  if (!$pg) fail('Undangan tidak ditemukan');
  if (($in['keputusan'] ?? '') === 'diterima') {
    if ($pg['status'] !== 'pending') fail('Undangan ini sudah diproses');
    $db->beginTransaction();
    if ((int)q("SELECT COUNT(*) FROM event_divisi WHERE event_id=?", [$pg['event_id']])->fetchColumn() > 0) {
      $dv = trim($in['divisi'] ?? '');
      $row = q("SELECT * FROM event_divisi WHERE event_id=? AND divisi=? FOR UPDATE", [$pg['event_id'], $dv])->fetch();
      if (!$row) { $db->rollBack(); fail('Pilih divisi yang tersedia'); }
      if (stripos((string)q("SELECT divisi_utama FROM users WHERE id=?", [$me])->fetchColumn(), $dv) === false) { $db->rollBack(); fail('Divisi ini tidak ada dalam kompetensi Anda'); }
      if ((int)q("SELECT COUNT(*) FROM penugasan WHERE event_id=? AND divisi=? AND status='diterima'", [$pg['event_id'], $dv])->fetchColumn() >= (int)$row['kuota']) { $db->rollBack(); fail('Slot divisi ini sudah penuh. Pilih divisi lain.'); }
      q("UPDATE penugasan SET status='diterima', divisi=?, honor_angka=?, updated_at=NOW() WHERE id=? AND status='pending'", [$dv, (int)$row['honor'], $pid]);
    } else q("UPDATE penugasan SET status='diterima', updated_at=NOW() WHERE id=? AND status='pending'", [$pid]);
    $db->commit(); tutupUndangan($pg['event_id']); out(['status'=>'success']);
  }
  $db->beginTransaction();
  q("UPDATE penugasan SET status='ditolak', alasan_tolak=?, updated_at=NOW() WHERE id=?", [$in['alasan'] ?? '', $pid]);
  $e = q("SELECT e.id,e.tanggal_angka FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.id=?", [$pid])->fetch();
  $rep = $e ? candidates($e['id'], $e['tanggal_angka'], 1) : [];
  foreach ($rep as $c) { q("INSERT INTO penugasan(event_id,user_id,status) VALUES(?,?,'pending')", [$e['id'], $c]); notif($c, 'Undangan penugasan baru', 'Anda dipilih sebagai pengganti pada sebuah event. Buka menu Undangan.', 'undangan'); }
  $db->commit();
  out(['status'=>'success','replacement'=>count($rep) > 0]);
case 'checkin_gps':
  fail('Gunakan menu Presensi: pengajuan check-in kini diverifikasi oleh PIC.');
case 'admin_dashboard':
  $users = q("SELECT id,nama,no_hp,divisi_utama,ukuran_kaos,bank_ewallet,no_rekening,status_aktif,foto_profil,onboarding_selesai,terakhir_validasi,(SELECT GROUP_CONCAT(tanggal_blokir) FROM blocked_dates b WHERE b.user_id=users.id) AS blocked,email,cv_nama,status_akun,alasan_akun,(cv_berkas IS NOT NULL AND cv_berkas<>'') AS has_cv,dibuat_pada FROM users ORDER BY nama")->fetchAll();
  $events = q("SELECT e.*,
    (SELECT COUNT(*) FROM penugasan WHERE event_id=e.id AND status='diterima') AS terisi,
    (SELECT COUNT(*) FROM penugasan WHERE event_id=e.id AND status='pending') AS pending
    FROM events e ORDER BY e.id DESC")->fetchAll();
  $base = "SELECT p.id AS penugasan_id,u.nama,e.nama_event,e.honor_teks,p.divisi,p.honor_angka AS honor_ambil,p.status,p.alasan_tolak,p.checkin_gps,p.waktu_checkin,p.status_honor,p.updated_at FROM penugasan p JOIN users u ON u.id=p.user_id JOIN events e ON e.id=p.event_id";
  $logs = q("$base ORDER BY p.updated_at DESC, p.id DESC LIMIT 15")->fetchAll();
  $pen = q("$base WHERE p.status='diterima' ORDER BY p.id DESC")->fetchAll();
  $rq = []; $lm = 0;
  try { foreach (q("SELECT ed.event_id,ed.divisi,ed.kuota,ed.honor,ed.deskripsi,(SELECT COUNT(*) FROM penugasan x WHERE x.event_id=ed.event_id AND x.divisi=ed.divisi AND x.status='diterima') AS terisi FROM event_divisi ed ORDER BY ed.id")->fetchAll() as $x) $rq[$x['event_id']][] = $x;
        $lm = (int)q("SELECT COUNT(*) FROM laporan_pelanggaran WHERE status='menunggu'")->fetchColumn(); } catch (Exception $e) {}
  foreach ($events as &$ev) { $ev['req'] = $rq[$ev['id']] ?? []; } unset($ev);
  foreach ($pen as &$pp) { if ($pp['honor_ambil'] !== null) $pp['honor_teks'] = 'Rp ' . number_format((int)$pp['honor_ambil'], 0, ',', '.'); } unset($pp);
  $poin = []; $vk = [];
  try { foreach (q("SELECT user_id,SUM(bobot) p,COUNT(*) n FROM pelanggaran WHERE dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY) GROUP BY user_id")->fetchAll() as $x) $poin[$x['user_id']] = $x; } catch (Exception $e) {}
  foreach ($users as &$uu) { $uu['poin'] = (int)($poin[$uu['id']]['p'] ?? 0); $uu['n_langgar'] = (int)($poin[$uu['id']]['n'] ?? 0); } unset($uu);
  out(['status'=>'success','users'=>$users,'events'=>$events,'logs'=>$logs,'penugasan'=>$pen,'jenis_pelanggaran'=>JENIS_PELANGGARAN,'laporan_menunggu'=>$lm]);
case 'create_event':
  $req = array_values(array_filter(is_array($in['req'] ?? null) ? $in['req'] : [], fn($x) => !empty($x['divisi']) && (int)($x['kuota'] ?? 0) > 0));
  if (!trim($in['nama_event'] ?? '') || empty($in['mulai'])) fail('Nama event dan waktu mulai wajib diisi');
  if (!$req) fail('Tambahkan minimal satu divisi yang dibutuhkan');
  $mulai = str_replace('T', ' ', $in['mulai']) . ':00'; $selesai = !empty($in['selesai']) ? str_replace('T', ' ', $in['selesai']) . ':00' : null;
  $tgl = substr($mulai, 0, 10); $tgn = (int)substr($mulai, 8, 2);
  $jam = str_replace(':', '.', substr($mulai, 11, 5) . ($selesai ? ' - ' . substr($selesai, 11, 5) : '')) . ' WITA';
  $kuota = array_sum(array_map(fn($x) => (int)$x['kuota'], $req)); $hs = array_map(fn($x) => (int)($x['honor'] ?? 0), $req); $hmin = min($hs); $hmax = max($hs);
  $teks = $hmin === $hmax ? 'Rp ' . number_format($hmin, 0, ',', '.') : 'Rp ' . number_format($hmin, 0, ',', '.') . ' - ' . number_format($hmax, 0, ',', '.');
  $db->beginTransaction();
  q("INSERT INTO events(nama_event,tanggal_event,tanggal_angka,jam_kerja,lokasi,dresscode,pic_lapangan,divisi_dibutuhkan,kuota,honor_angka,honor_teks,deskripsi,arahan,mulai_pada,selesai_pada) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
    [trim($in['nama_event']), $tgl, $tgn, $jam, $in['lokasi'] ?? '', $in['dresscode'] ?? '', '', implode(', ', array_column($req, 'divisi')), $kuota, $hmin, $teks, $in['deskripsi'] ?? '', $in['arahan'] ?? '', $mulai, $selesai]);
  $eid = $db->lastInsertId();
  foreach ($req as $x) q("INSERT INTO event_divisi(event_id,divisi,kuota,honor,deskripsi) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE kuota=VALUES(kuota), honor=VALUES(honor)", [$eid, $x['divisi'], (int)$x['kuota'], (int)($x['honor'] ?? 0), substr($x['deskripsi'] ?? '', 0, 500)]);
  $db->commit();
  $c = candidates($eid, $tgn, 100000);
  foreach ($c as $uid) { q("INSERT INTO penugasan(event_id,user_id,status) VALUES(?,?,'pending')", [$eid, $uid]); notif($uid, 'Undangan penugasan baru', trim($in['nama_event']) . ' · ' . $tgl, 'undangan'); }
  $names = []; $skip = [];
  foreach (q("SELECT u.id,u.nama,u.status_aktif,u.status_akun,u.divisi_utama,EXISTS(SELECT 1 FROM blocked_dates b WHERE b.user_id=u.id AND b.tanggal_blokir=?) AS blok FROM users u ORDER BY u.id", [$tgn])->fetchAll() as $u) {
    if (in_array($u['id'], $c)) { $names[] = $u['nama']; continue; }
    $cocok = false; foreach ($req as $x) if (stripos($u['divisi_utama'], $x['divisi']) !== false) $cocok = true;
    $skip[] = ['nama'=>$u['nama'], 'alasan'=>$u['status_akun'] !== 'aktif' ? ($u['status_akun'] === 'vakum' ? 'akun divakumkan' : 'akun belum disetujui') : ($u['status_aktif'] !== 'tersedia' ? 'status Sibuk' : ($u['blok'] ? 'memblokir tanggal ini' : (!$cocok ? 'kompetensi tidak sesuai' : 'kuota sudah penuh')))];
  }
  out(['status'=>'success','event_id'=>$eid,'diundang'=>count($c),'nama_diundang'=>$names,'dilewati'=>$skip]);
case 'add_crew':
  try { q("INSERT INTO users(nama,no_hp,pin,divisi_utama,no_rekening,terakhir_validasi) VALUES(?,?,?,?,?,NOW())", [$in['nama'], $in['no_hp'], $in['pin'] ?: '1234', $in['divisi_utama'] ?? '', $in['no_rekening'] ?? '']); }
  catch (Exception $e) { fail('No. HP sudah terdaftar'); }
  out(['status'=>'success']);
case 'pay_honor':
  q("UPDATE penugasan SET status_honor='Lunas', updated_at=NOW() WHERE id=?", [(int)$in['penugasan_id']]);
  $hu = q("SELECT p.user_id,e.nama_event,e.honor_teks FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.id=?", [(int)$in['penugasan_id']])->fetch();
  if ($hu) notif($hu['user_id'], 'Honor dibayarkan', $hu['nama_event'] . ' · ' . $hu['honor_teks'] . ' sudah dilunasi', 'honor');
  out(['status'=>'success']);
case 'crew_presensi':
  $me = authz('crew');
  $items = q("SELECT p.id AS penugasan_id,e.nama_event,e.tanggal_event,e.jam_kerja,e.lokasi,p.checkin_gps,p.waktu_checkin,p.waktu_checkout FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.user_id=? AND p.status='diterima' ORDER BY e.tanggal_event DESC", [$me])->fetchAll();
  foreach ($items as &$it) { $it['riwayat'] = q("SELECT a.jenis,a.status,a.diajukan_pada,a.diputuskan_pada,a.catatan,a.peran_pemutus,(SELECT nama FROM users WHERE id=a.diputuskan_oleh AND a.peran_pemutus='pic') AS oleh_pic FROM attendance_requests a WHERE a.penugasan_id=? ORDER BY a.id DESC LIMIT 6", [$it['penugasan_id']])->fetchAll(); }
  unset($it);
  $taw = q("SELECT ep.id,ep.skor,ep.rincian,ep.catatan,e.nama_event,e.tanggal_event,e.jam_kerja,e.lokasi FROM event_pic ep JOIN events e ON e.id=ep.event_id WHERE ep.user_id=? AND ep.status='menunggu' ORDER BY ep.id DESC", [$me])->fetchAll();
  foreach ($taw as &$tw) { $tw['rincian'] = json_decode($tw['rincian'] ?? 'null', true); } unset($tw);
  out(['status'=>'success','tawaran'=>$taw,'is_pic'=>picCount($me) > 0,'items'=>$items,'hari_ini'=>date('Y-m-d'),'wajib_hari'=>PRESENSI_WAJIB_HARI_EVENT]);
case 'att_submit':
  $me = authz('crew'); $pid = (int)($in['penugasan_id'] ?? 0); $j = ($in['jenis'] ?? '') === 'checkout' ? 'checkout' : 'checkin';
  $pg = q("SELECT p.id,p.event_id,p.checkin_gps,e.tanggal_event,e.nama_event FROM penugasan p JOIN events e ON e.id=p.event_id WHERE p.id=? AND p.user_id=? AND p.status='diterima'", [$pid, $me])->fetch();
  if (!$pg) fail('Penugasan tidak ditemukan');
  if (PRESENSI_WAJIB_HARI_EVENT && $pg['tanggal_event'] !== date('Y-m-d')) fail('Presensi hanya bisa diajukan pada hari event (' . $pg['tanggal_event'] . ')');
  $db->beginTransaction();
  $dup = q("SELECT 1 FROM attendance_requests WHERE penugasan_id=? AND jenis=? AND status IN ('menunggu','disetujui') FOR UPDATE", [$pid, $j])->fetch();
  if ($dup) { $db->rollBack(); fail('Pengajuan ' . $j . ' sudah ada'); }
  if ($j === 'checkout' && !$pg['checkin_gps']) { $db->rollBack(); fail('Check-in harus disetujui PIC lebih dulu'); }
  q("INSERT INTO attendance_requests(penugasan_id,jenis,diajukan_pada) VALUES(?,?,NOW())", [$pid, $j]); $aid = $db->lastInsertId();
  audit('crew', $me, 'presensi_ajukan', 'attendance', $aid, $j); $db->commit();
  $nm = q("SELECT nama FROM users WHERE id=?", [$me])->fetchColumn();
  foreach (q("SELECT user_id FROM event_pic WHERE event_id=? AND status='aktif' AND (start_at IS NULL OR start_at<=NOW()) AND (end_at IS NULL OR end_at>=NOW()) AND user_id<>?", [$pg['event_id'], $me])->fetchAll(PDO::FETCH_COLUMN) as $pu) notif($pu, 'Permintaan presensi baru', $nm . ' mengajukan ' . ($j === 'checkin' ? 'check-in' : 'check-out') . ' di ' . $pg['nama_event'], 'presensi');
  out(['status'=>'success']);
case 'pic_pending':
  $me = authz('crew'); if (!picCount($me)) { http_response_code(403); fail('Anda tidak memiliki kewenangan PIC aktif'); }
  $st = in_array($_GET['status'] ?? '', ['menunggu','disetujui','ditolak']) ? $_GET['status'] : 'menunggu';
  $rows = q("SELECT a.id,a.jenis,a.status,a.diajukan_pada,a.diputuskan_pada,a.catatan,u.nama,u.foto_profil,u.id AS kode,u.divisi_utama,e.nama_event,e.tanggal_event FROM attendance_requests a JOIN penugasan p ON p.id=a.penugasan_id JOIN users u ON u.id=p.user_id JOIN events e ON e.id=p.event_id WHERE p.user_id<>? AND a.status=? AND EXISTS(SELECT 1 FROM event_pic ep WHERE ep.event_id=e.id AND ep.user_id=? AND ep.status='aktif' AND (ep.start_at IS NULL OR ep.start_at<=NOW()) AND (ep.end_at IS NULL OR ep.end_at>=NOW())) ORDER BY a.id DESC LIMIT 100", [$me, $st, $me])->fetchAll();
  out(['status'=>'success','rows'=>$rows]);
case 'pic_decide':
  $me = authz('crew'); if (!picCount($me)) { http_response_code(403); fail('Anda tidak memiliki kewenangan PIC aktif'); }
  $ids = (isset($in['ids']) && is_array($in['ids'])) ? $in['ids'] : [$in['id'] ?? 0]; $ok = 0; $gagal = [];
  foreach ($ids as $i) { $er = decide((int)$i, $in['keputusan'] ?? '', $in['alasan'] ?? '', 'pic', $me); if ($er === null) $ok++; else $gagal[] = $er; }
  if ($ok === 0 && $gagal) fail($gagal[0]);
  out(['status'=>'success','berhasil'=>$ok,'gagal'=>$gagal]);
case 'pic_candidates':
  authz('admin');
  out(['status'=>'success','crew'=>q("SELECT u.id,u.nama FROM penugasan p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.status='diterima' AND u.status_akun='aktif' ORDER BY u.nama", [(int)($_GET['event_id'] ?? 0)])->fetchAll()]);
case 'pic_list':
  authz('admin');
  out(['status'=>'success','pic'=>q("SELECT ep.id,ep.event_id,e.nama_event,u.nama,ep.start_at,ep.end_at,ep.status,ep.skor,ep.catatan,ep.alasan_tolak,(ep.status='aktif' AND (ep.start_at IS NULL OR ep.start_at<=NOW()) AND (ep.end_at IS NULL OR ep.end_at>=NOW())) AS berlaku FROM event_pic ep JOIN users u ON u.id=ep.user_id JOIN events e ON e.id=ep.event_id ORDER BY ep.id DESC LIMIT 50")->fetchAll()]);
case 'pic_assign':
  $ad = authz('admin'); $eid = (int)($in['event_id'] ?? 0); $uid = (int)($in['user_id'] ?? 0); $cat = trim($in['catatan'] ?? '');
  $ev = q("SELECT * FROM events WHERE id=?", [$eid])->fetch(); if (!$ev) fail('Event tidak ditemukan');
  if (!q("SELECT 1 FROM penugasan p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.user_id=? AND p.status='diterima' AND u.status_akun='aktif'", [$eid, $uid])->fetch()) fail('PIC harus manpower aktif yang sudah menerima penugasan pada event ini');
  if (q("SELECT 1 FROM event_pic WHERE event_id=? AND user_id=? AND status IN ('menunggu','aktif')", [$eid, $uid])->fetch()) fail('Manpower ini sudah ditunjuk sebagai PIC untuk event tersebut');
  $m = picMetrik($uid, $eid);
  if (!$m['memenuhi'] && $cat === '') fail('Belum memenuhi standar PIC (' . implode('; ', $m['gagal']) . '). Isi alasan pengecualian untuk melanjutkan.');
  $mulai = $ev['mulai_pada'] ?: $ev['tanggal_event'] . ' 00:00:00'; $selesai = $ev['selesai_pada'] ?: $ev['tanggal_event'] . ' 23:59:59';
  $s = date('Y-m-d H:i:s', strtotime($mulai) - PIC_SEBELUM_JAM * 3600); $en = date('Y-m-d H:i:s', strtotime($selesai) + PIC_SESUDAH_JAM * 3600);
  q("INSERT INTO event_pic(event_id,user_id,assigned_by,start_at,end_at,status,skor,rincian,catatan) VALUES(?,?,?,?,?,'menunggu',?,?,?)", [$eid, $uid, $ad, $s, $en, $m['skor'], json_encode($m), $cat]);
  audit('admin', $ad, 'pic_tunjuk', 'event_pic', $db->lastInsertId(), "event $eid user $uid skor " . $m['skor'] . ($cat ? ' | ' . $cat : ''));
  notif($uid, 'Penunjukan PIC menunggu konfirmasi', $ev['nama_event'] . ': buka Beranda untuk menerima atau menolak penunjukan.', 'pic');
  out(['status'=>'success']);
case 'pic_revoke':
  $ad = authz('admin'); q("UPDATE event_pic SET status='dicabut' WHERE id=? AND status IN ('menunggu','aktif')", [(int)$in['id']]); audit('admin', $ad, 'pic_cabut', 'event_pic', (int)$in['id']);
  out(['status'=>'success']);
case 'att_admin_list':
  authz('admin');
  $rows = q("SELECT a.id,a.jenis,a.status,a.diajukan_pada,a.diputuskan_pada,a.catatan,a.peran_pemutus,u.nama,e.nama_event,(SELECT nama FROM users WHERE id=a.diputuskan_oleh AND a.peran_pemutus='pic') AS pic FROM attendance_requests a JOIN penugasan p ON p.id=a.penugasan_id JOIN users u ON u.id=p.user_id JOIN events e ON e.id=p.event_id ORDER BY a.id DESC LIMIT 100")->fetchAll();
  out(['status'=>'success','rows'=>$rows,'counts'=>q("SELECT status,COUNT(*) FROM attendance_requests GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR)]);
case 'att_admin_decide':
  $ad = authz('admin'); $er = decide((int)($in['id'] ?? 0), $in['keputusan'] ?? '', $in['alasan'] ?? '', 'admin', $ad);
  $er === null ? out(['status'=>'success']) : fail($er);
case 'pelanggaran_beri':
  $ad = authz('admin'); $j = $in['jenis'] ?? ''; $uid = (int)($in['user_id'] ?? 0);
  if (!isset(JENIS_PELANGGARAN[$j])) fail('Jenis pelanggaran tidak valid');
  if (!q("SELECT 1 FROM users WHERE id=?", [$uid])->fetch()) fail('Kru tidak ditemukan');
  $b = JENIS_PELANGGARAN[$j][1];
  q("INSERT INTO pelanggaran(user_id,jenis,bobot,catatan,dicatat_oleh) VALUES(?,?,?,?,?)", [$uid, $j, $b, trim($in['catatan'] ?? ''), $ad]);
  audit('admin', $ad, 'pelanggaran_beri', 'users', $uid, $j);
  $tot = (int)q("SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=? AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)", [$uid])->fetchColumn();
  notif($uid, 'Peringatan dari admin', JENIS_PELANGGARAN[$j][0] . ' (+' . $b . ' poin). Total poin Anda: ' . $tot, 'peringatan');
  out(['status'=>'success','poin'=>$tot]);
case 'pelanggaran_list':
  authz('admin'); $uid = (int)($_GET['user_id'] ?? 0);
  out(['status'=>'success','rows'=>q("SELECT id,jenis,bobot,catatan,dibuat_pada,(dicatat_oleh IS NULL) AS otomatis FROM pelanggaran WHERE user_id=? ORDER BY id DESC LIMIT 50", [$uid])->fetchAll(),'poin'=>(int)q("SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=? AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)", [$uid])->fetchColumn()]);
case 'pelanggaran_hapus':
  $ad = authz('admin'); q("DELETE FROM pelanggaran WHERE id=?", [(int)($in['id'] ?? 0)]); audit('admin', $ad, 'pelanggaran_hapus', 'pelanggaran', (int)($in['id'] ?? 0));
  out(['status'=>'success']);
case 'akun_vakum':
  $ad = authz('admin'); $uid = (int)($in['user_id'] ?? 0); $al = trim($in['alasan'] ?? '');
  if ($al === '') fail('Alasan vakum wajib diisi');
  $s = (!empty($in['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['sampai'])) ? $in['sampai'] . ' 23:59:59' : null;
  q("UPDATE users SET status_akun='vakum', alasan_akun=?, vakum_sampai=? WHERE id=? AND status_akun IN ('aktif','vakum')", [$al, $s, $uid]);
  q("DELETE FROM auth_sessions WHERE peran='crew' AND ref_id=?", [$uid]);
  audit('admin', $ad, 'akun_vakum', 'users', $uid, $al);
  out(['status'=>'success']);
case 'akun_aktifkan':
  $ad = authz('admin'); $uid = (int)($in['user_id'] ?? 0);
  q("UPDATE users SET status_akun='aktif', alasan_akun=NULL, vakum_sampai=NULL WHERE id=? AND status_akun='vakum'", [$uid]);
  audit('admin', $ad, 'akun_aktifkan', 'users', $uid); notif($uid, 'Akun diaktifkan kembali', 'Akun Anda sudah aktif. Patuhi aturan mitra agar tetap aktif.', 'info');
  out(['status'=>'success']);
case 'pelanggaran_saya':
  $me = authz('crew');
  $rows = q("SELECT jenis,bobot,catatan,dibuat_pada FROM pelanggaran WHERE user_id=? ORDER BY id DESC LIMIT 30", [$me])->fetchAll();
  foreach ($rows as &$x) { $x['label'] = JENIS_PELANGGARAN[$x['jenis']][0] ?? $x['jenis']; } unset($x);
  out(['status'=>'success','rows'=>$rows,'poin'=>(int)q("SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=? AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)", [$me])->fetchColumn()]);
case 'notif_poll':
  $me = authz('crew');
  $rows = q("SELECT id,judul,isi,tipe,dibaca,dibuat_pada FROM notifikasi WHERE user_id=? ORDER BY id DESC LIMIT 30", [$me])->fetchAll();
  out(['status'=>'success','rows'=>$rows,'unread'=>(int)q("SELECT COUNT(*) FROM notifikasi WHERE user_id=? AND dibaca=0", [$me])->fetchColumn(),'max_id'=>(int)q("SELECT COALESCE(MAX(id),0) FROM notifikasi WHERE user_id=?", [$me])->fetchColumn()]);
case 'notif_read':
  $me = authz('crew'); q("UPDATE notifikasi SET dibaca=1 WHERE user_id=?", [$me]); out(['status'=>'success']);
case 'event_detail':
  authz('admin'); $eid = (int)($_GET['event_id'] ?? 0);
  $ev = q("SELECT * FROM events WHERE id=?", [$eid])->fetch(); if (!$ev) fail('Event tidak ditemukan');
  out(['status'=>'success','event'=>$ev,'jenis'=>JENIS_PELANGGARAN,
    'req'=>q("SELECT ed.divisi,ed.kuota,ed.honor,ed.deskripsi,(SELECT COUNT(*) FROM penugasan x WHERE x.event_id=ed.event_id AND x.divisi=ed.divisi AND x.status='diterima') AS terisi FROM event_divisi ed WHERE ed.event_id=? ORDER BY ed.id", [$eid])->fetchAll(),
    'pic'=>q("SELECT ep.id,ep.status,ep.skor,u.nama,u.no_hp FROM event_pic ep JOIN users u ON u.id=ep.user_id WHERE ep.event_id=? AND ep.status IN ('menunggu','aktif')", [$eid])->fetchAll(),
    'crew'=>q("SELECT p.id AS penugasan_id,p.status,p.divisi,p.checkin_gps,p.waktu_checkin,p.waktu_checkout,u.id AS user_id,u.nama,u.no_hp,u.foto_profil,(SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=u.id AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)) AS poin,(SELECT (r_waktu+r_tanggung+r_kerjasama+r_sop)/4 FROM evaluasi WHERE penugasan_id=p.id) AS nilai,(SELECT catatan FROM evaluasi WHERE penugasan_id=p.id) AS catatan_eval FROM penugasan p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.status IN ('diterima','pending') ORDER BY p.divisi,u.nama", [$eid])->fetchAll(),
    'laporan'=>q("SELECT l.id,l.jenis,l.catatan,l.status,l.dibuat_pada,u.nama,pl.nama AS pelapor FROM laporan_pelanggaran l JOIN penugasan p ON p.id=l.penugasan_id JOIN users u ON u.id=l.user_id JOIN users pl ON pl.id=l.pelapor_id WHERE p.event_id=? ORDER BY l.id DESC", [$eid])->fetchAll()]);
case 'pic_roster':
  $me = authz('crew'); if (!picCount($me)) { http_response_code(403); fail('Anda tidak memiliki kewenangan PIC aktif'); }
  out(['status'=>'success','jenis'=>JENIS_PELANGGARAN,'rows'=>q("SELECT p.id AS penugasan_id,p.divisi,u.nama,u.id AS kode,e.nama_event,e.tanggal_event,ev.r_waktu,ev.r_tanggung,ev.r_kerjasama,ev.r_sop,ev.catatan FROM penugasan p JOIN users u ON u.id=p.user_id JOIN events e ON e.id=p.event_id LEFT JOIN evaluasi ev ON ev.penugasan_id=p.id WHERE p.status='diterima' AND p.user_id<>? AND EXISTS(SELECT 1 FROM event_pic ep WHERE ep.event_id=e.id AND ep.user_id=? AND ep.status='aktif' AND (ep.start_at IS NULL OR ep.start_at<=NOW()) AND (ep.end_at IS NULL OR ep.end_at>=NOW())) ORDER BY e.tanggal_event DESC,u.nama LIMIT 150", [$me, $me])->fetchAll()]);
case 'eval_simpan':
  $pid = (int)($in['penugasan_id'] ?? 0);
  $adm = q("SELECT ref_id FROM auth_sessions WHERE token=? AND peran='admin' AND expires_at>NOW()", [$in['token'] ?? ''])->fetch();
  if ($adm) { $peran = 'admin'; $aktor = (int)$adm['ref_id']; } else { $aktor = authz('crew'); $peran = 'pic'; }
  $pg = q("SELECT user_id,event_id FROM penugasan WHERE id=? AND status='diterima'", [$pid])->fetch(); if (!$pg) fail('Penugasan tidak ditemukan');
  if ($peran === 'pic') { if ((int)$pg['user_id'] === $aktor) fail('PIC tidak boleh menilai dirinya sendiri'); if (!picOf($aktor, $pg['event_id'])) { http_response_code(403); fail('Anda tidak berwenang untuk event ini'); } }
  $v = []; foreach (['r_waktu','r_tanggung','r_kerjasama','r_sop'] as $k) { $n = (int)($in[$k] ?? 0); if ($n < 1 || $n > 5) fail('Semua indikator wajib dinilai 1 sampai 5'); $v[] = $n; }
  q("INSERT INTO evaluasi(penugasan_id,dinilai_oleh,peran,r_waktu,r_tanggung,r_kerjasama,r_sop,catatan) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE dinilai_oleh=VALUES(dinilai_oleh), peran=VALUES(peran), r_waktu=VALUES(r_waktu), r_tanggung=VALUES(r_tanggung), r_kerjasama=VALUES(r_kerjasama), r_sop=VALUES(r_sop), catatan=VALUES(catatan), dibuat_pada=NOW()", [$pid, $aktor, $peran, $v[0], $v[1], $v[2], $v[3], substr(trim($in['catatan'] ?? ''), 0, 500)]);
  audit($peran, $aktor, 'evaluasi_simpan', 'penugasan', $pid); notif($pg['user_id'], 'Penilaian kinerja baru', 'Hasil evaluasi event Anda tersedia di Profil > Kinerja dan riwayat kerja.', 'info');
  out(['status'=>'success']);
case 'lapor_pelanggaran':
  $me = authz('crew'); $pid = (int)($in['penugasan_id'] ?? 0); $j = $in['jenis'] ?? '';
  if (!isset(JENIS_PELANGGARAN[$j])) fail('Jenis pelanggaran tidak valid'); if (trim($in['catatan'] ?? '') === '') fail('Uraian kejadian wajib diisi');
  $pg = q("SELECT user_id,event_id FROM penugasan WHERE id=? AND status='diterima'", [$pid])->fetch(); if (!$pg) fail('Penugasan tidak ditemukan');
  if ((int)$pg['user_id'] === $me) fail('PIC tidak boleh melaporkan dirinya sendiri'); if (!picOf($me, $pg['event_id'])) { http_response_code(403); fail('Anda tidak berwenang untuk event ini'); }
  q("INSERT INTO laporan_pelanggaran(penugasan_id,user_id,jenis,catatan,pelapor_id) VALUES(?,?,?,?,?)", [$pid, $pg['user_id'], $j, substr(trim($in['catatan']), 0, 500), $me]);
  audit('pic', $me, 'lapor_pelanggaran', 'penugasan', $pid, $j); out(['status'=>'success']);
case 'laporan_putus':
  $ad = authz('admin'); $id = (int)($in['id'] ?? 0); $ok = ($in['keputusan'] ?? '') === 'setujui';
  $l = q("SELECT l.*,e.nama_event FROM laporan_pelanggaran l JOIN penugasan p ON p.id=l.penugasan_id JOIN events e ON e.id=p.event_id WHERE l.id=? AND l.status='menunggu'", [$id])->fetch();
  if (!$l) fail('Laporan sudah diproses atau tidak ditemukan');
  q("UPDATE laporan_pelanggaran SET status=?, diputus_pada=NOW() WHERE id=?", [$ok ? 'disetujui' : 'ditolak', $id]);
  if ($ok) { $b = JENIS_PELANGGARAN[$l['jenis']][1] ?? 1;
    q("INSERT INTO pelanggaran(user_id,jenis,bobot,catatan,dicatat_oleh) VALUES(?,?,?,?,?)", [$l['user_id'], $l['jenis'], $b, 'Laporan PIC pada ' . $l['nama_event'] . ': ' . $l['catatan'], $ad]);
    notif($l['user_id'], 'Peringatan dari admin', (JENIS_PELANGGARAN[$l['jenis']][0] ?? $l['jenis']) . ' (+' . $b . ' poin) pada ' . $l['nama_event'], 'peringatan'); }
  audit('admin', $ad, $ok ? 'laporan_setuju' : 'laporan_tolak', 'laporan_pelanggaran', $id); out(['status'=>'success']);
case 'kinerja_saya':
  $me = authz('crew');
  $rows = q("SELECT p.id AS penugasan_id,e.nama_event,e.tanggal_event,p.divisi,p.honor_angka,e.honor_angka AS honor_event,p.checkin_gps,ev.r_waktu,ev.r_tanggung,ev.r_kerjasama,ev.r_sop,ev.catatan FROM penugasan p JOIN events e ON e.id=p.event_id LEFT JOIN evaluasi ev ON ev.penugasan_id=p.id WHERE p.user_id=? AND p.status='diterima' ORDER BY e.tanggal_event DESC LIMIT 100", [$me])->fetchAll();
  $today = date('Y-m-d'); $past = 0; $hadir = 0; $hari = [];
  foreach ($rows as &$r) { $r['selesai'] = $r['tanggal_event'] < $today; $r['hadir'] = (int)$r['checkin_gps'] === 1;
    if ($r['selesai']) { $past++; if ($r['hadir']) $hadir++; } if ($r['hadir']) $hari[$r['tanggal_event']] = 1;
    if ($r['r_waktu'] !== null) $r['nilai'] = round(($r['r_waktu'] + $r['r_tanggung'] + $r['r_kerjasama'] + $r['r_sop']) / 4, 1);
    if ($r['honor_angka'] === null) $r['honor_angka'] = $r['honor_event']; }
  unset($r);
  $ev = array_values(array_filter($rows, fn($r) => isset($r['nilai'])));
  $avg = fn($k) => $ev ? round(array_sum(array_column($ev, $k)) / count($ev), 1) : null;
  $poin = (int)q("SELECT COALESCE(SUM(bobot),0) FROM pelanggaran WHERE user_id=? AND dibuat_pada>=DATE_SUB(NOW(),INTERVAL 90 DAY)", [$me])->fetchColumn();
  $rat = $ev ? array_sum(array_column($ev, 'nilai')) / count($ev) : null; $hp = $past ? $hadir * 100 / $past : null; $perf = null;
  if ($rat !== null || $hp !== null) { $bs = ($rat !== null && $hp !== null) ? 0.6 * ($rat / 5 * 100) + 0.4 * $hp : ($rat !== null ? $rat / 5 * 100 : $hp); $perf = (int)max(0, min(100, round($bs - $poin * 2))); }
  $ringkas = ['event'=>count(array_filter($rows, fn($r) => $r['hadir'])),'hari_kerja'=>count($hari),'hadir_persen'=>$hp !== null ? (int)round($hp) : null,'nilai_rata'=>$rat !== null ? round($rat, 1) : null,'performa'=>$perf,'indikator'=>['waktu'=>$avg('r_waktu'),'tanggung'=>$avg('r_tanggung'),'kerjasama'=>$avg('r_kerjasama'),'sop'=>$avg('r_sop')]];
  if (!empty($_GET['ringkas'])) out(['status'=>'success','ringkas'=>$ringkas,'poin'=>$poin]);
  out(['status'=>'success','ringkas'=>$ringkas,'riwayat'=>$rows,'catatan'=>array_values(array_map(fn($r) => ['event'=>$r['nama_event'],'tanggal'=>$r['tanggal_event'],'catatan'=>$r['catatan']], array_filter($rows, fn($r) => !empty($r['catatan'])))),'poin'=>$poin]);
case 'pic_kandidat':
  authz('admin'); $eid = (int)($_GET['event_id'] ?? 0);
  $rows = q("SELECT u.id,u.nama,p.divisi,(SELECT ep.status FROM event_pic ep WHERE ep.event_id=p.event_id AND ep.user_id=u.id AND ep.status IN ('menunggu','aktif') LIMIT 1) AS status_pic FROM penugasan p JOIN users u ON u.id=p.user_id WHERE p.event_id=? AND p.status='diterima' AND u.status_akun='aktif' ORDER BY u.nama", [$eid])->fetchAll();
  foreach ($rows as &$r) { $r += picMetrik($r['id'], $eid); } unset($r);
  usort($rows, fn($a, $b) => $b['skor'] <=> $a['skor']);
  out(['status'=>'success','crew'=>$rows,'standar'=>PIC_STANDAR]);
case 'pic_jawab':
  $me = authz('crew'); $id = (int)($in['id'] ?? 0); $ok = ($in['keputusan'] ?? '') === 'terima'; $al = trim($in['alasan'] ?? '');
  if (!$ok && $al === '') fail('Alasan penolakan wajib diisi');
  if (!q("SELECT 1 FROM event_pic WHERE id=? AND user_id=? AND status='menunggu'", [$id, $me])->fetch()) fail('Penunjukan tidak ditemukan atau sudah diproses');
  q("UPDATE event_pic SET status=?, dijawab_pada=NOW(), alasan_tolak=? WHERE id=?", [$ok ? 'aktif' : 'ditolak', $ok ? null : substr($al, 0, 250), $id]);
  audit('crew', $me, $ok ? 'pic_terima' : 'pic_tolak', 'event_pic', $id, $al); out(['status'=>'success']);
default: fail('Action tidak dikenal');
}
