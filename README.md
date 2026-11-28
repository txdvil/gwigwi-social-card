# GwiGwi Social Card

Plugin WordPress untuk gwigwi.com: saat artikel terbit, plugin membuat gambar post (1080×1350) dan story video 9:16 dari template GwiGwi, lalu mengirimnya ke n8n untuk diposting ke Instagram, Facebook Page, Threads & Pinterest.

- `/` — kode plugin (yang masuk ke zip)
- `n8n/` — workflow n8n untuk di-import
- `docs/PANDUAN-SETUP.md` — panduan setup lengkap

## Cara rilis versi baru
1. Ubah `Version:` dan `GWSC_VERSION` di `gwigwi-social-card.php` (harus sama).
2. Tambah catatan di `CHANGELOG.md` (judul `## X.Y.Z — tanggal`).
3. Commit & push ke `main`.
4. GitHub Actions otomatis membuat tag `vX.Y.Z`, `gwigwi-social-card.zip`, dan GitHub Release.
5. Situs WordPress menampilkan notifikasi update (atau terpasang otomatis bila auto-update aktif).
