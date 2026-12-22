# SEOMu Pro (v0.1.0)

Plugin SEO All-in-One untuk WordPress: optimasi AI (Gemini & Groq), Image SEO + Auto WebP + Watermark, Cloudflare Purge, Auto Internal Links + Silo Mode, IndexNow, 404 Monitor, Auto 301 Redirect, dan Bulk Tools — dilengkapi enkripsi **AES-256-GCM** untuk API key & token.

---

## Panduan Penggunaan

1. **Aktivasi Plugin**
   - Upload folder `seomu-pro` ke `/wp-content/plugins/seomu-pro/`.
   - Buka **WP Admin → Plugins**, lalu aktifkan **SEOMu Pro**.
   - Plugin otomatis menyiapkan tabel statistik `seomu_stats` dan `seomu_post_stats`.

2. **Tab `Fitur` (Master Switches)**
   - Aktifkan modul yang dibutuhkan lalu klik **Simpan Semua Perubahan**.
   - Switch yang dimatikan (`OFF`) akan otomatis menyembunyikan tab dan card terkait tanpa menghapus konfigurasi yang sudah tersimpan.
   - Termasuk switch baru: **Auto Convert JPG/PNG ke WebP** dan **Bulk Tools**.

3. **Tab `AI Config`**
   - Pilih provider (**Google Gemini** — mendukung multi-key rotasi 1 baris per key, atau **Groq / Llama 3**).
   - Semua API key disimpan terenkripsi (**AES-256-GCM**) menggunakan `AUTH_KEY` + `SECURE_AUTH_KEY` dari `wp-config.php`, dan tidak pernah dicetak ulang ke HTML.
   - Kosongkan kolom key bila tidak ingin mengubah key yang sudah tersimpan.
   - Gunakan tombol **Test Koneksi** untuk memastikan provider & model valid.

4. **Tab `Cloudflare`**
   - Isi **Zone ID** dan **API Token** (dienkripsi AES-256-GCM).
   - Klik **Test Koneksi** (mendukung token *Full Read* `200` maupun *Purge Only* `403`).
   - **Auto Purge** berjalan *non-blocking* saat artikel `publish` disimpan.

5. **Tab `Image SEO` (WebP, Caption & Watermark)**
   - **WebP Converter:** konversi otomatis JPG/PNG → `.webp` saat upload (rekomendasi kualitas `75–85%`, default `82%`), menjaga transparansi PNG, dan menghapus file asli hanya setelah `.webp` sukses dibuat.
   - **Caption & Description:** atur prefix & suffix otomatis saat upload gambar.
   - **Watermark:** atur URL logo, posisi 5 titik, dan opacity `0–100%` (berjalan sebelum konversi WebP).

6. **Tab `Data Link`**
   - **Analytics & Report:** isi GA4 Measurement ID dan opsional Looker Studio Embed URL.
   - **IndexNow:** API key dibuat otomatis beserta file verifikasi virtual `/{key}.txt`; gunakan tombol **Ping Manual** untuk uji cepat.
   - **404 Monitor:** mencatat hingga 100 log error 404 terbaru (`autoload='no'`).
   - **Internal Links Data:** satu aturan per baris dengan format `kata kunci, https://domain.com/target/`.

7. **Tab `Bulk Tools`**
   - Jalankan optimasi bertahap **Auto Meta Desc**, **Auto Image Alt**, atau **Arsip DB Lama** (1 item per request AJAX agar aman dari timeout server).

---

## Lisensi

Plugin ini dirilis di bawah lisensi **GNU General Public License v2.0 (GPLv2)**.

Anda bebas menggunakan, mempelajari, memodifikasi, dan mendistribusikan ulang plugin ini sesuai ketentuan lisensi GPLv2, tanpa jaminan (*as is*).

---

## Profil Pengembang

**Dikembangkan oleh Cak Ipin** — seorang *vibe developer* yang saat ini menjadi bagian dari **LabMu (Muhammadiyah Software Labs)** dan **MPI PP Muhammadiyah**.

- **Nama:** Cak Ipin — Vibe Developer
- **Email:** `cakipin1979@gmail.com`

### Portofolio Aplikasi & Karya

| Aplikasi / Karya | Deskripsi |
| :--- | :--- |
| **cPanelRust** | Panel kontrol server & hosting modern yang ringan, cepat, dan aman berbasis Rust. |
| **API KHGT** | Layanan API Kalender Hijriah Global Tunggal untuk integrasi aplikasi dan layanan umat. |
| **QuranMu** | Aplikasi Al-Qur'an digital untuk memudahkan baca, cari, dan kajian Al-Qur'an. |
| **Plugin SEO & Theme WordPress** | Beragam plugin optimasi SEO dan tema WordPress editorial siap pakai untuk media & lembaga. |
| **cmsMu & cmsMu-go** | Ekosistem CMS modern *edge-first* beserta runtime mandiri di atas Cloudflare Workers & D1. |
| **Dan Lain-Lain** | Berbagai perkakas web, otomasi, dan inovasi perangkat lunak lainnya di LabMu & MPI PP Muhammadiyah. |
