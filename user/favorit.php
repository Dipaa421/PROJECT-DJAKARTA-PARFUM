<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_account.php';
$user = dpRequireUser($pdo);
$st = $pdo->prepare(dpProductSelect($pdo) . ' JOIN wishlist w ON w.id_produk = p.id WHERE w.id_user = ? AND ' . DP_ACTIVE_SQL . ' ORDER BY w.created_at DESC');
$st->execute([(int)$user['id_user']]); $rows = $st->fetchAll();
dpAccountStart($pdo, $user, 'favorit', 'Favorit Saya');
?>
<h1>Favorit Saya</h1>
<?php if (!$rows): ?><div class="dp-empty"><p><b>Belum ada produk favorit.</b></p><p>Tekan ikon hati pada produk untuk menyimpannya di sini.</p><a class="dp-btn dp-btn-dark" href="../katalog.php">Jelajahi Katalog</a></div>
<?php else: $ids = array_column($rows, 'id'); ?><div class="dp-grid c3"><?php foreach ($rows as $p) echo dpProductCard($pdo, $p, '../', array_map('intval', $ids)); ?></div><?php endif; ?>
<?php dpAccountEnd($pdo); ?>
