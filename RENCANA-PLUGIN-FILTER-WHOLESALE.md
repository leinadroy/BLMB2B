# Rencana Plugin: BLM Filter & Sort Khusus Wholesale (22 Okt 2026)

Status: **RENCANA, belum dibuat / belum dipasang.** Menunggu persetujuan.

## Kondisi sekarang (hasil cek halaman /b2b/produk, page ID 580, Elementor)

| Bagian | Elemen Elementor | Keterangan |
|---|---|---|
| Sidebar filter | container `cc7b84e` | berisi judul "Filter" + tombol RESET (`43021e9`) dan widget filter |
| Widget filter | `filter-everything-filters` (`a0fbf39`) | Filter set "Product Filter": **Tipe Produk** (Emas) & **Brand** (ANTAM, BSI GOLD) |
| Daftar produk | Loop Grid produk (`adf5e80`) di container `03d8384` | 9 produk terbit, 4 kolom |
| Sort | – | **belum ada** |

Saat ini filter tampil untuk **semua pengunjung**, termasuk yang belum login.
Data untuk sort tersedia: harga (`_price`, sama dengan harga wholesale) dan **`gramasi`** (field SCF, mis. 10, 100).

## Plugin: "BLM Filter Wholesale" (`blm-filter-wholesale`)

### 1. Siapa yang boleh lihat
Role: **wholesale_customer**, **administrator**, **shop_manager** (+ `store_manager` kalau ada).
Bisa diubah lewat filter PHP `blm_fw_allowed_roles` bila nanti perlu.

### 2. Sembunyikan filter untuk role lain (tanpa edit halaman Elementor)
- Widget **Filter Everything** di Elementor → tidak dirender (hook `elementor/frontend/widget/should_render`).
- Container sidebar **`cc7b84e`** (judul "Filter" + RESET) → tidak dirender (hook `elementor/frontend/container/should_render`).
- Shortcode Filter Everything (`[fe_widget]`, `[fe_chips]`, `[fe_sort]`) → kosong untuk role lain.
- Kalau sidebar disembunyikan, daftar produk (`03d8384`) dibuat **lebar penuh** lewat CSS kecil, supaya tidak ada ruang kosong di kiri.
- Disembunyikan di server (bukan cuma CSS), jadi HTML filter memang tidak terkirim ke browser.

### 3. Dropdown "Urutkan" (hanya untuk role yang diizinkan)
Otomatis muncul **di atas daftar produk** (Loop Grid produk), tanpa edit halaman. Juga tersedia shortcode `[blm_urutkan]` kalau mau ditaruh manual.

Pilihan:
1. Default (urutan sekarang)
2. Gramasi: kecil → besar
3. Gramasi: besar → kecil
4. Harga: rendah → tinggi
5. Harga: tinggi → rendah
6. Terbaru

Cara kerja: pilih → halaman reload dengan `?urutkan=...`, query Loop Grid diubah lewat hook `elementor/query/query_args`. Tetap jalan bersama filter Brand/Tipe Produk (parameter filter di URL dipertahankan). Kalau role lain mencoba pakai `?urutkan=` manual, diabaikan.

### 4. Yang TIDAK diubah
- Halaman Elementor, filter set Filter Everything, produk, harga, stok.
- Produk tetap tampil untuk semua pengunjung seperti sekarang (hanya filter & sort yang dibatasi). Kalau mau daftar produk juga khusus wholesale, itu langkah terpisah.
- Plugin bisa dimatikan kapan saja → tampilan kembali seperti sekarang.

### 5. Pengujian setelah dipasang
- Admin (kamu): filter + dropdown sort tampil, tiap pilihan sort mengubah urutan, kombinasi dengan filter Brand jalan.
- Pengunjung belum login (cek tanpa cookie): sidebar filter & sort tidak ada di HTML, produk tetap tampil lebar penuh.
- Akun wholesale: perlu dicek oleh kamu/tim dengan 1 akun cabang (aku tidak login pakai akun cabang).

### Catatan
- ID elemen `cc7b84e` / `03d8384` diambil dari halaman sekarang. Kalau halaman Produk didesain ulang di Elementor dan ID berubah, cukup ganti konstanta di plugin.
- Cache LiteSpeed: halaman untuk user login memang tidak di-cache, dan versi tanpa filter untuk tamu aman di-cache.
