<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';
$store = dpStore($pdo);
$faq = [
 ['Apa bedanya parfum refill dan parfum botol?', 'Parfum refill adalah isi ulang yang disiapkan toko sesuai ukuran dan opsi racikan yang tersedia. Parfum botol/kemasan dijual dalam kemasan produk dengan ukuran/SKU yang tersedia.'],
 ['Mengapa pilihan Alcohol / Non-Alcohol tidak ada di semua produk?', 'Opsi tersebut hanya muncul pada produk refill yang memang menyediakannya. Setiap produk memiliki pilihan varian sendiri.'],
 ['Apakah harga berubah menurut ukuran?', 'Ya. Setiap varian (ukuran/opsi) memiliki harga dan stok sendiri; harga akhir dihitung oleh sistem saat Anda memilih varian dan saat checkout.'],
 ['Apakah saya bisa mencoba tester?', 'Tester tersedia di toko untuk produk yang menampilkan label "Tester tersedia di toko". Tester tidak dikirim bersama paket.'],
 ['Bagaimana cara membayar?', 'Metode yang aktif ditampilkan saat checkout (misalnya QRIS, transfer bank/e-wallet, atau COD bila diaktifkan). Pesanan non-COD diproses setelah pembayaran terverifikasi.'],
 ['Bagaimana cara melacak pesanan?', 'Buka halaman Lacak Pesanan dan masukkan kode pesanan; pelanggan yang login dapat melihat riwayat pesanan di akun.'],
 ['Jam operasional?', $store['jam'] . '.'],
];
dpPageStart($pdo, ['title' => 'FAQ', 'base' => '../']);
?>
<section class="dp-pagehead"><div class="dp-wrap"><h1>Pertanyaan Umum</h1><p>Jawaban singkat seputar belanja di Djakarta Parfum.</p></div></section>
<div class="dp-wrap dp-section" style="max-width:860px"><?php foreach ($faq as [$q, $a]): ?>
  <details class="dp-box" style="margin-bottom:10px"><summary style="cursor:pointer;font-weight:600"><?= e($q) ?></summary><p style="margin:10px 0 0"><?= e($a) ?></p></details><?php endforeach; ?></div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
