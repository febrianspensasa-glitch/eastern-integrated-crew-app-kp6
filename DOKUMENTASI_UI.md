# Design system dan motion — Eastern Integrated
File bersama: `ui.css` (token, tombol, kartu, input, modal, toast, skeleton, sidebar, bottom nav, reduced-motion) dan `ui.js` (objek `UI`).
Token durasi: hover 160 ms, tekan 120 ms, modal 240 ms, kartu 280 ms, halaman 240 ms, count-up 650-700 ms. Easing: cubic-bezier(.22,.61,.36,1). Hanya transform dan opacity yang dianimasikan.
API `UI`: `toast(msg,type)`, `confirm(msg)`, `prompt(msg)` (dialog khusus, async), `countUp/countText`, `watch(ids)` (render hemat + animasi masuk sekali), `skel(id,n,h)`, `empty(judul,desc)`, `check()` (centang animasi), `collapse()` (sidebar admin).
Atribut: `data-v="required,phone,email,pin,pinreq,match"` untuk validasi real-time, `data-count` untuk angka count-up, `data-enter="fungsi"` untuk Enter.
Semua `post()` melewati penghitung permintaan: tombol `.btn` menampilkan spinner dan klik ganda diblokir sampai API selesai.
