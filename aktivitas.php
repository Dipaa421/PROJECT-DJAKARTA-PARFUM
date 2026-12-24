<?php
$activePage = 'aktivitas';
$pageTitle = 'Riwayat Aktivitas';
require __DIR__ . '/_header.php';
$modul = preg_replace('/[^a-z_]/', '', (string)($_GET['modul'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT * FROM admin_activity_logs WHERE 1=1'; $params = [];
if ($modul !== '') { $sql .= ' AND modul = ?'; $params[] = $modul; }
if ($q !== '') { $sql .= ' AND (username LIKE ? OR aksi LIKE ? OR detail LIKE ?)'; $l = '%' . $q . '%'; array_push($params, $l, $l, $l); }
$st = $pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300'); $st->execute($params); $rows = $st->fetchAll();
$mods = $pdo->query('SELECT DISTINCT modul FROM admin_activity_logs ORDER BY modul')->fetchAll(PDO::FETCH_COLUMN);
?>
<div class="breadcrumb">Dashboard / Pengaturan / Riwayat Aktivitas</div>
<div class="page-heading"><div><strong>Riwayat Aktivitas Administrator</strong><p>Login, perubahan produk/harga/stok, status pesanan, pembayaran, refund, pengaturan, dan pengguna.</p></div></div>
<section class="panel data-card">
<form class="filter-bar" method="get" style="padding:12px"><input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari pengguna/aksi/detail"><select class="filter-select" name="modul"><option value="">Semua modul</option><?php foreach ($mods as $m): ?><option <?=$modul===$m?'selected':''?>><?=e($m)?></option><?php endforeach; ?></select><button class="btn btn-ghost btn-sm">Terapkan</button></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Aksi</th><th>Detail</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?=e(date('d M Y H:i:s', strtotime($r['created_at'])))?></td><td><?=e($r['username'])?></td><td><span class="tag-pill"><?=e($r['modul'])?></span></td><td><?=e($r['aksi'])?></td><td><small><?=e(mb_substr((string)$r['detail'], 0, 200))?></small></td><td><?=e($r['ip'])?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada aktivitas tercatat.</strong></div></td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__ . '/_footer.php'; ?>
