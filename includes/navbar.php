<?php
/**
 * Navbar Djakarta Parfum untuk halaman lama yang masih memakai `include 'includes/navbar.php'`
 * (keranjang, checkout, bayar, pesanan, akun). Menampilkan header yang sama dengan halaman publik.
 * Halaman pemanggil dapat mengisi $base ('' atau '../') dan $activeNav.
 */
require_once __DIR__ . '/dp_layout.php';
if (isset($pdo) && $pdo instanceof PDO && function_exists('erpTrackVisit')) erpTrackVisit($pdo);
$base = $base ?? ((basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'user') ? '../' : '');
?>
<link href="<?= e($base) ?>assets/vendor/fonts/fonts.css" rel="stylesheet">
<link rel="stylesheet" href="<?= e($base) ?>assets/dp.css?v=1">
<script>document.body.classList.add('dp');document.body.dataset.base=<?= json_encode($base) ?>;document.body.dataset.csrf=<?= json_encode(hcCsrfToken()) ?>;document.body.dataset.login=<?= isset($_SESSION['user_id']) ? '"1"' : '"0"' ?>;</script>
<?php dpRenderHeader($pdo, $base, (string)($activeNav ?? '')); ?>
