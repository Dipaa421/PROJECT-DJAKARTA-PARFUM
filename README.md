# Djakarta Parfum — E-Commerce (PHP + MySQL)

Toko parfum **refill** dan **botol/kemasan**: katalog multi-merek, varian/SKU (ukuran, Alcohol/Non-Alcohol, konsentrat) dengan harga & stok per varian, keranjang, checkout multi-alamat, pembayaran (QRIS/transfer/e-wallet/COD + mode DEMO), pelacakan pesanan, akun pelanggan, dan panel admin lengkap.

* URL lokal (XAMPP): **http://localhost/Djakarta-Parfum-main/** · Admin: `/admin/login.php`
* Database: **`db_parfum`** (MySQL 8 / MariaDB 10.4+) · PHP 8.1+ · tanpa CDN

## Instalasi singkat
```sql
CREATE DATABASE db_parfum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
```bash
mysql -u root -p db_parfum < database/djakarta_parfum_install.sql
mysql -u root -p db_parfum < database/seed_djakarta_parfum.sql
mysql -u root -p db_parfum < database/seed_demo.sql        # opsional: 35 produk demo + data transaksi demo
php database/create_admin.php <username>                    # tidak ada akun admin bawaan
```
Panduan lengkap Windows/XAMPP: **`docs/INSTALASI-XAMPP.md`**.

## Dokumentasi
| Berkas | Isi |
|---|---|
| `docs/INSTALASI-XAMPP.md` | Instalasi, migrasi, backup, troubleshooting |
| `docs/AKUN-DEMO.md` | Akun & voucher demo, cara membuat admin |
| `docs/ENVIRONMENT.md` | development vs production, konfigurasi |
| `docs/QA-CHECKLIST.md` | Status DONE / PARTIAL / BLOCKED |
| `docs/LAPORAN-PENGUJIAN.md` | Hasil uji & bug yang diperbaiki |
| `docs/FITUR.md` | Fitur selesai & belum |
| `docs/DAFTAR-PERUBAHAN.md` | File baru/diubah/dihapus |
| `docs/IMAGE-MANIFEST.md` | Pemetaan produk ↔ gambar |

## Data demo vs data nyata
* Semua data demo bertanda `is_demo=1` (produk, pelanggan, pesanan, ulasan, voucher, alamat) dan badge **DATA DEMO** di UI. Gambar adalah **ilustrasi** (bukan foto/kemasan resmi); nama merek nyata hanya referensi aroma "terinspirasi", **tanpa klaim original/afiliasi**.
* Env `production` menyembunyikan data demo dari dasbor/laporan dan mematikan pembayaran demo. Hapus demo: `php database/backup.php && php database/clear_demo.php --yes`.

## Aturan varian
Harga & stok per varian (`product_variants`); refill dalam **ml** (2 × 30 ml memotong 60 ml), botol dalam pcs; pilihan Alcohol/Non-Alcohol/konsentrat hanya tampil bila dikonfigurasi pada produk itu. Server memvalidasi varian, stok, dan menghitung harga (input browser tidak dipercaya). Pembatalan mengembalikan stok tepat sekali.

## Keamanan
`password_hash` · CSRF (form & AJAX) · prepared statements · escape output · login admin/pelanggan terpisah + RBAC · validasi upload (MIME, ukuran, nama diacak, tanpa eksekusi) · IDOR dicek · throttle login · tanpa rahasia di kode.

## Batasan
Lihat `docs/QA-CHECKLIST.md` (gateway pembayaran tidak diuji; MySQL 8 & Apache/XAMPP asli belum diuji di lingkungan pembuatan).
