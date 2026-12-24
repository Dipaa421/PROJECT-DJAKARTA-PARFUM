# Akun Demo

> Hanya untuk pengujian/demonstrasi (env `development`). Hapus semua dengan `php database/clear_demo.php --yes` sebelum go-live.

## Pelanggan demo (dibuat oleh `database/seed_demo.sql`, ditandai `is_demo=1`)
Sandi semua akun: **`Demo#2026`** (disimpan sebagai `password_hash`, bukan teks).

| Username | Nama | Catatan |
|---|---|---|
| demo_aulia | Aulia Rahmawati | 2 alamat, 3 favorit, pesanan Selesai/Dikirim |
| demo_budi | Budi Santoso | pesanan Selesai & Siap Diantar |
| demo_citra | Citra Dewi | pesanan Selesai & Diproses |
| demo_dimas | Dimas Pratama | pesanan Selesai & Diproses |
| demo_eka | Eka Putri | pesanan Selesai & Menunggu pembayaran |
| demo_fajar | Fajar Nugroho | pesanan Selesai (pickup) & Menunggu |
| demo_gita | Gita Lestari | pesanan Selesai & Dibatalkan |
| demo_hendra | Hendra Wijaya | pesanan Dikirim & Dibatalkan |

Voucher demo: `DEMOHEMAT10` (10%, min. Rp100.000), `DEMOONGKIR` (Rp15.000, min. Rp150.000), `DEMOWELCOME` (5%).

## Admin
**Tidak ada akun admin bawaan.** Buat sendiri: `php database/create_admin.php <username> "Nama" email` (sandi diminta interaktif atau env `DP_ADMIN_PASSWORD`). Jangan memakai sandi lemah; jangan commit sandi ke repositori.

## Pembayaran demo
Pada env `development`, checkout menampilkan rekening/e-wallet **fiktif** bertanda DEMO dan halaman bayar menyediakan tombol simulasi (Berhasil / Menunggu / Gagal / Kedaluwarsa) yang hanya bekerja pada pesanan bertanda DEMO. Pada `production` mode ini mati otomatis.
