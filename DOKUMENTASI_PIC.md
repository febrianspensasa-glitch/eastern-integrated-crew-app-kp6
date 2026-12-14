# PIC dan Validasi Presensi — Eastern Integrated
Alur: Admin menunjuk PIC (halaman Presensi & Honor) -> kru mengajukan check-in/check-out (waktu dari server) -> PIC memverifikasi di menu Validasi (hanya muncul bila PIC aktif) -> status tampil di kru dan Admin.
Status pengajuan: menunggu, disetujui, ditolak. Check-out hanya bisa diajukan setelah check-in disetujui.

## Endpoint baru (token dikirim di body JSON atau ?token=)
| Action | Metode | Otorisasi | Fungsi |
|---|---|---|---|
| login / admin_login | POST | publik | sekarang mengembalikan `token` (30 hari) |
| crew_presensi | GET | crew | penugasan diterima + riwayat presensi + `is_pic` |
| att_submit | POST | crew | ajukan check-in/check-out (`penugasan_id`, `jenis`) |
| pic_pending | GET | crew + PIC aktif | daftar pengajuan dalam cakupan event PIC (`status`) |
| pic_decide | POST | crew + PIC aktif | `id` atau `ids[]`, `keputusan` setujui/tolak, `alasan` wajib untuk tolak |
| pic_candidates / pic_list | GET | admin | kandidat PIC per event / daftar penunjukan |
| pic_assign / pic_revoke | POST | admin | tunjuk / cabut PIC |
| att_admin_list / att_admin_decide | GET/POST | admin | monitoring dan keputusan langsung Admin |
Diubah: `checkin_gps` dinonaktifkan (diganti alur pengajuan). Audit: tabel `audit_logs`.
