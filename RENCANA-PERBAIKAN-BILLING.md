# Rencana Perbaikan Billing BSI (dibuat 21 Okt 2026)

Tujuan: billing kembali ke **nama & alamat cabang**, seperti sebelum 18 Okt 2026.
Status: **SELESAI 21 Okt 2026** dengan usulan default A, B, C.
- Plugin BLM Sync Perusahaan BSI dinonaktifkan
- 333/333 profil diperbaiki (0 error), 18/18 order diperbaiki + 1 catatan order masing-masing
- Verifikasi: 0 profil BSI_ dengan alamat/Company PT BSI, 0 order dengan alamat Gedung The Tower; sisa nama PT BSI hanya 4 order test (keputusan A)

## Temuan

| Masalah | Penyebab | Jumlah |
|---|---|---|
| Profil user: `billing_company` = PT BSI, `billing_address_1` = Gedung The Tower | Plugin **BLM Sync Perusahaan BSI** dijalankan 19 Okt (tidak menyimpan backup) | 333 user `BSI_` |
| Order: nama penagihan = PT BSI | Plugin **BLM Nama Penagihan BSI** (aktif ±17–19 Okt, sekarang nonaktif) | 11 order (5521–5530, 5535) |
| Order: nama penagihan + alamat = PT BSI / Gedung The Tower | Kedua plugin di atas | 7 order (5537, 5540, 5541, 5549, 5550, 5552, 5556) |

Bukti pola normal: 19 dari 19 order BSI asli sebelum 17 Okt punya billing nama = shipping nama, billing alamat = shipping alamat, billing company kosong.
Field shipping di 333 profil dan 18 order **tidak tersentuh** → dipakai sebagai sumber pemulihan.

## Langkah

### 0. Backup (sudah dibuat)
- `backup/users-before-2026-10-21.json`: ID 333 user + nilai lama (sama semua)
- `backup/orders-before-2026-10-21.json`: billing lama 18 order

### 1. Cegah terulang
- Biarkan **BLM Nama Penagihan BSI** tetap nonaktif.
- **Nonaktifkan BLM Sync Perusahaan BSI** (tool sekali pakai; kalau dijalankan lagi akan menimpa ulang billing semua cabang).

### 2. Perbaiki 333 profil user (WooCommerce REST API, batch 100/request)
Per user:
- `billing_address_1` ← `shipping_address_1` (alamat cabang)
- `billing_company` ← kosong (seperti di order-order lama)

Tidak diubah: `billing_first_name` (sudah nama cabang), meta `nama_perusahaan`, `npwp_perusahaan`, `alamat_perusahaan` (data perusahaan untuk PO, lihat keputusan B).
User sumber 723 (BSI_ID0010002) dilewati.

### 3. Perbaiki 18 order (REST API)
Per order, dari field shipping order itu sendiri:
- `billing.first_name` ← `shipping.first_name`
- `billing.address_1` ← `shipping.address_1`
- `billing.city` ← `shipping.city` (hanya 5537 & 5549 yang berbeda)
- Tambah **catatan order (private)**: "Billing dikembalikan ke data cabang (perbaikan efek plugin Nama Penagihan/Sync BSI). Nilai lama: PT BANK SYARIAH INDONESIA TBK / …"

Status, total, stok tidak disentuh. **Tidak ada email terkirim ke customer** (update billing via API tidak memicu email).

### 4. Verifikasi
- Hitung ulang: 0 profil `BSI_` dengan alamat Gedung The Tower, 0 order dengan nama penagihan PT BSI (di luar order test).
- Cek 2–3 order acak di admin + Print PO.
- Minta 1 cabang checkout test (atau cek form checkout cabang) untuk memastikan field billing terisi alamat cabang.

### Rollback
Kalau perlu dibalik, nilai di folder `backup/` dipakai untuk mengembalikan persis seperti sebelum perbaikan.

## Keputusan yang dibutuhkan

- **A. Order test tanggal 13 Okt** (5454, 5455, 5459, 5460): milik user test 723 (nasabah "Test"/"TEST KORPORAT", email leinad.roy+…), tanpa alamat shipping. Usul: **tidak diubah** (data test), dibersihkan terpisah.
- **B. Meta perusahaan** (`nama_perusahaan`, `npwp_perusahaan`, `alamat_perusahaan`) yang juga disalin sync ke semua cabang: usul **dibiarkan** (dipakai Print PO/checkout sebagai data perusahaan PT BSI). Bilang kalau mau dibalik juga.
- **C. `billing_company` profil**: usul **kosong**. Alternatif: diisi nama cabang (= `shipping_company`).
