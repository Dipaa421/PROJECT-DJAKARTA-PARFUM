<?php
// Struk pembayaran digital. Pemilik pesanan (setelah pesanan selesai) atau admin yang login.
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$isAdmin = isset($_SESSION['admin_id']);
if (!$isAdmin && !isset($_SESSION['user_id'])) { header('Location: login.php?role=user'); exit; }

if ($isAdmin) {
    $st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ?'); $st->execute([$id]);
} else {
    $st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?'); $st->execute([$id, $_SESSION['user_id']]);
}
$o = $st->fetch();
if (!$o) { header('Location: ' . ($isAdmin ? 'admin/pesanan.php' : 'user/riwayat_pesanan.php')); exit; }
$selesai = $o['status'] === 'Selesai';
$it = $pdo->prepare('SELECT * FROM order_items WHERE id_order = ?'); $it->execute([$id]);
$items = $it->fetchAll();
$back = $isAdmin ? 'admin/pesanan_detail.php?id=' . $id : 'user/riwayat_pesanan.php#order-' . $id;
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Struk <?= $h($o['kode_pesanan']) ?> | Djakarta Parfum</title>
<?php require __DIR__ . '/includes/head_icons.php'; ?>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,ui-sans-serif,system-ui,"Segoe UI",sans-serif;background:#f3f1ed;color:#221a16;padding:24px 14px;min-height:100vh}
.wrap{max-width:430px;margin:0 auto}
.bar{display:flex;gap:8px;margin-bottom:14px}
.bar a,.bar button{flex:1;text-align:center;padding:11px;border-radius:12px;border:1.5px solid #d4ccbd;background:#fff;color:#3a342d;font-weight:700;font-size:.9rem;text-decoration:none;cursor:pointer}
.bar button{background:#3a342d;color:#fff;border-color:#3a342d}
.receipt{background:#fff;border-radius:18px;padding:26px 22px;box-shadow:0 18px 50px rgba(50,32,25,.14);position:relative}
.receipt:after{content:"";position:absolute;left:0;right:0;bottom:-8px;height:8px;background:radial-gradient(circle at 6px 0,#fff 6px,transparent 7px) repeat-x;background-size:14px 8px}
.brand{text-align:center;margin-bottom:14px}.brand img{width:54px;height:54px;border-radius:50%}
.brand strong{display:block;font-size:1.15rem;margin-top:6px}.brand span{font-size:.75rem;color:#6f665a;letter-spacing:.08em;text-transform:uppercase}
.stamp{margin:12px auto;width:max-content;padding:5px 16px;border:2px solid #2e8b57;color:#2e8b57;font-weight:800;letter-spacing:.14em;border-radius:8px;transform:rotate(-3deg)}
.stamp.wait{border-color:#caaa72;color:#caaa72}
.meta,.row{display:flex;justify-content:space-between;gap:12px;font-size:.86rem;padding:3px 0}
.meta span:first-child,.row span:first-child{color:#6f665a}.meta span:last-child{text-align:right;font-weight:600}
hr{border:0;border-top:1.5px dashed #ddd7ca;margin:13px 0}
.item{display:flex;justify-content:space-between;gap:10px;font-size:.9rem;padding:5px 0}.item small{display:block;color:#6f665a}
.total{font-size:1.1rem;font-weight:800}.total span:first-child{color:#221a16}
.foot{text-align:center;font-size:.78rem;color:#6f665a;margin-top:14px;line-height:1.55}
.note{background:#f0ede7;border:1px solid #dcd5c8;color:#3a3732;padding:11px 13px;border-radius:12px;font-size:.85rem;margin-bottom:12px}
@media print{body{background:#fff;padding:0}.bar,.note{display:none}.receipt{box-shadow:none;border-radius:0}.receipt:after{display:none}}
</style>
</head>
<body>
<div class="wrap">
  <div class="bar"><a href="<?= $h($back) ?>">&larr; Kembali</a><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
  <?php if (!$selesai): ?><div class="note">Struk final tersedia setelah pesanan selesai diantar. Status sekarang: <strong><?= $h($o['status']) ?></strong>.</div><?php endif; ?>
  <div class="receipt">
    <div class="brand"><img src="assets/logo-round.png" alt=""><strong>Djakarta Parfum</strong><span>Parfum</span></div>
    <div class="stamp <?= $selesai ? '' : 'wait' ?>"><?= $selesai ? 'LUNAS' : 'BELUM LUNAS' ?></div>
    <hr>
    <div class="meta"><span>No. Pesanan</span><span><?= $h($o['kode_pesanan']) ?></span></div>
    <div class="meta"><span>Tanggal</span><span><?= $h(date('d M Y, H:i', strtotime($o['created_at']))) ?></span></div>
    <div class="meta"><span>Penerima</span><span><?= $h($o['nama_penerima']) ?></span></div>
    <div class="meta"><span>No. HP</span><span><?= $h($o['no_hp']) ?></span></div>
    <div class="meta"><span>Alamat</span><span><?= $h($o['alamat_pengiriman']) ?></span></div>
    <hr>
    <?php $loyRow = null; foreach ($items as $i): if (!empty($i['is_loyalty_reward'])) { $loyRow = $i; ?>
      <div class="item"><div><?= $h($i['nama_produk']) ?><small>1 &times; <?= formatRupiah($i['harga_normal'] ?? 0) ?></small></div><div><?= formatRupiah($i['harga_normal'] ?? 0) ?></div></div>
    <?php continue; } ?>
      <div class="item"><div><?= $h($i['nama_produk']) ?><small><?= (int)$i['qty'] ?> &times; <?= formatRupiah($i['harga_satuan']) ?></small></div><div><?= formatRupiah($i['subtotal']) ?></div></div>
    <?php endforeach; ?>
    <?php if ($loyRow): ?><div class="item"><div>Loyalty Reward Discount</div><div style="color:#2e8b57">-<?= formatRupiah($loyRow['harga_normal'] ?? 0) ?></div></div><?php endif; ?>
    <?php $loyDiscRow = (float)($o['loyalty_discount'] ?? 0); if (!$loyRow && $loyDiscRow > 0): ?><div class="item"><div>Loyalty Reward Discount</div><div style="color:#2e8b57">-<?= formatRupiah($loyDiscRow) ?></div></div><?php endif; ?>
    <hr>
    <div class="row"><span>Subtotal produk</span><span><?= formatRupiah($o['subtotal_produk']) ?></span></div>
    <div class="row"><span>Ongkos kirim (<?= $h($o['label_pengiriman']) ?>)</span><span><?= formatRupiah($o['ongkir']) ?></span></div>
    <?php if ((float)($o['voucher_discount'] ?? 0) > 0): ?><div class="row"><span>Diskon voucher<?= !empty($o['voucher_code']) ? ' (' . $h($o['voucher_code']) . ')' : '' ?></span><span style="color:#2e8b57">-<?= formatRupiah($o['voucher_discount']) ?></span></div><?php endif; ?>
    <div class="row total"><span>Total bayar</span><span><?= formatRupiah($o['total_bayar']) ?></span></div>
    <div class="row"><span>Metode pembayaran</span><span><?= $h($o['metode_pembayaran'] === 'COD' ? 'COD (bayar di tempat)' : $o['metode_pembayaran']) ?></span></div>
    <hr>
    <div class="foot">Terima kasih sudah memesan di Djakarta Parfum.<br>Struk ini sah sebagai bukti pembayaran digital.</div>
  </div>
</div>
</body>
</html>
