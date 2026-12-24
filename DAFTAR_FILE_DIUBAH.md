# Daftar file yang diperbaiki / ditambah

## Diperbaiki (file lama)
- `admin/analitik.php`
- `admin/dashboard.php`
- `admin/laporan.php`
- `admin/pesanan.php`
- `admin/pesanan_detail.php`
- `admin/tampilan.php`
- `assets/dp.js`
- `cart_action.php`
- `checkout.php`
- `detail_menu.php`
- `includes/admin_setup.php`
- `includes/cart.php`
- `includes/db.php`
- `includes/dp_account.php`
- `includes/dp_layout.php`
- `includes/erp_core.php`
- `includes/finance.php`
- `includes/notify.php`
- `includes/parfum.php`
- `includes/parfum_admin.php`
- `includes/payments.php`
- `includes/report_export.php`
- `katalog.php`
- `keranjang.php`
- `pesanan_sukses.php`
- `user/alamat.php`
- `user/daftar.php`
- `user/pesanan_detail.php`
- `user/riwayat_pesanan.php`
- `user/tracking.php`

## Baru
- `DAFTAR_FILE_DIUBAH.md`
- `HASIL_PENGUJIAN.md`
- `PANDUAN_FINAL.md`
- `PANDUAN_KATALOG_MANUAL.txt`
- `assets/ecom.css`
- `assets/picker.js`
- `database/db_parfum_siap_import.sql`
- `database/seed_katalog_manual.sql`
- `docs/KATALOG_MANUAL.csv`
- `includes/ecom_schema.php`
- `includes/order_view.php`
- `migrations/20261218_ecommerce_final.sql`
- `tests/dp_http.py`
- `tests/e2e_ecommerce.py`

## Ringkasan perubahan utama
- **Keranjang** `includes/cart.php`, `cart_action.php`, `keranjang.php`: tersimpan di tabel `carts`/`cart_items` per akun (tamu: session, digabung saat login); +/−, hapus, ubah varian via AJAX; harga & stok dari database.
- **Modal Pilih Varian** `assets/picker.js`, `assets/ecom.css`, `includes/dp_layout.php`, `assets/dp.js`, `detail_menu.php`.
- **Checkout** `checkout.php`: data akun otomatis, Pickup/Dikirim, alamat terstruktur, COD aktif, QRIS nonaktif (ditolak server), ringkasan, transaksi + token anti ganda.
- **Pesanan**: `pesanan_sukses.php`, `user/pesanan_detail.php`, `user/tracking.php`, `user/riwayat_pesanan.php`, `includes/order_view.php` (timeline, label status, cetak).
- **Admin**: `admin/pesanan.php`, `admin/pesanan_detail.php`, `includes/admin_setup.php` (status Dikonfirmasi/Gagal Diproses, alasan wajib, COD diterima, set ongkir), `admin/tampilan.php`, `includes/parfum_admin.php` (jenis parfum varian).
- **Database**: `includes/ecom_schema.php`, `migrations/20261218_ecommerce_final.sql`, `database/db_parfum_siap_import.sql`.
- **Katalog**: filter konsentrasi mencakup varian refill (`katalog.php`), grup varian Jenis Parfum (`includes/parfum.php`).
- **Akun**: email wajib saat daftar (`user/daftar.php`); alamat terstruktur (`user/alamat.php`, `includes/dp_account.php`).
