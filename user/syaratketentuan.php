<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';
$key = 'syaratketentuan';
$custom = siteGet($pdo, 'page_' . $key, '');
dpPageStart($pdo, ['title' => 'Syarat & Ketentuan', 'base' => '../']);
?>
<section class="dp-pagehead"><div class="dp-wrap"><h1>Syarat & Ketentuan</h1></div></section>
<div class="dp-wrap dp-section" style="max-width:860px"><div class="dp-box">
<?php if ($custom !== ''): ?><?= nl2br(e($custom)) ?>
<?php elseif ($key === 'syaratketentuan'): ?>
<h3>Pemesanan &amp; Harga</h3><p>Harga, stok, dan ketersediaan varian ditampilkan sesuai data toko dan dihitung ulang saat checkout. Pesanan non-COD diproses setelah pembayaran terverifikasi.</p>
<h3>Produk</h3><p>Informasi produk (aroma, ukuran, konsentrasi, merek) mengikuti data yang diisi toko. Tester hanya tersedia di toko.</p>
<h3>Pengiriman &amp; Pengambilan</h3><p>Area, biaya, dan estimasi pengiriman mengikuti pengaturan toko. Pesanan pickup diambil di toko pada jam operasional.</p>
<h3>Pembatalan &amp; Pengembalian</h3><p>Pembatalan dan pengajuan retur/refund mengikuti kebijakan toko dan ditangani melalui layanan pelanggan.</p>
<p class="dp-card-meta">Teks ini adalah templat awal. Pemilik toko dapat menggantinya di Admin → Tampilan (kunci page_syaratketentuan) setelah ditinjau.</p>
<?php else: ?>
<h3>Data yang Kami Kumpulkan</h3><p>Nama, nomor HP, email (opsional), alamat pengiriman, dan riwayat pesanan yang Anda berikan saat mendaftar dan berbelanja.</p>
<h3>Penggunaan Data</h3><p>Data dipakai untuk memproses pesanan, pembayaran, pengiriman, dan layanan pelanggan. Password disimpan dalam bentuk hash.</p>
<h3>Keamanan</h3><p>Kami menerapkan pembatasan akses dan validasi pada sistem. Hubungi kami bila ingin memperbarui atau menghapus data akun.</p>
<p class="dp-card-meta">Teks ini adalah templat awal. Pemilik toko wajib meninjau dan menyesuaikannya (kunci page_kebijakanprivasi di Admin → Tampilan).</p>
<?php endif; ?>
</div></div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
