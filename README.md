# BLM B2B — Plugin & Catatan Admin

Kumpulan plugin WordPress custom dan catatan kerja untuk situs **Butik Logam Mulia B2B**
([blmofficial.id/b2b](https://blmofficial.id/b2b)), toko WooCommerce grosir emas untuk cabang-cabang
Bank Syariah Indonesia (BSI).

Semua plugin di sini dibuat khusus untuk situs ini (prefix `BLM`). Tiap plugin berdiri sendiri, satu file PHP,
tanpa dependensi selain WordPress + WooCommerce.

> ⚠️ **Repo ini public.** Data sensitif (Excel daftar user + password, CSV user, export order,
> rekonsiliasi stok, folder `backup/`) sengaja tidak di-commit lewat `.gitignore`. Jangan menambahkan
> password, token, atau data customer ke repo ini.

## Isi repo

```
plugins/
  <nama-plugin>/<nama-plugin>.php   source plugin
  <nama-plugin>.zip                 siap upload ke WordPress
RENCANA-*.md                        rencana & catatan perubahan di situs
LSCACHE-htaccess-block.txt          blok .htaccess LiteSpeed Cache untuk ditempel manual via cPanel
```

## Daftar plugin

| Plugin | Versi | Fungsi | Jenis |
|---|---|---|---|
| **BLM Blokir Hapus Produk** | 1.1.0 | Role Store/Shop Manager tidak bisa menghapus produk (Tempat Sampah, Hapus Permanen, bulk action, link tambahan plugin lain, REST API). Edit/tambah produk, harga, dan stok tetap bisa. Administrator tidak terpengaruh. | Permanen |
| **BLM Catatan NOS** | 1.1.0 | Di halaman Order Received (Transfer Bank/BACS), info rekening bank diganti pengingat *"Jangan lupa untuk input NOS setelah PO berhasil"*. | Permanen |
| **BLM Export Order Excel** | 1.6.0 | Export order ke `.xlsx` (satu baris per produk) dengan data cabang, region, area, nasabah, sales. Menu: WooCommerce → Export Order Excel. | Permanen |
| **BLM Filter Wholesale** | 1.0.2 | Filter produk (Filter Everything) dan dropdown "Urutkan" hanya tampil untuk Wholesale Customer, Administrator, dan Shop Manager. Shortcode `[blm_urutkan]`. | Permanen |
| **BLM Ganti Password User** | 1.0.0 | Ganti password user Wholesale/Customer dari Users → Ganti Password User, dengan log perubahan. Akses: Administrator & Shop Manager. | Permanen |
| **BLM Potong Stok Checkout** | 1.0.0 | Stok langsung dipotong saat order dibuat lewat checkout, untuk semua metode pembayaran. Stok kembali otomatis kalau order dibatalkan. | Permanen |
| **BLM Update Billing Order** | 1.0.1 | Edit data billing order dari WooCommerce → Update Billing Order, perubahan dicatat di catatan order. | Permanen |
| **BLM Import User Cabang** | 1.0.0 | Sekali pakai: membuat 729 akun cabang BSI (region luar Jakarta/Bandung) dari `data-cabang.json`. Sudah dijalankan 27 Okt 2026. | Sekali pakai |
| **BLM Tambah User Cabang** | 1.0.0 | Sekali pakai: membuat 8 akun cabang BSI baru RO Jakarta 1/2/3 dari `data-cabang.json`. Sudah dijalankan 4 Des 2026. | Sekali pakai |

Plugin **sekali pakai** boleh dinonaktifkan dan dihapus dari situs setelah selesai. Fitur rollback-nya
hanya ada selama plugin masih terpasang.

## Cara pasang / update plugin

1. Login wp-admin sebagai **Administrator**.
2. **Plugins → Add New → Upload Plugin**, pilih file `plugins/<nama-plugin>.zip`.
3. Kalau plugin sudah terpasang, pilih **Replace current with uploaded**. Kalau baru, klik **Activate**.

Membuat ulang zip dari source (struktur folder di dalam zip harus `nama-plugin/nama-plugin.php`,
pakai garis miring `/`, bukan `\`):

```bash
cd plugins
python -c "import zipfile,sys,os; n=sys.argv[1]; z=zipfile.ZipFile(n+'.zip','w',zipfile.ZIP_DEFLATED); [z.write(os.path.join(n,f)) for f in os.listdir(n)]; z.close()" blm-nama-plugin
```

> Hindari `Compress-Archive` di PowerShell 5.1: path di dalam zip jadi pakai `\`, dan WordPress di server
> Linux bisa gagal membaca plugin-nya.

## Format akun cabang BSI

Akun cabang dibuat dengan format yang sama supaya Export Order, Print PO, dan shipping zone konsisten:

| Field | Isi |
|---|---|
| Username | `BSI_` + kode cabang, contoh `BSI_ID0010045` |
| Email | `bank_bsi+` + kode cabang huruf kecil + `@gmail.com` |
| Role | Wholesale Customer |
| Nama depan / belakang | Nama cabang (huruf besar) / `-` |
| Billing & shipping | Alamat cabang, telepon `021`, negara ID |
| Kota / provinsi / kode pos | RO Jakarta (termasuk Depok, Bekasi): `Jakarta` / `JK` / `14430` |
| Meta | `bsi_kode_cabang`, `bsi_area`, `bsi_region`, plus `nama_perusahaan`, `npwp_perusahaan`, `alamat_perusahaan` (disalin dari akun cabang lama) |

Password akun **tidak pernah** disimpan di repo atau di plugin. Password diketik admin di form plugin saat dijalankan.

## Catatan

- `blm-export-order-excel.php` di root dan `plugins/blm-filter-wholesale.php` adalah salinan lama.
  Versi terbaru ada di folder `plugins/<nama-plugin>/`.
- File `RENCANA-*.md` berisi rencana dan status perubahan di situs (billing, import user, optimasi CSS/JS,
  filter wholesale).
