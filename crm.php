<?php
$activePage = 'crm';
$pageTitle = 'CRM';
require __DIR__ . '/_header.php';

const CRM_LEAD_STATUS = ['Baru', 'Dihubungi', 'Prospek', 'Konversi', 'Tidak Tertarik'];
const CRM_CHANNELS = ['Catatan', 'Telepon', 'WhatsApp', 'Email', 'Kunjungan', 'Lainnya'];
const CRM_SOURCES = ['Walk-in', 'Instagram', 'WhatsApp', 'Referral', 'Event', 'Lainnya'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'crm.php';
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? ''); $adm = (int)$_SESSION['admin_id'];
        if ($action === 'lead_save') {
            $id = (int)($_POST['id'] ?? 0); $nama = trim((string)($_POST['nama'] ?? '')); $email = trim((string)($_POST['email'] ?? '')); $tel = preg_replace('/[\s\-().]+/', '', (string)($_POST['telepon'] ?? ''));
            $sumber = in_array($_POST['sumber'] ?? '', CRM_SOURCES, true) ? $_POST['sumber'] : 'Lainnya'; $status = in_array($_POST['status'] ?? '', CRM_LEAD_STATUS, true) ? $_POST['status'] : 'Baru';
            if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama lead wajib diisi.');
            if ($email === '' && $tel === '') throw new RuntimeException('Isi minimal email atau telepon.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email tidak valid.');
            if ($tel !== '' && !preg_match('/^\+?[0-9]{9,15}$/', $tel)) throw new RuntimeException('Telepon tidak valid.');
            // Cegah data ganda: lead tidak boleh sama dengan pelanggan terdaftar (email / no HP).
            $dupU = $pdo->prepare('SELECT id_user FROM `user` WHERE (email <> \'\' AND email = ?) OR (no_hp <> \'\' AND no_hp = ?) LIMIT 1'); $dupU->execute([$email, $tel]);
            if ($dupU->fetchColumn()) throw new RuntimeException('Kontak ini sudah terdaftar sebagai pelanggan. Gunakan data pelanggan, bukan lead.');
            $dupL = $pdo->prepare('SELECT id FROM crm_leads WHERE id <> ? AND ((? <> \'\' AND email = ?) OR (? <> \'\' AND telepon = ?)) LIMIT 1'); $dupL->execute([$id, $email, $email, $tel, $tel]);
            if ($dupL->fetchColumn()) throw new RuntimeException('Lead dengan email/telepon yang sama sudah ada.');
            if ($id > 0) $pdo->prepare('UPDATE crm_leads SET nama=?, email=?, telepon=?, sumber=?, status=?, catatan=?, updated_at=NOW() WHERE id=?')->execute([$nama, $email ?: null, $tel ?: null, $sumber, $status, trim((string)($_POST['catatan'] ?? '')) ?: null, $id]);
            else $pdo->prepare('INSERT INTO crm_leads (nama,email,telepon,sumber,status,catatan,dibuat_oleh) VALUES (?,?,?,?,?,?,?)')->execute([$nama, $email ?: null, $tel ?: null, $sumber, $status, trim((string)($_POST['catatan'] ?? '')) ?: null, $adm]);
            adminLog($pdo, 'crm', 'lead_simpan', $nama); adminFlash('success', 'Lead disimpan.'); $back = 'crm.php?tab=lead';
        } elseif ($action === 'lead_delete') {
            $pdo->prepare('DELETE FROM crm_interactions WHERE lead_id = ?')->execute([(int)$_POST['id']]);
            $pdo->prepare('DELETE FROM crm_leads WHERE id = ?')->execute([(int)$_POST['id']]); adminLog($pdo, 'crm', 'lead_hapus', '#' . (int)$_POST['id']); adminFlash('success', 'Lead dihapus.'); $back = 'crm.php?tab=lead';
        } elseif ($action === 'note') {
            $uid = (int)($_POST['user_id'] ?? 0); $lid = (int)($_POST['lead_id'] ?? 0); $txt = trim((string)($_POST['ringkasan'] ?? ''));
            if (($uid <= 0 && $lid <= 0) || $txt === '' || mb_strlen($txt) > 500) throw new RuntimeException('Isi catatan interaksi (maks 500 karakter).');
            $jenis = in_array($_POST['jenis'] ?? '', CRM_CHANNELS, true) ? $_POST['jenis'] : 'Catatan';
            $pdo->prepare('INSERT INTO crm_interactions (user_id, lead_id, jenis, ringkasan, admin_id) VALUES (?,?,?,?,?)')->execute([$uid ?: null, $lid ?: null, $jenis, $txt, $adm]);
            adminLog($pdo, 'crm', 'interaksi', ($uid ? "user #$uid" : "lead #$lid")); adminFlash('success', 'Interaksi dicatat.'); $back = $uid ? 'crm.php?user=' . $uid : 'crm.php?tab=lead';
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect($back);
}
$csrf = adminCsrfToken();
$tab = ($_GET['tab'] ?? '') === 'lead' ? 'lead' : 'pelanggan';
$base = erpRevenueCond('o');
// Statistik per pelanggan dihitung langsung dari pesanan (tanpa menyalin data).
$agg = 'SELECT u.id_user, u.nama, u.username, u.email, u.no_hp, u.status, u.created_at,
        COUNT(o.id_order) n, COALESCE(SUM(CASE WHEN ' . $base . ' THEN o.total_bayar ELSE 0 END),0) total, MAX(o.created_at) terakhir
        FROM `user` u LEFT JOIN orders o ON o.id_user = u.id_user GROUP BY u.id_user';
function crmSegment(array $r): string {
    if ((int)$r['n'] === 0) return 'Baru (belum pernah order)';
    $days = (time() - strtotime($r['terakhir'])) / 86400;
    if ($days > 60) return 'Tidak aktif';
    if ((int)$r['n'] >= 5) return 'Frekuensi tinggi';
    return 'Aktif';
}
?>
<div class="breadcrumb">Dashboard / Marketing / CRM</div>
<div class="page-heading"><div><strong>CRM — Hubungan Pelanggan</strong><p>Data bersumber dari akun dan riwayat pesanan. Segmen dihitung otomatis dari aktivitas pelanggan.</p></div></div>
<div class="chips" style="margin-bottom:12px"><a class="chip-link <?=$tab==='pelanggan'?'active':''?>" href="crm.php" data-nav>Pelanggan & Segmentasi</a><a class="chip-link <?=$tab==='lead'?'active':''?>" href="crm.php?tab=lead" data-nav>Leads / Calon Pelanggan</a></div>

<?php if ((int)($_GET['user'] ?? 0) > 0):
    $st = $pdo->prepare('SELECT * FROM (' . $agg . ') t WHERE id_user = ?'); $st->execute([(int)$_GET['user']]); $c = $st->fetch();
    if ($c): $ints = $pdo->prepare('SELECT i.*, a.username FROM crm_interactions i LEFT JOIN admin a ON a.id = i.admin_id WHERE i.user_id = ? ORDER BY i.id DESC LIMIT 50'); $ints->execute([(int)$c['id_user']]); $ints = $ints->fetchAll();
    $ords = $pdo->prepare('SELECT kode_pesanan, total_bayar, status, created_at FROM orders WHERE id_user = ? ORDER BY id_order DESC LIMIT 10'); $ords->execute([(int)$c['id_user']]); $ords = $ords->fetchAll(); ?>
<p><a href="crm.php" data-nav>← Kembali</a> · <a href="pelanggan.php?id=<?=(int)$c['id_user']?>" data-nav>Profil lengkap</a></p>
<section class="kpi-grid"><?=adminKpi($c['nama'], crmSegment($c), 'users', 'brown', '@' . $c['username'])?><?=adminKpi('Total belanja (lunas)', formatRupiah($c['total']), 'wallet', 'green', (int)$c['n'] . ' pesanan')?><?=adminKpi('Terakhir order', $c['terakhir'] ? date('d M Y', strtotime($c['terakhir'])) : 'Belum ada', 'clock', 'orange', 'Riwayat transaksi pelanggan')?></section>
<div class="expense-layout"><section class="panel form-panel"><div class="panel-head"><div class="panel-title">Catat interaksi / catatan</div></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="note"><input type="hidden" name="user_id" value="<?=(int)$c['id_user']?>">
<div class="form-group"><label class="form-label">Jenis</label><select class="form-select" name="jenis"><?php foreach (CRM_CHANNELS as $j): ?><option><?=e($j)?></option><?php endforeach; ?></select></div>
<div class="form-group"><label class="form-label">Ringkasan</label><textarea class="form-input" name="ringkasan" rows="3" maxlength="500" required></textarea></div>
<div class="form-actions"><button class="btn btn-primary">Simpan</button></div></form></section>
<section class="panel data-card"><div style="padding:12px"><h4>Riwayat interaksi</h4><?php foreach ($ints as $i): ?><p><small><?=e(date('d M Y H:i', strtotime($i['created_at'])))?> · <b><?=e($i['jenis'])?></b> · <?=e($i['username'] ?? '—')?><br><?=e($i['ringkasan'])?></small></p><?php endforeach; if (!$ints) echo '<p class="muted">Belum ada interaksi.</p>'; ?>
<h4>Pesanan terbaru</h4><?php foreach ($ords as $o): ?><p><small><?=e($o['kode_pesanan'])?> · <?=formatRupiah($o['total_bayar'])?> · <?=e($o['status'])?></small></p><?php endforeach; ?></div></section></div>
<?php endif; ?>

<?php elseif ($tab === 'pelanggan'):
    $rows = $pdo->query($agg . ' ORDER BY total DESC LIMIT 500')->fetchAll();
    $seg = []; foreach ($rows as $k => $r) { $rows[$k]['seg'] = crmSegment($r); $seg[$rows[$k]['seg']] = ($seg[$rows[$k]['seg']] ?? 0) + 1; }
    $sf = (string)($_GET['seg'] ?? ''); if ($sf !== '') $rows = array_values(array_filter($rows, fn($r) => $r['seg'] === $sf)); ?>
<section class="kpi-grid"><?php foreach (['Aktif','Frekuensi tinggi','Tidak aktif','Baru (belum pernah order)'] as $s): ?><?=adminKpi($s, (string)($seg[$s] ?? 0), 'users', 'brown', 'Pelanggan')?><?php endforeach; ?></section>
<section class="panel data-card"><div class="chips" style="padding:12px"><a class="chip-link <?=$sf===''?'active':''?>" href="crm.php" data-nav>Semua</a><?php foreach (array_keys($seg) as $s): ?><a class="chip-link <?=$sf===$s?'active':''?>" href="crm.php?seg=<?=urlencode($s)?>" data-nav><?=e($s)?></a><?php endforeach; ?></div>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Pelanggan</th><th>Segmen</th><th>Pesanan</th><th>Total (lunas)</th><th>Terakhir order</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?=e($r['nama'])?></strong><br><small class="muted"><?=e($r['email'] ?: $r['no_hp'] ?: '@'.$r['username'])?></small></td><td><span class="tag-pill"><?=e($r['seg'])?></span></td><td><?=(int)$r['n']?></td><td><?=formatRupiah($r['total'])?></td><td><?=$r['terakhir']?e(date('d M Y', strtotime($r['terakhir']))):'—'?></td><td><a class="btn btn-ghost btn-sm" href="crm.php?user=<?=(int)$r['id_user']?>" data-nav>Detail</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada pelanggan.</strong></div></td></tr><?php endif; ?></tbody></table></div></section>

<?php else:
    $leads = $pdo->query('SELECT * FROM crm_leads ORDER BY id DESC LIMIT 300')->fetchAll();
    $edit = null; foreach ($leads as $l) if ((int)$l['id'] === (int)($_GET['edit'] ?? 0)) $edit = $l; ?>
<div class="expense-layout"><section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=$edit?'Edit Lead':'Tambah Lead'?></div></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="lead_save"><input type="hidden" name="id" value="<?=(int)($edit['id'] ?? 0)?>">
<div class="form-group-grid"><div class="form-group"><label class="form-label">Nama</label><input class="form-input" name="nama" required maxlength="100" value="<?=e($edit['nama'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Email</label><input class="form-input" type="email" name="email" value="<?=e($edit['email'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Telepon</label><input class="form-input" name="telepon" value="<?=e($edit['telepon'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Sumber</label><select class="form-select" name="sumber"><?php foreach (CRM_SOURCES as $s): ?><option <?=($edit['sumber'] ?? '')===$s?'selected':''?>><?=e($s)?></option><?php endforeach; ?></select></div>
<div class="form-group"><label class="form-label">Status</label><select class="form-select" name="status"><?php foreach (CRM_LEAD_STATUS as $s): ?><option <?=($edit['status'] ?? 'Baru')===$s?'selected':''?>><?=e($s)?></option><?php endforeach; ?></select></div>
<div class="form-group full"><label class="form-label">Catatan</label><textarea class="form-input" name="catatan" rows="2"><?=e($edit['catatan'] ?? '')?></textarea></div></div>
<div class="form-actions"><?php if ($edit): ?><a class="btn btn-ghost" href="crm.php?tab=lead" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary">Simpan</button></div></form></section>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Lead</th><th>Kontak</th><th>Sumber</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($leads as $l): ?><tr><td><strong><?=e($l['nama'])?></strong><br><small class="muted"><?=e(mb_substr((string)$l['catatan'], 0, 60))?></small></td><td><small><?=e($l['email'] ?: '—')?><br><?=e($l['telepon'] ?: '—')?></small></td><td><?=e($l['sumber'])?></td><td><span class="tag-pill"><?=e($l['status'])?></span></td>
<td><div class="row-actions"><a class="icon-action" href="crm.php?tab=lead&edit=<?=(int)$l['id']?>" data-nav><?=adminIcon('edit')?></a><form method="post" data-confirm="Hapus lead <?=e($l['nama'])?>?" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="lead_delete"><input type="hidden" name="id" value="<?=(int)$l['id']?>"><button class="btn btn-ghost btn-sm">Hapus</button></form></div></td></tr>
<?php endforeach; if (!$leads): ?><tr><td colspan="5"><div class="empty-state"><strong>Belum ada lead.</strong></div></td></tr><?php endif; ?></tbody></table></div></section></div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
