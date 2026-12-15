# Rencana Import 729 Akun Cabang BSI Baru (dibuat 27 Okt 2026)

Sumber: `Tambahan User SIMA All Region.xlsx`, sheet **Tambahan** (729 cabang, 8 region luar Jakarta/Bandung).
Status: **RENCANA, belum ada yang dieksekusi ke situs.** Menunggu persetujuan + keputusan A–E di bawah.

## Hasil cek data & situs (read-only)

| Cek | Hasil |
|---|---|
| Kode cabang dobel / format salah | 0 / 0 (semua `ID` + 7 digit) |
| Bentrok dengan 334 akun `BSI_` di situs | 0 (semua 729 baru) |
| Nama / alamat kosong | 0 |
| Kolom User ID & Pass | Kosong semua → harus dibuat |
| Kota bisa diambil dari alamat ("Kota …" / "Kab. …" di akhir alamat) | 729/729 (±318 kota/kab berbeda) |

### Pola akun lama yang akan ditiru (contoh `BSI_ID0010045`)

| Field | Isi |
|---|---|
| Username | `BSI_` + kode cabang |
| Email | `bank_bsi+<kode huruf kecil>@gmail.com` (334/334 pola sama) |
| Role | `wholesale_customer` |
| Nama depan / display name | Nama cabang (mis. `KC JAKARTA BARAT`) |
| Billing | nama = cabang, company **kosong**, alamat = alamat cabang (sesuai perbaikan 21 Okt) |
| Shipping | nama = cabang, company = nama cabang, alamat = alamat cabang |
| City / state / postcode | Tidak konsisten di akun lama (`Jakarta`/`Bandung`, state `JK` atau kosong, postcode `14430` dipakai sebagai isian umum) |
| Phone | `021` (336 akun) |
| Meta | `bsi_kode_cabang`, `bsi_area`, `bsi_region`, `nama_perusahaan`, `npwp_perusahaan`, `alamat_perusahaan` (data PT BSI untuk Print PO) |

## ⚠️ Penghambat: ongkir di luar Jakarta/Bandung

Shipping zone di situs sekarang cuma 2:
- **KirimJakarta** (provinsi `JK`) → Free shipping
- **KirimBandung** (provinsi `JB`) → Free shipping
- Zona "lainnya" → **tidak ada metode kirim**

Jadi cabang Aceh, Medan, Palembang, Semarang, Surabaya, Bali, Makassar, dan Kalimantan **kemungkinan tidak bisa checkout** ("tidak ada metode pengiriman"). Ada juga plugin **BLM Shipping Zone per User** yang aktif. Kode plugin itu tidak ada di folder lokal, dan editor plugin di situs dimatikan, jadi aku belum tahu plugin itu menentukan zona per user dari field apa.
→ **Ini harus beres sebelum akun dibagikan ke cabang** (lihat keputusan A).

## Langkah

### 0. Persiapan (lokal, tanpa menyentuh situs)
1. Buat file `import-sima-2026-10-27.csv` dari sheet Tambahan. Isinya: username, email, nama, alamat, kota (diambil dari alamat), provinsi, area, region.
2. Isi provinsi (kode WooCommerce, mis. `AC` Aceh, `SU` Sumut, `JT` Jateng, `JI` Jatim, `BA` Bali, `SN` Sulsel, `KT`/`KI`/…) berdasarkan kota/kab. Yang tidak bisa dipetakan otomatis dikumpulkan dalam satu daftar untuk kamu cek.
3. Buat password **unik per akun** (acak, 16 karakter). Hasilnya disimpan di `Tambahan User SIMA All Region - DENGAN PASSWORD.xlsx` dengan kolom User ID & Pass terisi, untuk kamu bagikan ke BSI. Password tidak ditulis di chat.
4. Kamu review CSV dan daftar provinsi.

### 1. Backup sebelum import
- Export daftar user wholesale terbaru (349 akun) ke `backup/users-before-import-sima-2026-10-27.csv`.
- Catat jumlah awal: 334 akun `BSI_`.

### 2. Alat import: plugin sekali pakai **"BLM Import User Cabang"**
Kenapa plugin, bukan REST API WooCommerce: kalau user dibuat lewat REST WooCommerce, situs ikut mengirim email "akun baru" lewat GoSMTP. Kalau dikirim 729 kali sekaligus, ada risiko kena limit SMTP atau dianggap spam. Plugin yang memanggil `wp_insert_user` langsung **tidak mengirim email apa pun**.

Fitur plugin:
- Menu: Users → Import User Cabang (khusus Administrator).
- Upload CSV, lalu **Dry run**: tampilkan berapa yang akan dibuat, berapa yang dilewati (username/email sudah ada), dan berapa yang error. Belum ada yang ditulis ke situs.
- Bisa dijalankan **per region**, dengan batch kecil (25 akun per request, lewat AJAX) supaya tidak timeout di server yang lambat.
- Tiap akun diisi role, nama, billing, shipping, phone, dan meta persis seperti pola akun lama di atas.
- Username yang sudah ada **dilewati, bukan ditimpa**. Jadi kalau proses terputus, aman dijalankan ulang.
- Semua akun yang dibuat dicatat (ID user + kode cabang) di halaman log, supaya gampang dicek atau di-rollback.
- Setelah selesai, plugin dinonaktifkan dan dihapus.

### 3. Import bertahap
1. **Uji 1 akun** dulu (mis. cabang pertama RO Aceh). Kamu cek profilnya di admin, lalu login pakai akun itu untuk tes lihat produk, harga wholesale, filter, dan **checkout sampai pilihan ongkir**.
2. Kalau oke, lanjut per region. Mulai dari region kecil: Kalimantan (68), lalu Makassar, Bali Nusra, Surabaya, Medan, Palembang, Semarang, dan terakhir Aceh (138).
3. Setelah tiap region: cek jumlah akun bertambah sesuai, cek 2 profil acak, dan pantau kecepatan situs.

### 4. Verifikasi akhir
- Total akun `BSI_` = **1.063** (334 + 729).
- 0 akun baru dengan billing company terisi atau alamat Gedung The Tower.
- Export ulang daftar user lalu cocokkan dengan sheet Tambahan (729/729).

### Rollback
Log dari plugin menyimpan ID semua akun yang dibuat import ini. Kalau perlu dibatalkan, akun-akun itu (dan **hanya** itu) dihapus lewat daftar ID tersebut. Akun belum punya order, jadi tidak ada data lain yang ikut terhapus.

## Keputusan yang dibutuhkan

- **A. Ongkir cabang luar Jakarta/Bandung** (wajib sebelum akun dibagikan). Pilihannya:
  1. Tambah 1 zona "Indonesia" (semua provinsi) dengan Free shipping, sama seperti Jakarta/Bandung, **atau**
  2. Zona per provinsi/region dengan tarif/kurir tertentu, **atau**
  3. Ikuti logika BLM Shipping Zone per User. Untuk ini aku perlu file plugin-nya (zip/php) supaya bisa dicek cara kerjanya.
- **B. Password**: usul **unik per akun**. Alternatifnya satu password bersama seperti akun Jakarta/Bandung, tapi tidak disarankan karena kalau satu cabang bocor, semua akun ikut terbuka.
- **C. Phone**: usul diisi `021`, sama seperti akun lama (cuma isian umum). Alternatifnya dikosongkan.
- **D. Postcode**: usul **dikosongkan**, karena alamat di file tidak ada kode posnya. Akun lama pakai `14430`, dan angka itu salah untuk luar Jakarta.
- **E. Kapan mulai**: usul setelah tiket hosting (server lambat + cron mati) dikirim. Jumlah akun naik 3x lipat, jadi lebih aman kalau server sudah dibenahi dulu. Tapi import ini sendiri ringan (cuma tabel user), jadi bisa juga jalan duluan.
