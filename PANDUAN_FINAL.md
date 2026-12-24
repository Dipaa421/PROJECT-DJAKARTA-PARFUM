# Djakarta Parfum — Panduan Final (E-Commerce COD · Pickup · Dikirim)

Versi ini melanjutkan project yang ada (bukan project baru). Tema hitam–emas–krem dan semua fitur lama dipertahankan.
Semua data produk, varian, keranjang, pesanan, status, dan notifikasi tersimpan di MySQL `db_parfum` (tidak ada data produk yang di-hardcode di HTML).

## 1. Instalasi di XAMPP (Windows/Mac/Linux)
1. Ekstrak ZIP ke `C:\xampp\htdocs\Djakarta-Parfum` (nama folder bebas).
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin` → **New** → buat database **`db_parfum`** dengan collation **`utf8mb4_unicode_ci`**.
4. Pilih `db_parfum` → tab **Import** → pilih **`database/db_parfum_siap_import.sql`** → **Go**.
   Berkas ini = skema + data dasar + 15 produk katalog + migration e-commerce final (satu langkah).
   *Alternatif bertahap:* `djakarta_parfum_install.sql` → `seed_djakarta_parfum.sql` → `seed_katalog_manual.sql` → `migrations/20261218_ecommerce_final.sql`.
5. Jika mengimpor berkas gabungan `database/db_parfum_siap_import.sql`, akun Super Admin awal sudah dibuat otomatis. Jika memakai instalasi bertahap atau database sudah terlanjur diimpor, pilih database `db_parfum` di phpMyAdmin → tab **Import/SQL** → jalankan `database/buat_adminparfum.sql`.
   - Username: `AdminParfum`
   - Password awal: `pwAdmin 123`
   - Role: `super_admin` (hak akses penuh)
   Setelah berhasil login, segera buka **Admin → Profil Admin → Ubah Password** dan ganti dengan sandi unik yang kuat. Jangan gunakan password awal ini pada website publik/produksi.
   *Alternatif:* untuk membuat akun administrator tambahan, gunakan skrip CLI `database/create_admin.php` dengan password kuat melalui variabel lingkungan `DP_ADMIN_PASSWORD`.
6. Koneksi database default `root` tanpa sandi (XAMPP). Bila berbeda, buat `includes/config.local.php`:
   `<?php return ['db_user'=>'...','db_pass'=>'...'];`
7. Buka **http://localhost/Djakarta-Parfum/** (toko) dan **http://localhost/Djakarta-Parfum/admin/login.php** (admin).
8. Wajib diisi pemilik di **Admin → Tampilan → Kontak**: alamat toko, telepon/WhatsApp, link peta, *catatan pengambilan*, *catatan ongkir*. Info pickup di checkout diambil dari sini (tidak ada alamat karangan).

> Migration bersifat aman: hanya menambah tabel/kolom/baris, tidak ada DROP/DELETE, boleh dijalankan berulang. Aplikasi juga membuat tabel/kolom baru otomatis (`includes/ecom_schema.php`), tetapi **data katalog contoh & stok demo hanya masuk lewat berkas SQL**.

## 2. Akun pengujian
Akun Super Admin awal tersedia pada SQL gabungan atau melalui `database/buat_adminparfum.sql`. Username `AdminParfum`; password awal `pwAdmin 123`. Segera ganti password setelah login. Untuk uji manual, daftar pelanggan lewat **Daftar** (email/Gmail wajib).
Skrip uji otomatis (`tests/e2e_ecommerce.py`) membuat sendiri akun pelanggan uji bernama `ujiNNNNNNa/b` (sandi `Passw0rd!`).

## 3. Cara memakai
**Pelanggan:** katalog → *Tambah ke Keranjang* / *Beli Sekarang* → modal **Pilih Varian** (ukuran, jenis parfum, jumlah; harga/stok mengikuti varian) → Keranjang (+/−, Hapus, Ubah Varian) → Checkout (data otomatis, Pickup atau Dikirim, COD) → *Konfirmasi & Buat Pesanan* → ringkasan (bisa dicetak) → **Lacak Pesanan** / Riwayat / Notifikasi.
**Admin:** *Pesanan* → daftar & filter → *Detail*: Konfirmasi → Proses → Siap Diambil/Dikirim → *Konfirmasi Pembayaran COD Diterima* → Selesai; *Tetapkan Ongkir*; *Batalkan / Gagal Diproses* (alasan wajib); riwayat perubahan status lengkap.

### Alur status (nilai internal → tampilan)
| Pickup | Delivery |
|---|---|
| Menunggu Konfirmasi → Pesanan Dikonfirmasi → Sedang Disiapkan → **Siap Diambil** → **Sudah Diambil** (Selesai) | Menunggu Konfirmasi → Pesanan Dikonfirmasi → Sedang Disiapkan → Siap Dikirim → **Sedang Dikirim** → **Diterima Pelanggan** (Selesai) |
Status tambahan: **Dibatalkan** dan **Gagal Diproses** (stok & voucher dikembalikan tepat sekali).
Posisi kurir real-time **tidak** ditampilkan (belum ada integrasi kurir).

### Aturan pembayaran
- **COD aktif**: status pembayaran awal **Belum Dibayar**. Tidak otomatis lunas; admin menekan *Konfirmasi Pembayaran COD Diterima* saat barang diserahkan. Pesanan tidak bisa *Selesai* sebelum COD dikonfirmasi.
- **QRIS**: tampil "QRIS Belum Tersedia — Segera Hadir", tidak bisa dipilih; server menolak `metode=qris` walaupun dikirim manual. Tidak ada pembayaran palsu yang tercatat. Struktur tabel `payments` siap untuk integrasi gateway nanti.
- Dokumen setelah checkout = **ringkasan pemesanan**, bukan bukti lunas.

### Ongkos kirim
Tidak ada tarif karangan. Metode default **"Dikirim ke Alamat"**: ongkir *dikonfirmasi toko* (pesanan masuk dengan ongkir belum ditetapkan; admin mengisi nominal di Detail Pesanan → total & tagihan COD diperbarui, pelanggan diberi notifikasi). Tarif contoh lama (Reguler/Instan/Kargo) **dinonaktifkan**; aktifkan/ubah di **Admin → Pengiriman** bila memiliki tarif sungguhan.

## 4. Data katalog (DATA DEMO)
15 produk: Pria 3, Wanita 3, Unisex 3, Body Mist 2, Travel Size 2, Gift Set 2 — semua ber-gambar utama + galeri, kategori, brand, aroma, varian, SKU, harga, stok. 13 koleksi aroma & 4 brand berfungsi sebagai filter katalog (aroma yang tadinya kosong—Oriental/Amber, Green—diberi produk contoh).
- **Botol**: varian 30/50/100 ml (harga & stok sendiri). **Travel/Gift Set**: varian sesuai paket.
- **Refill**: 10/20/30/50/100 ml × jenis yang tersedia per aroma (Velixir Poseidon: EDT & EDP; Velixir Concordia: EDT, EDC & Attar; Blush Vanilla: EDP & Attar; Musk Tahara: Attar), plus tingkat racikan Regular/Strong. Stok refill dihitung dalam **ml** per varian.
- Seluruh harga, stok, jenis parfum, dan deskripsi bertanda **DATA DEMO** (badge di admin/produk). Tidak ada klaim keaslian/kandungan karangan. **Pemilik wajib memverifikasi & mengganti** di Admin → Produk (editor varian kini punya kolom *Jenis parfum*).
- Stok demo: botol 20 (travel 15, gift set 10) per varian; refill 1.500 ml per varian. Ubah di Admin → Stok.

## 5. Keamanan & integritas
Prepared statements PDO; token CSRF pada semua form/AJAX penting; sesi + cek kepemilikan (pelanggan hanya bisa melihat pesanan sendiri; alamat & keranjang dibaca dari akun yang login); harga, stok, ongkir, diskon, total **dihitung ulang di server** dalam transaksi database dengan `FOR UPDATE` (stok tidak bisa minus; varian harus milik produk yang sama); token checkout sekali pakai + `UNIQUE(orders.checkout_token)` mencegah pesanan ganda; keranjang dikosongkan **hanya setelah** pesanan tersimpan; riwayat status (`order_status_history`) mencatat waktu & pelaku setiap perubahan.

## 6. Menjalankan pengujian otomatis
```
python tests/e2e_ecommerce.py http://localhost/Djakarta-Parfum/ admin "SandiAdminAnda"
```
Hanya butuh Python 3. Membuat akun & pesanan uji — jalankan pada database demo/pengembangan. Hasil pengujian lengkap: `HASIL_PENGUJIAN.md`. Daftar file: `DAFTAR_FILE_DIUBAH.md`.

## 7. Batasan yang perlu diketahui
- Diuji di PHP 8.3 + MariaDB 10.11 (Linux) melalui HTTP sungguhan dan uji DOM JavaScript (jsdom). **Belum diuji langsung di XAMPP Windows dan tampilan visual di peramban sungguhan** (tidak ada peramban di lingkungan kerja); lakukan pemeriksaan visual cepat di desktop/tablet/mobile.
- QRIS, kurir/ongkir otomatis, email notifikasi belum ada (notifikasi internal website aktif).
- Notifikasi per pesanan berupa satu entri yang diperbarui pada tiap milestone (isi terbaru ditampilkan di dashboard pelanggan); riwayat lengkap ada di timeline pesanan.
