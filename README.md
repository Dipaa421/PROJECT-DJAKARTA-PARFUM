# Djakarta Parfum — E-Commerce (PHP + MySQL)

Website toko parfum **refill** dan **botol/kemasan**: katalog dengan filter, varian/SKU (ukuran, Alcohol/Non-Alcohol, konsentrat) dengan harga & stok per varian,
keranjang, checkout (COD/QRIS/transfer sesuai konfigurasi), pelacakan pesanan, akun pelanggan, dan panel admin (produk, stok, pesanan, pembayaran, laporan, blog, RBAC).

Dasar teknis dipertahankan dari proyek Rekayasa E-Bisnis Kelompok 7 (PHP 8 + PDO, tanpa framework); domain bisnis, UI, dan skema diganti ke parfum.

## Ringkas
| Hal | Nilai |
|---|---|
| PHP | 8.1+ (diuji 8.3) · ekstensi pdo_mysql, mbstring, fileinfo/gd |
| Database | MySQL 5.7+/MariaDB 10.4+ · nama bawaan `hoco` (dapat diganti: `HC_DB_NAME`) |
| Entry publik | `index.php`, `katalog.php`, `detail_menu.php`, `brand.php`, `keranjang.php`, `checkout.php` |
| Akun pelanggan | `user/daftar.php`, `user/loginUser.php`, `user/profil.php` |
| Admin | `admin/login.php` (terpisah dari login pelanggan; tabel `admin` dengan RBAC) |

## Mulai cepat (lokal)
Lihat `docs/PANDUAN-INSTALASI.md`. Singkatnya:
```
mysql -e "CREATE DATABASE hoco CHARACTER SET utf8mb4"
mysql hoco < database/djakarta_parfum_install.sql
mysql hoco < database/seed_djakarta_parfum.sql          # kategori, brand, aroma, koleksi, DRAFT produk
mysql hoco < database/seed_demo_katalog_uji.sql         # OPSIONAL: data uji (harga/stok contoh)
php database/create_admin.php <username>                 # tidak ada akun admin bawaan
php -S 127.0.0.1:8080
```

## Data produk: apa yang sudah benar dan apa yang harus diisi pemilik toko
Seed resmi hanya memuat **nama yang terbaca pada materi promosi** sebagai draft NONAKTIF (tanpa harga/stok/ukuran/klaim). Pemilik toko wajib melengkapi di
**Admin → Produk**: format jual, brand, audience, aroma, konsentrasi, varian & SKU (harga, stok), foto, lalu mengaktifkan.
Seed uji berisi angka **contoh** (berlabel "DATA UJI") — jangan dipublikasikan apa adanya. Jangan mengklaim "original" merek tertentu tanpa dokumen pemilik.
Alamat, WhatsApp, peta, area pengiriman, rekening/QRIS: isi di **Admin → Tampilan / Metode Pembayaran** (tidak ada data karangan di kode).

## Aturan varian (inti bisnis)
* **Harga & stok per varian** (`product_variants`); `products.harga` = harga mulai dan `products.stok` = total unit jual (otomatis, jangan diedit manual untuk produk bervarian).
* **Pilihan hanya muncul bila dikonfigurasi per produk**: Alcohol/Non-Alcohol hanya tampil bila varian produk itu memakai pelarut; satu nilai saja ditampilkan sebagai informasi tetap.
* **Stok refill dalam ml**: membeli 2 × 30 ml memotong 60 ml; stok botol dalam pcs. Pembatalan mengembalikan tepat sekali.
* Server memvalidasi varian aktif, kepemilikan varian terhadap produk, stok, dan menghitung ulang harga (harga dari browser diabaikan). Pesanan menyimpan snapshot SKU/varian/brand/harga.
* Keranjang tamu digabung ke akun saat login; checkout memerlukan login.

## Keamanan yang diterapkan
CSRF pada register/login/admin/keranjang/favorit/checkout · `password_hash` · login admin & pelanggan dipisah (pelanggan tidak bisa membuka `/admin`) · pesan galat login generik + pembatasan percobaan ·
validasi redirect pasca-login (anti open-redirect) · PDO prepared statements · escape output `e()` · validasi upload gambar · stok dikunci `FOR UPDATE` saat checkout.

## Keterbatasan yang diketahui
Lihat `docs/QA-CHECKLIST.md` bagian "Belum dikerjakan / perlu keputusan pemilik".
