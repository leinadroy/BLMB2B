# Rencana Optimasi CSS/JS LiteSpeed (dibuat 28 Okt 2026)

Status: **RENCANA, belum ada setting yang diubah.** Menunggu persetujuan.
Lokasi setting: LiteSpeed Cache → Page Optimization.

## Kondisi sekarang (hasil cek read-only)

### Jumlah file per halaman

| Halaman | JS | CSS | Catatan |
|---|---|---|---|
| Home, **tamu** | 30 | 47 (sudah di-minify LiteSpeed) | |
| Produk, **login** | **51** | **47 (mentah, tidak dioptimasi)** | Ini yang dipakai cabang BSI |

### Setting yang aktif

| Setting | Nilai | Catatan |
|---|---|---|
| **Optimize for Guests Only** | **ON** | ⚠️ Semua optimasi **hanya berlaku untuk tamu**. Cabang BSI selalu login, jadi mereka tidak dapat manfaat apa pun. |
| CSS Minify | ON | |
| CSS Combine / UCSS / Load CSS Async | OFF | |
| JS Minify / Combine | OFF | |
| Load JS Deferred | OFF | Pengecualian sudah ada: jquery, gtm.js, analytics.js |
| HTML Minify | OFF | |
| Remove WordPress Emoji | OFF | |
| Lazy load gambar (LiteSpeed) | OFF | Tidak perlu, karena lazy load bawaan WordPress sudah jalan (24–28 dari ±30–39 gambar) |
| Do Not Optimize (pengecualian URL) | kosong | |

Bagian JS yang paling sensitif:
- Elementor (14 file)
- WooCommerce (8 file)
- Filter Everything
- AgenWebsite Shipping (hitung ongkir di checkout)
- Code Snippets
- Google Tag Manager

## Prinsip

- Satu tahap diubah, langsung dites, baru lanjut ke tahap berikutnya. Kalau ada yang rusak, tahap itu langsung dibalik.
- **Keranjang, Checkout, dan My Account tidak dioptimasi JS-nya.** Halaman transaksi lebih penting jalan benar daripada cepat 0,3 detik.
- Tidak memakai fitur QUIC.cloud (UCSS / Critical CSS), karena butuh kuota dan layanan eksternal.
- Sebelum mulai, nilai semua setting sekarang disimpan ke `backup/litespeed-page-optm-2026-10-28.json`.

## Tahap

### Tahap 1: risiko rendah
- JS Minify → **ON**
- HTML Minify → **ON**
- Remove WordPress Emoji → **ON** (situs B2B tidak butuh emoji WordPress)
- Do Not Optimize (URI), diisi:
  ```
  /b2b/keranjang/
  /b2b/checkout/
  /b2b/my-account/
  ```

### Tahap 2: optimasi juga untuk user login (dampak paling besar untuk cabang)
- Optimize for Guests Only → **OFF**

Efeknya, CSS minify dan JS minify ikut jalan untuk cabang yang login. LiteSpeed membuat file CSS/JS hasil optimasi sekali, lalu dipakai ulang. Ini tidak sama dengan page cache, jadi halaman tiap cabang tetap personal (harga wholesale, nama, keranjang).

### Tahap 3: gabung CSS
- CSS Combine → **ON**
- Target: 47 file CSS jadi ±1–3 file.
- Risiko: tampilan Elementor bisa geser kalau urutan CSS berubah. Cara cek: bandingkan screenshot sebelum dan sesudah.

### Tahap 4: JS defer (bukan combine)
- Load JS Deferred → **Deferred**. Pengecualian yang sudah ada (jquery, gtm, analytics) tetap dipakai.
- **JS Combine tetap OFF.** Untuk Elementor + WooCommerce, combine paling sering bikin error, sementara manfaatnya kecil di HTTP/2.
- Risiko: slider, menu, filter, atau tombol Elementor tidak jalan. Kalau terjadi, file penyebabnya ditambahkan ke pengecualian defer, atau tahap ini dibalik.

## Tes setiap tahap

Setelah setting disimpan: **Purge All** (CSS/JS + cache), lalu cek:

| Halaman | Tamu | Admin (aku) | Akun cabang (kamu) |
|---|---|---|---|
| Home | ✓ | ✓ | ✓ |
| Produk + filter Brand + dropdown Urutkan | ✓ | ✓ | ✓ |
| Detail produk + tambah ke keranjang | – | ✓ | ✓ |
| Keranjang → Checkout (pilih ongkir, sampai sebelum bayar) | – | ✓ (tanpa bikin order) | ✓ |
| My Account, Print PO | – | ✓ | ✓ |

Yang dicek di tiap halaman:
- Jumlah file CSS/JS
- Waktu muat
- **Error di console browser**
- Tampilan (screenshot sebelum dan sesudah)

## Rollback

Kembalikan nilai setting dari file backup, lalu **Purge All**. Tidak ada data order, produk, atau user yang tersentuh.

## Perkiraan hasil

- Cabang login: 51 JS + 47 CSS mentah jadi ±25–30 JS (minify + defer) + ±2–3 CSS. Halaman bakal tampil lebih cepat, terutama di HP atau jaringan kantor yang lambat.
- Waktu server (TTFB 2–3 detik) **tidak** berubah lewat optimasi ini. Yang bisa menurunkan itu page cache (blok LSCACHE) dan server.

## Keputusan yang dibutuhkan

- **A.** Setuju dijalankan bertahap 1 → 4 seperti di atas? Atau berhenti di tahap 3 (tanpa JS defer, paling aman)?
- **B.** Pengujian pakai akun cabang beneran: kamu yang login di browser lain atau HP setelah tiap tahap. Aku tidak login pakai akun cabang.
