# Changelog — GwiGwi Social Card

## 1.19.0 — 2026-12-25
- Tab **Log**: status posting semua artikel per media sosial, dengan filter gagal, link ke post, dan riwayat lengkap per artikel
- Tombol **Coba lagi** untuk satu media sosial saja; yang sudah terbit tidak ikut terkirim. Kiriman yang koneksinya terputus dicek dulu supaya tidak dobel
- **Musik latar story**: unggah beberapa MP3 di tab Story & video, dipakai bergiliran acak di story Instagram & Facebook. Bisa juga untuk video TikTok (tab Zernio → Musik latar sendiri)
- **Utas Threads**: artikel listicle di Threads (lewat Postiz) jadi post berantai, satu balasan per poin dengan gambar dan isi singkatnya
- Hasil yang tidak diketahui sekarang berstatus "Belum diketahui" dengan tombol **Cek lagi**
- Perbaikan: percobaan otomatis ke n8n setelah "Kirim ulang" gagal sekarang benar-benar jalan

## 1.18.1 — 2026-12-25
- Featured image **AVIF** (dan HEIC) dibaca lewat Imagick kalau GD di server tidak mendukungnya. Sebelumnya artikelnya gagal diposting
- `wp-cron.php` yang dibuka lewat web tidak lagi mengubah video menjadi gambar statis: pekerjaannya dikembalikan ke cron server

## 1.18.0 — 2026-12-25
- Halaman pengaturan dibagi menjadi **tab**: Umum, Desain, Story & video, Postiz, Zernio, n8n, Update. Save tetap menyimpan semua tab
- **Kirim otomatis saat artikel terbit** dipindah dari bagian n8n ke tab Umum, karena berlaku untuk semua jalur
- Tab Umum menampilkan jalur tiap media sosial, dan memperingatkan kalau website lain masih memakai workflow n8n milik GwiGwi
- Secret key n8n disembunyikan, dengan tombol Tampilkan

## 1.17.1 — 2026-12-25
- Server yang mematikan `exec()` di PHP web: tombol **Kirim ulang**, **Kirim story sekarang**, **Kirim ke TikTok**, dan **Preview** video sekarang diproses lewat WP-Cron (PHP CLI), jadi hasilnya tetap video
- Status ffmpeg di pengaturan memeriksa kondisi cron yang sebenarnya, jadi tidak lagi menampilkan peringatan keliru
- Server yang ffmpeg-nya sudah jalan di PHP web tidak berubah

## 1.17.0 — 2026-12-25
- **Pilihan template desain per website** (dropdown di pengaturan): GwiGwi, **Ryokotomo**, dan **TodayKpop**. Kalau belum dipilih, ditentukan dari domain
- Template Ryokotomo (merah) dan TodayKpop (biru): logo di tengah atas, judul kapital di kotak warna per baris, ringkasan kecil di bawahnya. Berlaku untuk feed, slide carousel, story, dan video TikTok

## 1.16.0 — 2026-12-25
- **Instagram, Facebook Page & Threads lewat Postiz** (self-hosted), termasuk carousel dan story, sebagai pengganti n8n. Website lain bisa memakai plugin ini tanpa n8n
- Akun Postiz dipilih dari daftar, dengan template caption sendiri untuk tiap platform
- Dicoba ulang otomatis saat Postiz tidak bisa dihubungi, dengan pengecekan supaya tidak posting ganda
- Tombol "Kirim ke Instagram, Facebook, Threads saja" di kotak Social Card
- Akun Zernio harus dipilih sendiri dan tidak lagi ditebak, supaya artikel tidak masuk ke akun website lain
- Peringatan di pengaturan kalau website selain GwiGwi masih memakai overlay GwiGwi

## 1.15.0 — 2026-12-25
- **TikTok jadi video 9:16 seperti Story Instagram**: foto bergerak, overlay, judul dan ringkasan, ditambah musik. Format lama (foto / carousel) masih bisa dipilih
- Teks dan label dinaikkan khusus untuk TikTok supaya tidak tertutup caption dan tombolnya; jaraknya bisa diatur
- Tombol "Preview TikTok" di kotak Social Card
- Tanpa ffmpeg, TikTok otomatis memakai gambar 9:16

## 1.14.0 — 2026-12-24
- **Pilihan musik TikTok**: otomatis dari TikTok, acak dari lagu tren (bisa per genre), acak dari lagu yang dicentang, atau tanpa musik
- Daftar 100 lagu tren per negara (bawaan: Indonesia) bisa didengarkan langsung di pengaturan
- Lagu yang baru dipakai dihindari, dan judul lagunya tercatat di Riwayat
- Pengaturan "Musik otomatis" dari versi 1.13 tetap berlaku

## 1.13.0 — 2026-12-24
- **TikTok**: artikel diposting sebagai foto, listicle sebagai carousel foto, lewat Zernio (zernio.com). Bisa langsung terbit atau masuk sebagai draft ke inbox TikTok
- **Pinterest lewat Zernio**: alternatif jalur n8n, tanpa app Pinterest sendiri. Pilih board langsung di pengaturan. Satu pin = satu gambar
- Pengiriman Zernio tidak tergantung n8n: dikirim langsung dari WordPress, diulang otomatis saat gangguan, dan hasil + link-nya tampil di Riwayat
- Template caption TikTok dan deskripsi pin bisa diubah; hashtag diambil dari tag artikel
- Tombol "Kirim ke TikTok & Pinterest saja" di kotak Social Card
- Percobaan ulang ke n8n memakai gambar yang sudah ada, tidak membuat gambar baru
- n8n tidak dipanggil lagi kalau tidak ada target feed yang memakainya

## Workflow n8n 2.2.0 — 2026-12-16
- Caption bisa ditulis lewat router Claude (mis. Classai): kolom baru `claude_base_url` di ⚙️ CONFIG; kosong = API resmi Anthropic
- Lewat router, Claude diminta menjawab JSON biasa (tanpa tool); balasan format OpenAI (`choices`) juga bisa dibaca

## 1.12.1 — 2026-12-04
- Featured image yang sudah diubah GwiGwi Paraphraser menjadi kanvas 1200×675 berlatar blur (gambar asli < 1200 px) kini otomatis diganti gambar aslinya untuk kartu feed, story, dan carousel. Rasio foto jadi benar dan tidak ada blur ganda
- Filter `gwsc_original_id` untuk plugin lain

## 1.12.0 — 2026-12-02
- Foto kartu feed, story, dan sampul carousel kini bisa memakai foto khusus artikel (meta `_gwsc_photo_id`) alih-alih featured image
- Dipakai GwiGwi Paraphraser (v1.34+) untuk listicle anime: kolase portrait 1080×1350 dari cover anime, tanpa teks, sehingga pas dengan template 4:5
- Filter `gwsc_photo_id` untuk plugin lain

## 1.11.0 — 2026-11-30 (workflow n8n 2.1.0)
- **Carousel listicle**: artikel dengan subjudul H2/H3 bernomor diposting sebagai carousel (sampul + 1 slide per poin) ke Instagram, Threads, Facebook Page (beberapa foto) dan Pinterest (carousel pin maks 5 kartu)
- Slide poin memakai template baru `overlay-slide.png`: foto dari gambar pertama di bawah subjudul, judul artikel dalam kotak merah, judul poin rata bawah
- Sampul khusus Pinterest dengan tombol "Baca di gwigwi.com"
- Pengaturan "Carousel listicle", pilihan per artikel (otomatis/selalu/jangan) dan tombol Preview carousel
- Caption Claude mengajak pembaca swipe bila postingan berupa carousel

## 1.10.0 — 2026-11-30
- Foto portrait/kotak (1:1, 3:4, 2:3, 9:16; 4:5 di story) tidak lagi dipotong atau dikecilkan: tampil utuh selebar/setinggi kanvas dengan latar blur
- Mode penuh (crop) hanya untuk foto yang rasionya hampir pas (toleransi default 3%, sebelumnya 12%)
- Berlaku untuk gambar feed dan story; foto landscape tidak berubah

## 1.9.2 — 2026-11-28
- Kolom token GitHub tidak lagi terisi otomatis oleh browser (password diabaikan)
- Token ditolak (401) → cek update otomatis dicoba tanpa token

## 1.9.1 — 2026-11-28
- Cek update menampilkan penyebab gagal (DNS, HTTP, batas akses API)
- Jalur cadangan lewat raw.githubusercontent.com bila API GitHub gagal/terbatas

## 1.9.0 — 2026-11-28
- Update otomatis dari **GitHub Releases** (notifikasi "Update now" & auto-update di dashboard WordPress)
- Mendukung repo private lewat token GitHub (opsional)

## 1.8.0 — 2026-11-28
- Update otomatis dari file JSON di server sendiri

## 1.7.0 — 2026-11-28
- Antrean story terjadwal (interval & jam aktif), tombol "Kirim story sekarang"
- Story dari antrean tidak memanggil Claude (tanpa biaya AI)

## 1.6.0 — 2026-11-28
- 6 variasi gerak story: zoom in/out, geser kiri/kanan/atas/bawah, atau acak

## 1.5.1 — 2026-11-28
- Pembuatan story video hemat memori (cocok untuk server LiteSpeed/CyberPanel)

## 1.5.0 — 2026-11-28
- Story video 9:16 (10 detik) untuk Instagram & Facebook Page
- Mode Feed / Story per platform

## 1.4.0 — 2026-11-26
- Pinterest

## 1.3.0 — 2026-11-26
- Kirim ulang otomatis bila n8n tidak terjangkau

## 1.2.0 — 2026-11-26
- Foto non-4:5 tampil utuh dengan latar blur

## 1.1.0 — 2026-11-26
- Facebook Page

## 1.0.0 — 2026-11-26
- Rilis awal: gambar 1080×1350 dari template, kirim ke n8n (Instagram & Threads)
