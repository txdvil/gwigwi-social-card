# GwiGwi Social Card

Plugin WordPress untuk gwigwi.com: saat artikel terbit, plugin membuat gambar post (1080×1350) dan story video 9:16 dari template GwiGwi, lalu mengirimnya ke n8n untuk diposting ke Instagram, Facebook Page, Threads & Pinterest. TikTok (dan Pinterest, opsional) diposting langsung lewat Zernio.

- `/` — kode plugin (yang masuk ke zip)
- `n8n/` — workflow n8n untuk di-import
- `docs/PANDUAN-SETUP.md` — panduan setup lengkap

## Cara rilis versi baru
1. Ubah `Version:` dan `GWSC_VERSION` di `gwigwi-social-card.php` (harus sama).
2. Tambah catatan di `CHANGELOG.md` (judul `## X.Y.Z — tanggal`).
3. Commit & push ke `main`.
4. GitHub Actions otomatis membuat tag `vX.Y.Z`, `gwigwi-social-card.zip`, dan GitHub Release.
5. Situs WordPress menampilkan notifikasi update (atau terpasang otomatis bila auto-update aktif).

## Workflow n8n
- `n8n/gwigwi-n8n-workflow.json` — workflow utama (versi di `WORKFLOW_VERSION`, node *Siapkan config*)
- `n8n/gwigwi-n8n-updater.json` — memperbarui workflow utama dari repo ini setiap hari
- `n8n/build_workflow.py`, `n8n/build_updater.py` — generator JSON (ubah di sini, lalu jalankan `python3 build_workflow.py`)

Rilis workflow baru: naikkan `WORKFLOW_VERSION` di `build_workflow.py`, generate ulang JSON, commit & push ke `main`. Updater di n8n akan memasangnya otomatis.
