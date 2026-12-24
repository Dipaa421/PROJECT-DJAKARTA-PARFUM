# Hasil Pengujian — Djakarta Parfum (alur e-commerce final)

Lingkungan: PHP 8.3.6, MariaDB 10.11, server `php -S`; instalasi **dari nol** (install → seed → katalog → migration) lalu `tests/e2e_ecommerce.py`.
Ringkasan: **67 pemeriksaan lulus, 0 gagal.** Seluruh halaman pelanggan & admin dicrawl: **0 error/warning PHP**.
Uji DOM JavaScript (jsdom) modal Pilih Varian: tombol nonaktif sebelum varian dipilih, harga/stok/subtotal mengikuti varian, tambah ke keranjang memperbarui badge — tanpa error JS.


### A. Produk & katalog

- ✅ 15 produk tampil di katalog (halaman 1)
- ✅ semua 15 produk dapat ditemukan lewat pagination
- ✅ semua produk punya halaman detail, gambar & harga
- ✅ filter kategori menghasilkan produk (6)
- ✅ filter brand menghasilkan produk (6)
- ✅ filter aroma menghasilkan produk (4)
- ✅ filter konsentrasi menghasilkan produk (7)
- ✅ filter konsentrasi Attar menghasilkan produk (3)
- ✅ halaman koleksi aroma memuat 13 koleksi
- ✅ halaman brand memuat 4 brand
- ✅ refill: ukuran 10/20/30/50/100 ml
- ✅ refill: jenis parfum hanya yang tersedia (EDP, Attar)
- ✅ Poseidon: hanya EDT & EDP (tidak ada EDC/Attar)
- ✅ harga refill berbeda per ukuran & jenis
- ✅ botol Mykonos Reflection: 30/50/100 ml dengan harga & stok sendiri

### B. Keranjang

- ✅ tanpa varian ditolak
- ✅ varian milik produk lain ditolak
- ✅ tambah 30 ml x2
- ✅ tambah 50 ml x1
- ✅ tambah refill
- ✅ tambah qty: subtotal 3 x 30 ml = 360.000
- ✅ kurangi qty -> total & jumlah unit diperbarui
- ✅ jumlah dibatasi stok
- ✅ ubah varian 30 -> 100 ml (harga mengikuti)
- ✅ hapus produk -> total berubah
- ✅ refresh: isi keranjang tidak hilang (database)
- ✅ keranjang akun lain tidak tercampur

### C. Checkout COD Pickup

- ✅ data pelanggan terisi otomatis (nama, telepon, email)
- ✅ QRIS tampil "Belum Tersedia" & tidak bisa dipilih
- ✅ info toko untuk pickup tampil
- ✅ QRIS ditolak server
- ✅ validasi email
- ✅ validasi nomor telepon
- ✅ token tidak valid ditolak
- ✅ pesanan pickup dibuat (total dari browser diabaikan)
- ✅ ringkasan: COD, Belum Dibayar, Menunggu Konfirmasi
- ✅ ringkasan: tombol Cetak & Lacak, bukan bukti lunas
- ✅ keranjang dikosongkan setelah pesanan tersimpan

### D. Checkout COD Delivery (+ anti double submit)

- ✅ alamat wajib saat dikirim
- ✅ pesanan delivery dibuat
- ✅ kirim ulang (token sama) tidak membuat pesanan baru
- ✅ ringkasan delivery: alamat, patokan, ongkir dikonfirmasi toko
- ✅ alamat tersimpan di buku alamat

### E. QRIS

- ✅ tidak ada pembayaran QRIS yang tercatat

### F. Admin & tracking

- ✅ pesanan masuk tampil di admin
- ✅ COD tidak bisa dilunasi sebelum barang siap
- ✅ admin -> Pesanan Dikonfirmasi
- ✅ admin -> Sedang Disiapkan
- ✅ admin -> Siap Diambil
- ✅ Selesai ditolak sebelum COD diterima
- ✅ admin konfirmasi COD diterima -> Lunas
- ✅ pickup selesai = Sudah Diambil
- ✅ pelanggan melihat timeline + waktu + status pembayaran Lunas
- ✅ batal tanpa alasan ditolak (pesanan tetap aktif)
- ✅ admin menetapkan ongkir -> total berubah
- ✅ admin -> Pesanan Dikonfirmasi
- ✅ admin -> Sedang Disiapkan
- ✅ admin -> Siap Dikirim
- ✅ admin -> Sedang Dikirim
- ✅ pelanggan melihat status Sedang Dikirim
- ✅ delivery selesai = Diterima Pelanggan
- ✅ notifikasi pesanan tampil di dashboard pelanggan
- ✅ riwayat pesanan menampilkan kedua pesanan
- ✅ pelanggan lain TIDAK bisa membuka pesanan orang
- ✅ ringkasan pesanan orang lain tertutup
- ✅ admin batalkan dengan alasan
- ✅ pelanggan melihat alasan pembatalan

## Pemetaan ke skenario di prompt
- **A Produk** → bagian "A. Produk & katalog". **B Keranjang** → "B". **C COD Pickup** → "C". **D COD Delivery** → "D".
- **E QRIS** → pada "C" (QRIS tidak bisa dipilih & ditolak server; tidak ada pembayaran tercatat) dan terverifikasi di database (hanya metode COD pada tabel `payments`).
- **F Tracking** → "F" (admin mengubah status → pelanggan melihat timeline + waktu; pelanggan lain tidak bisa membuka pesanan).
