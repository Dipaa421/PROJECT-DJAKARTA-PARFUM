<?php
require_once __DIR__ . '/../includes/payment_config.php';
require_once __DIR__ . '/../includes/payments.php';
$activePage = 'metode-pembayaran';
$pageTitle = 'Metode Pembayaran';
require __DIR__ . '/_header.php';
require_once __DIR__ . '/_pay_tabs.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'metode_pembayaran.php';
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->beginTransaction();
            $rid = payMethodSave($pdo, $_POST, $id);
            $pdo->commit();
            adminLog($pdo, 'pembayaran', $id > 0 ? 'metode_ubah' : 'metode_tambah', '#' . $rid . ' ' . trim((string)($_POST['label'] ?? '')));
            adminFlash('success', $id > 0 ? 'Metode pembayaran diperbarui.' : 'Metode pembayaran ditambahkan (nonaktif). Periksa datanya lalu aktifkan.');
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $msg = payMethodToggle($pdo, $id, ($_POST['aktif'] ?? '') === '1');
            adminLog($pdo, 'pembayaran', 'metode_status', '#' . $id . ' aktif=' . (int)(($_POST['aktif'] ?? '') === '1'));
            adminFlash('success', $msg);
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        adminFlash('error', $ex->getMessage());
        if (($_POST['action'] ?? '') === 'save' && (int)($_POST['id'] ?? 0) > 0) $back .= '?edit=' . (int)$_POST['id'];
    }
    adminRedirect($back);
}
$csrf = adminCsrfToken();
$methods = payMethodsAll($pdo);
$editRow = null;
if ((int)($_GET['edit'] ?? 0) > 0) foreach ($methods as $m) if ((int)$m['id'] === (int)$_GET['edit']) $editRow = $m;
$qrisReady = shopQrisInfo(1000, 'X')['mode'] !== 'demo';
?>
<div class="breadcrumb">Dashboard / Transaksi / Metode Pembayaran</div>
<div class="page-heading"><div><strong>Metode Pembayaran</strong><p>Kelola metode yang tersedia untuk pelanggan. Metode nonaktif tidak dapat dipilih pada transaksi baru; pesanan lama tetap terbaca. Pembayaran bersifat manual (bukti + verifikasi admin) — belum terhubung ke payment gateway.</p></div></div>
<?=payMigrationBanner($pdo)?>
<?=payTabsHtml('metode')?>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=$editRow ? 'Edit Metode' : 'Tambah Metode (Transfer Bank / E-Wallet)'?></div></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editRow['id'] ?? 0)?>">
<div class="form-group-grid">
<?php if (!$editRow): ?>
<div class="form-group"><label class="form-label" for="kode">Kode (unik)</label><input class="form-input" id="kode" name="kode" required maxlength="30" pattern="[a-z0-9_]{2,30}" placeholder="mis. bca"></div>
<div class="form-group"><label class="form-label" for="jenis">Jenis</label><select class="form-select" id="jenis" name="jenis"><option>Transfer Bank</option><option>E-Wallet</option></select></div>
<?php else: ?><div class="form-group"><label class="form-label">Kode · Jenis</label><input class="form-input" disabled value="<?=e($editRow['kode'] . ' · ' . $editRow['jenis'])?>"></div><?php endif; ?>
<div class="form-group"><label class="form-label" for="label">Nama metode</label><input class="form-input" id="label" name="label" required maxlength="100" value="<?=e($editRow['label'] ?? '')?>"></div>
<?php if (!$editRow || in_array($editRow['jenis'], ['Transfer Bank', 'E-Wallet'], true)): ?>
<div class="form-group"><label class="form-label" for="nama_akun">Nama pemilik rekening/akun</label><input class="form-input" id="nama_akun" name="nama_akun" maxlength="100" value="<?=e($editRow['nama_akun'] ?? '')?>"></div>
<div class="form-group"><label class="form-label" for="nomor_akun">Nomor rekening / e-wallet</label><input class="form-input" id="nomor_akun" name="nomor_akun" maxlength="40" inputmode="numeric" value="<?=e($editRow['nomor_akun'] ?? '')?>"></div>
<?php endif; ?>
<div class="form-group"><label class="form-label" for="urutan">Urutan tampil</label><input class="form-input" id="urutan" name="urutan" type="number" min="0" max="999" value="<?=e((string)($editRow['urutan'] ?? 50))?>"></div>
<div class="form-group full"><label class="form-label" for="instruksi">Instruksi untuk pelanggan</label><input class="form-input" id="instruksi" name="instruksi" maxlength="500" value="<?=e($editRow['instruksi'] ?? '')?>"></div>
</div>
<div class="form-hint">Nomor yang diawali 0000 ditolak (dianggap contoh). COD dan QRIS adalah metode bawaan: QRIS dikonfigurasi lewat tab QRIS di menu Pembayaran.</div>
<div class="form-actions"><?php if ($editRow): ?><a class="btn btn-ghost" href="metode_pembayaran.php" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan</button></div></form></section>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Metode</th><th>Jenis</th><th>Rekening / Identitas</th><th>Ketersediaan</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
<?php foreach ($methods as $m): $isQris = $m['jenis'] === 'QRIS'; $avail = (int)$m['aktif'] === 1 && (!$isQris || $qrisReady); ?>
<tr><td><strong><?=e($m['label'])?></strong><br><small class="muted"><?=e($m['kode'])?><?=(int)$m['is_system'] ? ' · bawaan' : ''?></small></td><td><?=e($m['jenis'])?></td>
<td><?php if ($isQris): ?><small class="muted"><?=$qrisReady ? e(shopQrisConfig()['name']) . ' (QRIS terpasang)' : 'QRIS belum dikonfigurasi'?></small><?php elseif ($m['jenis'] === 'COD'): ?><small class="muted">Tunai saat diterima</small><?php else: ?><?=e((string)$m['nomor_akun'])?><br><small class="muted">a.n. <?=e((string)$m['nama_akun'])?></small><?php endif; ?></td>
<td><span class="status <?=$avail ? 'completed' : 'cancelled'?>"><?=$avail ? 'Tersedia di checkout' : ((int)$m['aktif'] === 1 ? 'Aktif, QRIS belum siap' : 'Nonaktif')?></span></td>
<td><div class="row-actions"><a class="icon-action" href="metode_pembayaran.php?edit=<?=(int)$m['id']?>" data-nav title="Edit"><?=adminIcon('edit')?></a>
<form method="post" data-confirm="<?=(int)$m['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan'?> metode &quot;<?=e($m['label'])?>&quot;?" data-confirm-title="Status Metode" data-confirm-ok="Ya"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><input type="hidden" name="aktif" value="<?=(int)$m['aktif'] === 1 ? '0' : '1'?>"><button class="btn btn-ghost btn-sm" type="submit"><?=(int)$m['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan'?></button></form></div></td></tr>
<?php endforeach; if (!$methods): ?><tr><td colspan="5"><div class="empty-state"><strong>Belum ada metode pembayaran.</strong>Jalankan migration agar COD dan QRIS tersedia.</div></td></tr><?php endif; ?></tbody></table></div></section></div>
<?php require __DIR__ . '/_footer.php'; ?>
