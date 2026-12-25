# Panduan Setup — GwiGwi Auto Post (Feed + Story: Instagram, Facebook Page, Threads & Pinterest)

Alurnya: **WordPress** (artikel terbit → gambar dibuat dari template) → **n8n** (Claude menulis caption → posting ke Instagram, Threads, Facebook Page & Pinterest) → hasilnya dilaporkan balik ke kotak **Social Card** di editor WordPress.

Waktu setup: sekitar 30–45 menit, dan hanya perlu sekali.

---

## 1. Pasang plugin di WordPress

1. **Plugins → Add New → Upload Plugin**, lalu pilih `gwigwi-social-card.zip`, **Install**, dan **Activate**.
2. Buka **Settings → GwiGwi Social Card**.
3. Klik **Preview gambar (artikel terbaru)** dan cek hasilnya. Kalau posisi atau ukuran teks perlu digeser, ubah di bagian "Area teks", lalu **Save** dan preview lagi.
4. Salin **Secret key**, nanti dipakai di n8n.

> Template, font Open Sauce Sans, ukuran 44, dan posisi teks sudah disetel sesuai desain Anda. Overlay bisa diganti kapan saja lewat tombol "Ganti overlay…".

---

## 2. Siapkan akun Instagram

- Akun @gwigwicom harus bertipe **Professional** (Business atau Creator). Cek di aplikasi Instagram: **Settings → Account type and tools**.
- App Meta harus dimiliki oleh **business portfolio** (Meta Business). Tab "API setup with Unified login" hanya muncul kalau syarat ini terpenuhi.

## 3. Token Instagram (API setup with Unified login)

App Meta baru sekarang memakai **Unified login**. Menu lama "API setup with Instagram login" sudah tidak tersedia. Token dari cara ini **tidak kedaluwarsa**.

1. Dashboard app → **Use cases** → **Manage messaging & content on Instagram** → **Customize** → pilih **API setup with Unified login**.
2. Di bagian **1. Configure your app**, klik **Create new configuration**, lalu **Use this configuration**. Pastikan permission `instagram_content_publish` ikut, dan *Expiration* tertulis **Never**.
3. Di **Redirect URL**, isi `https://gwigwi.com/` lalu **Save**. Kita tidak memakai login flow, tapi kolom ini wajib diisi.
4. Klik **Add account** dan undang akun Instagram @gwigwicom sebagai **Instagram Tester**.
5. Terima undangannya lewat **Instagram versi web** (instagram.com): **Settings → Website permissions → Apps and websites → Tester Invites → Accept**. Setelah itu akun muncul di tabel dashboard.
6. Klik **Generate token**, selesaikan login, lalu **langsung salin tokennya**. Token hanya ditampilkan sekali, jadi simpan di tempat aman.
7. Ambil **Instagram account ID**: buka URL ini di browser (ganti `TOKEN`):
   ```
   https://graph.facebook.com/v26.0/me/assigned_instagram_accounts?access_token=TOKEN
   ```
   Salin nilai **`id`** milik akun gwigwicom.

> Selama app masih *Development mode*, posting ke akun tester (akun Anda sendiri) tetap bisa. App Review tidak diperlukan.

## 4. Token Threads

1. Masih di developers.facebook.com, buat app baru dengan use case **"Access the Threads API"**. Kalau Meta mengizinkan use case ini ditambahkan ke app Instagram tadi, boleh juga digabung.
2. **Use cases → Access the Threads API → Customize/Permissions**, lalu pastikan `threads_basic` dan `threads_content_publish` aktif.
3. **App roles → Roles → Add People → Threads Tester**, lalu masukkan username Threads @gwigwicom.
4. Terima undangannya di aplikasi Threads: **Settings → Account → Website permissions → Invites → Accept**.
5. Kembali ke **Use cases → Access the Threads API → Settings**, gulir ke **User Token Generator**, klik **Generate access token** untuk akun tester tadi, lalu salin tokennya.
6. Ubah jadi token **long-lived (60 hari)**: buka URL ini di browser (ganti `APP_SECRET` dengan Threads App Secret di **Settings → Basic** atau di halaman use case Threads, dan `TOKEN` dengan token tadi):
   ```
   https://graph.threads.com/access_token?grant_type=th_exchange_token&client_secret=APP_SECRET&access_token=TOKEN
   ```
   Salin `access_token` dari hasilnya. Kalau muncul error karena token sudah long-lived, pakai saja token dari langkah 5.

## 4b. Token Facebook Page

Anda harus Admin (atau punya akses penuh) di Facebook Page GwiGwi.

1. Di app Meta yang sama (atau app baru tipe Business), tambahkan use case **"Manage everything on your Page"**. Pastikan permission `pages_show_list`, `pages_manage_posts`, dan `pages_read_engagement` aktif.
2. Buka **Graph API Explorer**: `developers.facebook.com/tools/explorer`
   - **Meta App**: pilih app tadi.
   - **User or Page**: pilih *User Token*.
   - **Permissions**: tambahkan `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`.
   - Klik **Generate Access Token**, login, lalu pilih Page GwiGwi saat ditanya.
3. Ubah jadi **long-lived user token**. Buka di browser (App ID dan App Secret ada di **App settings → Basic**):
   ```
   https://graph.facebook.com/v25.0/oauth/access_token?grant_type=fb_exchange_token&client_id=APP_ID&client_secret=APP_SECRET&fb_exchange_token=TOKEN_DARI_EXPLORER
   ```
   Salin `access_token` dari hasilnya.
4. Ambil **Page ID** dan **Page token**:
   ```
   https://graph.facebook.com/v25.0/me/accounts?access_token=LONG_LIVED_USER_TOKEN
   ```
   Cari Page GwiGwi, lalu salin **`id`** (Page ID) dan **`access_token`** (Page token).
5. Cek token di **Access Token Debugger** (`developers.facebook.com/tools/debug/accesstoken`). Bagian *Expires* harus **Never**. Page token yang diambil dari long-lived user token tidak kedaluwarsa, jadi tidak perlu di-refresh.

---

## 5. Import workflow ke n8n

> Workflow versi **2.0.0** ke atas: semua token cukup diisi di node **⚙️ CONFIG**. Node ini tidak pernah ditimpa saat workflow diperbarui otomatis (lihat bagian 10).

1. Buka `n8n.thomm.my.id` → **Create Workflow** → menu **⋯ → Import from File**, lalu pilih `gwigwi-n8n-workflow.json`.
2. Buka node **⚙️ CONFIG** dan isi:
   | Kolom | Isi |
   |---|---|
   | `secret` | Secret key dari WordPress (langkah 1.4) |
   | `anthropic_api_key` | API key dari console.anthropic.com, **atau** API key router (mis. Classai) |
   | `claude_base_url` | Kosong = API resmi Anthropic. Classai: `https://router.classai.id` |
   | `claude_model` | Opsional. Kalau memakai router, isi nama model versi router (sama dengan yang dipakai di GwiGwi Paraphraser) |
   | `ig_user_id` | `id` dari langkah 3.7 |
   | `ig_access_token` | Token Instagram dari langkah 3.6 |
   | `threads_access_token` | Token Threads dari langkah 4.6 |
   | `fb_page_id` | Page ID dari langkah 4b.4 |
   | `fb_page_token` | Page token dari langkah 4b.4 |
   | `caption_language` | Default `Bahasa Indonesia` |
3. **Save**, lalu **Publish/Activate** workflow (toggle di kanan atas).
4. Buka node **Webhook WordPress** dan salin **Production URL**. Seharusnya `https://n8n.thomm.my.id/webhook/gwigwi-social`.

## 6. Sambungkan WordPress ↔ n8n

1. Di WordPress **Settings → GwiGwi Social Card**, pastikan **URL webhook n8n** sama dengan Production URL tadi, lalu **Save**.
2. Klik **Tes koneksi ke n8n**. Harus muncul "✅ n8n merespons OK".
3. Uji coba: buka artikel yang sudah terbit dan punya featured image, lalu klik **Kirim sekarang** di kotak **Social Card (IG & Threads)**. Dalam ±1 menit, riwayat di kotak itu akan menampilkan ✅ Instagram, ✅ Threads, dan ✅ Facebook, lengkap dengan link ke postingannya.

Setelah itu semuanya otomatis: setiap artikel baru terbit, ±20 detik kemudian langsung diposting.

---

## 7. Pinterest

### 7a. Daftarkan app di Pinterest
1. Akun Pinterest GwiGwi sebaiknya bertipe **Business** (gratis; ubah di Settings → Account management).
2. Buka **developers.pinterest.com → My apps → Connect app**. Isi nama app, deskripsi, website `https://gwigwi.com`, dan URL kebijakan privasi (misalnya halaman Privacy Policy gwigwi.com). Lalu ajukan.
3. Tunggu persetujuan **Trial access**, biasanya beberapa hari. Statusnya terlihat di halaman My apps.
4. Setelah disetujui, buka app → **Configure**:
   - Salin **App ID** dan **App secret key**.
   - Di **Redirect URIs**, tambahkan persis: `https://n8n.thomm.my.id/webhook/pinterest`

### 7b. Isi CONFIG lalu hubungkan akun
1. Di node **⚙️ CONFIG**, isi `pinterest_app_id` dan `pinterest_app_secret`, lalu **Save** dan **Publish** workflow.
2. Buka di browser: **`https://n8n.thomm.my.id/webhook/pinterest`**, klik **Hubungkan Pinterest**, login, lalu **Allow**.
3. Akan muncul halaman **"✅ Pinterest tersambung"** berisi daftar board beserta ID-nya. Salin ID board tujuan (misalnya board "GwiGwi News") ke `pinterest_board_id` di ⚙️ CONFIG, lalu **Save** dan **Publish** lagi.
4. Selesai. Mulai sekarang setiap artikel juga dibuat jadi pin (gambar template + judul SEO + deskripsi + link ke artikel). Token diperbarui otomatis tiap 7 hari.

> **Penting: Trial vs Standard access.** Selama app masih *Trial*, pin yang dibuat lewat API **hanya terlihat oleh Anda**. Supaya pin tampil publik, ajukan **Standard access** di halaman app. Pinterest meminta video demo yang menunjukkan alur login (OAuth) dan pembuatan pin. Rekam layar saat: membuka `/webhook/pinterest` → klik Hubungkan → halaman izin Pinterest → halaman sukses → publish/kirim ulang artikel di WordPress → pin muncul di board.

- Menonaktifkan Pinterest: kosongkan `pinterest_board_id`.
- Kalau muncul error 401 atau token di riwayat WordPress: buka lagi `/webhook/pinterest` dan hubungkan ulang.

---

## 8. Story Instagram & Facebook (video 9:16)

1. **Pasang ffmpeg di server gwigwi.com** (sekali saja, lewat SSH):
   ```
   apt install -y ffmpeg
   ```
   Di **Settings → GwiGwi Social Card → Story**, statusnya harus "✅ Ditemukan". Kalau ffmpeg tidak ada (atau fungsi PHP `exec()` dimatikan hosting), story tetap dibuat sebagai **gambar statis**.
2. Di bagian **Posting ke mana**, centang sesuai kebutuhan:
   - Instagram: ☑ Feed, ☑ Story (boleh salah satu atau keduanya)
   - Facebook Page: ☑ Feed, ☑ Story
   - Threads, Pinterest
3. Klik **Preview story** untuk melihat hasil video 10 detik dari artikel terbaru.
4. Workflow n8n tidak perlu diubah lagi, karena mode dibaca otomatis dari WordPress.

**Batasan story (dari platform, bukan plugin):**
- Link sticker tidak bisa dipasang lewat API, jadi CTA-nya berupa teks di gambar ("Full story in the bio").
- Story Instagram lewat API hanya untuk akun **Business** (bukan Creator).
- Story hilang setelah 24 jam. Riwayat di WordPress menampilkan ✅ IG Story / ✅ FB Story tanpa link.
- Video story diproses dulu oleh Instagram (±1 menit) sebelum terbit.

**Antrean story (jadwal otomatis):**
- Di bagian **Story → Jadwal story**, centang **Aktifkan antrean story**. Atur interval (default **30 menit**) dan jam aktif (default **07–22**).
- Saat artikel terbit, **feed langsung terkirim**, sedangkan story masuk antrean dan dikirim **satu per satu** sesuai interval, hanya di jam aktif.
- Story dari antrean **tidak memanggil Claude** (tanpa biaya AI), karena story memang tidak memakai caption.
- Daftar antrean dan perkiraan jam kirim tampil di halaman pengaturan. Di editor artikel ada info "🕒 Story dalam antrean" dan tombol **Kirim story sekarang** untuk melewati antrean.
- Antrean diproses WP-Cron tiap 5 menit. Supaya tepat waktu, pasang cron job server tiap 1–5 menit (lihat bagian "Kalau ada masalah" → WP-Cron).

**Isi story:** foto bergerak pelan (latar blur kalau foto landscape), judul muncul dengan animasi, lalu ringkasan berita (excerpt / meta description Yoast / awal artikel) yang otomatis dipotong sesuai ruang.

---

## 9. Update plugin otomatis (GitHub)

- Kode plugin ada di **github.com/txdvil/gwigwi-social-card** (public, tanpa token/secret).
- Setiap versi baru terbit sebagai **GitHub Release** berisi `gwigwi-social-card.zip`. Release dibuat otomatis oleh GitHub Actions saat versi plugin dinaikkan di branch `main`.
- WordPress mengecek rilis terbaru sekitar 2× sehari, lalu menampilkan **Update now** di halaman Plugins dan Dashboard → Updates.
- Aktifkan **Enable auto-updates** di baris plugin supaya versi baru terpasang sendiri.
- Ingin cek saat itu juga: klik **Cek update sekarang** di bawah nama plugin (halaman Plugins).
- Repo dijadikan private? Isi **Token GitHub** (fine-grained, akses *Contents: Read* ke repo ini) di Settings → GwiGwi Social Card → Update plugin.

---

## 10. Update workflow n8n otomatis (GwiGwi — Updater)

Workflow **GwiGwi — Updater** mengecek GitHub setiap hari jam 04.17, lalu memperbarui workflow utama kalau ada versi baru.

**Yang dipertahankan saat update:** isi node **⚙️ CONFIG** (token & secret), token hasil refresh (Threads, Pinterest), dan URL webhook. **Yang diperbarui:** semua node lain, termasuk pengaturan bawaan di node *Siapkan config*. Versi lama otomatis disimpan sebagai workflow **backup (nonaktif)**.

### Pemasangan (sekali saja)
1. **Workflow utama v2.0.0:** kalau workflow Anda masih versi lama (CONFIG berisi semua pengaturan), impor `gwigwi-n8n-workflow.json` terbaru, isi **⚙️ CONFIG**, **Publish**, lalu hapus atau nonaktifkan workflow lama. Ini impor manual yang terakhir.
2. **Buat API key n8n:** n8n → **Settings → n8n API → Create an API key**, lalu salin key-nya.
3. **Catat ID workflow utama:** buka workflow utama dan lihat URL-nya, misalnya `n8n.thomm.my.id/workflow/AbCdEf123`. ID-nya `AbCdEf123`.
4. **Impor `gwigwi-n8n-updater.json`**, buka node **⚙️ UPDATER CONFIG**, isi `n8n_api_key` dan `workflow_id`, lalu **Save**.
5. **Publish/Activate** workflow Updater.
6. **Uji:** di Updater, klik node **Update sekarang (manual)** → **Execute workflow**. Hasilnya harus "✅ Sudah versi terbaru (2.0.0)".

### Sehari-hari
- Tidak ada yang perlu dilakukan. Saat saya merilis versi baru, Updater memasangnya dalam ≤24 jam.
- Mau langsung: buka Updater → **Update sekarang (manual)** → Execute.
- Hasil setiap pengecekan terlihat di **Executions** milik Updater (node terakhir berisi teks ✅/❌).

### Kalau update bermasalah
- Buka daftar workflow, cari **"… — backup vX.Y.Z (tanggal)"**. Nonaktifkan workflow utama, lalu **Publish** backup tersebut. Atau kabari saya untuk perbaikan cepat.
- "Node ⚙️ CONFIG versi lama": workflow utama belum versi 2.0.0. Lakukan langkah pemasangan nomor 1.
- Error 401 dari n8n API: API key salah atau sudah dihapus.
- Gagal di langkah "Publish ulang": buka workflow utama lalu klik **Publish** manual.

---

## 11. Carousel untuk artikel listicle

Artikel listicle otomatis diposting sebagai **carousel**: slide 1 = gambar feed biasa (sampul), lalu 1 slide per poin.

- **Dikenali dari** subjudul H2/H3 bernomor ("1. …", "2) …", "#3 …"), minimal 3 poin (bisa diubah di Settings → GwiGwi Social Card → Carousel listicle).
- **Foto tiap slide** = gambar pertama di bawah subjudul poin itu. Kalau poin tidak punya gambar, dipakai featured image. Pakai gambar minimal lebar 1080 px supaya tajam.
- **Isi slide**: template `overlay-slide.png`, judul artikel kecil dalam kotak merah (maks 2 baris), lalu judul poin (maks 3 baris, rata bawah di atas footer).
- **Instagram / Threads / Facebook Page**: maks 10 slide (sampul + 9 poin pertama). Facebook diposting sebagai postingan beberapa foto.
- **Pinterest**: carousel pin maks 5 kartu (sampul + 4 poin pertama). Sampul untuk Pinterest memakai tombol **"Baca di gwigwi.com"** (link di Pinterest bisa diklik); bisa dimatikan atau diubah teksnya di pengaturan.
- **Per artikel**: di kotak Social Card pilih *Otomatis / Selalu carousel / Gambar tunggal saja*, dan klik **Preview carousel** untuk melihat semua slide sebelum terbit.
- Caption Claude otomatis mengajak pembaca menggeser (swipe). Tetap satu panggilan Claude per artikel.

---

## 12. Memakai router Claude (mis. Classai)

Caption bisa ditulis lewat router yang mendukung format Anthropic Messages (`/v1/messages`), misalnya Classai, bukan API resmi Anthropic.

1. Buka workflow utama → node **⚙️ CONFIG**.
2. Ganti / tambahkan baris berikut (di dalam `const CONFIG = { … }`):
   ```js
   anthropic_api_key: 'API_KEY_CLASSAI',
   claude_base_url: 'https://router.classai.id',
   claude_model: 'NAMA_MODEL_DI_CLASSAI',
   ```
3. **Save** lalu **Publish**. Klik **Kirim ulang** di satu artikel uji coba dan cek tab **Executions**.

Lewat router, Claude diminta menjawab dalam JSON biasa (bukan lewat *tool*), karena router belum tentu meneruskan fitur tool. Hasil caption tetap sama. Untuk kembali ke API resmi: kosongkan `claude_base_url` dan isi lagi API key Anthropic.

---

## 13. TikTok & Pinterest lewat Zernio

Jalur ini tidak memakai n8n: WordPress mengirim langsung ke [Zernio](https://zernio.com).

1. Di **zernio.com**, sambungkan akun TikTok dan Pinterest (2 akun pertama gratis).
2. Buka **zernio.com/dashboard/api-keys → Create API key**, lalu salin key-nya (hanya ditampilkan sekali).
3. Di WordPress **Settings → GwiGwi Social Card → Zernio**, tempel API key, lalu **Save**. Daftar akun dan board dimuat otomatis.
4. Pilih akun TikTok, akun Pinterest, dan **board** tujuan. Ubah **Pinterest → Kirim lewat** menjadi **Zernio**.
5. Di **Posting ke mana**, centang **TikTok** (dan **Pinterest**), lalu **Save**.
6. Uji di satu artikel yang sudah terbit: kotak **Social Card → Kirim ke TikTok & Pinterest saja**. Hasilnya muncul di Riwayat ±3 menit kemudian.

- Kalau Pinterest dipindah ke Zernio, n8n otomatis tidak lagi membuat pin, jadi tidak ada pin ganda.
- Format TikTok: *Video 9:16 seperti Story* (bawaan, butuh ffmpeg seperti story) atau *Foto / carousel*. Videonya terbit di feed; API TikTok tidak bisa posting ke Story.
- TikTok: maks 15 post per 24 jam. Kelebihannya ditahan Zernio lalu terbit sendiri.
- Pinterest lewat Zernio: satu gambar per pin. Carousel pin hanya lewat n8n.
- Caption memakai template (bukan AI). Kode: `{judul}` `{ringkasan}` `{hashtag}` `{situs}` `{url}`.
- Musik TikTok (Settings → Zernio → TikTok → Musik): *Otomatis*, *Acak dari lagu tren*, *Acak dari lagu yang saya centang*, atau *Tanpa musik*. Lagunya dari Commercial Music Library; lagu populer di luar daftar itu hanya bisa dipasang lewat aplikasi TikTok (pakai cara posting Draft).
- API key juga bisa ditaruh di `wp-config.php`: `define( 'GWSC_ZERNIO_KEY', 'sk_...' );`

---

## 14. Instagram, Facebook & Threads lewat Postiz (tanpa n8n)

1. Di Postiz, sambungkan akun Instagram, Facebook Page, dan Threads website itu (**Add Channel**). Satu Postiz bisa menampung akun semua website; pakai **group** supaya rapi.
2. Di Postiz **Settings → Public API**, salin API key. Key yang sama bisa dipakai di semua website.
3. Di WordPress **Settings → GwiGwi Social Card → Postiz**, isi alamat Postiz dan API key, lalu **Save**.
4. Pilih akun untuk tiap platform, ubah **Kirim lewat** menjadi **Postiz**, lalu **Save** lagi.
5. Di **Posting ke mana**, centang platform yang dipakai. Kolom webhook n8n boleh kosong.
6. Di website selain GwiGwi, ganti overlay feed, slide carousel, dan story dengan desain website itu.

- Kalau banyak artikel per jam, naikkan `API_LIMIT` di pengaturan (env) Postiz.
- API key juga bisa ditaruh di `wp-config.php`: `define( 'GWSC_POSTIZ_KEY', '...' );`

---

## Fitur di editor artikel (kotak "Social Card")

- **Teks di gambar**: isi kalau ingin teks berbeda dari judul (misalnya versi lebih pendek atau lebih menarik).
- **Jangan posting otomatis**: centang sebelum Publish untuk artikel yang tidak ingin dibagikan.
- **Carousel**: Otomatis / Selalu carousel / Gambar tunggal saja, plus tombol **Preview carousel** untuk listicle.
- **Preview / Kirim ulang**, plus **Riwayat** hasil posting.

## Kalau ada masalah

| Gejala | Penyebab & solusi |
|---|---|
| Tes koneksi: HTTP 404 | Workflow belum di-Activate, atau URL yang dipakai Test URL. Pakai Production URL. |
| Eksekusi n8n error "Secret tidak cocok" | Samakan `secret` di ⚙️ CONFIG dengan WordPress. |
| IG error "Invalid OAuth access token" | Token salah, atau app dihapus dari business portfolio. Generate ulang (langkah 3.6) dan tempel di CONFIG. |
| IG error soal media/URL gambar | Instagram harus bisa mengunduh gambar dari gwigwi.com. Pastikan folder `wp-content/uploads/gwigwi-social/` tidak diblokir (Cloudflare/hotlink protection/firewall). |
| Facebook error "(#200) permission" / "(#10)" | Token yang dipakai bukan Page token (masih user token), atau permission `pages_manage_posts` belum dicentang. Ulangi langkah 4b. |
| Facebook error "Session has expired" | Page token diambil dari token pendek. Ulangi langkah 4b.3–4b.4 supaya Expires = Never. |
| Threads error | Cek undangan Threads Tester sudah di-Accept, dan token sudah long-lived. |
| Artikel terbit tapi tidak terkirim | WP-Cron baru jalan kalau ada pengunjung. Untuk ketepatan waktu, tambahkan cron job di CyberPanel tiap 1 menit: `wget -q -O - https://gwigwi.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1`. Atau klik **Kirim sekarang** manual. |
| Story gagal: "ffmpeg gagal" | Cek ffmpeg terpasang (`ffmpeg -version` lewat SSH) dan path-nya benar di pengaturan Story. |
| IG Story error soal akun | Akun Instagram harus tipe Business, bukan Creator. |
| Hasil gagal di WordPress tapi tidak jelas | Buka n8n → **Executions** untuk melihat node mana yang merah dan pesan error lengkapnya. |

## Catatan

- Caption Instagram tidak berisi link (link di IG tidak bisa diklik) dan ditutup dengan CTA "link di bio". Caption Threads dan Facebook berisi link langsung ke artikel (bisa diklik). Facebook diposting sebagai **postingan foto** dengan gambar template, bukan link preview.
- Batas Instagram: maksimal 100 posting via API per 24 jam, jauh di atas kebutuhan normal.
- Token Threads dan Pinterest diperbarui otomatis tiap 7 hari oleh workflow. Token Instagram (Unified login) dan Page token Facebook tidak kedaluwarsa.
- Font Open Sauce Sans berlisensi SIL OFL (gratis, boleh dibundel), dan file lisensinya ikut di plugin.
