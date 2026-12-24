<?php
$activePage = 'voucher';
$pageTitle = 'Voucher';
require __DIR__ . '/_header.php';   // login admin + RBAC (GET=voucher.view, POST=voucher.edit)
require_once __DIR__ . '/../includes/voucher.php';

$ready = shopHasTable($pdo, 'vouchers') && shopHasTable($pdo, 'voucher_usages');
$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $cur = null;
        if ($id > 0) {
            $q = $pdo->prepare('SELECT * FROM vouchers WHERE id = ? AND deleted_at IS NULL'); $q->execute([$id]); $cur = $q->fetch();
            if (!$cur) throw new RuntimeException('Voucher tidak ditemukan.');
        }
        if ($action === 'save') {
            $kode = voucherNormalizeCode((string)($_POST['kode'] ?? ''));
            $nama = trim((string)($_POST['nama'] ?? ''));
            $desk = trim((string)($_POST['deskripsi'] ?? ''));
            $jenis = (string)($_POST['jenis'] ?? '');
            $nilai = (float)str_replace(',', '.', (string)($_POST['nilai'] ?? '0'));
            $min = max(0.0, (float)($_POST['min_transaksi'] ?? 0));
            $maksRaw = trim((string)($_POST['maks_potongan'] ?? ''));
            $maks = $maksRaw === '' ? null : max(0.0, (float)$maksRaw);
            $kuotaRaw = trim((string)($_POST['kuota'] ?? ''));
            $kuota = $kuotaRaw === '' ? null : (int)$kuotaRaw;
            $batas = (int)($_POST['batas_per_user'] ?? 1);
            $mulai = trim((string)($_POST['mulai_at'] ?? '')); $akhir = trim((string)($_POST['berakhir_at'] ?? ''));
            $mulaiDb = $mulai !== '' ? date('Y-m-d H:i:00', strtotime($mulai)) : null;
            $akhirDb = $akhir !== '' ? date('Y-m-d H:i:00', strtotime($akhir)) : null;
            $aktif = !empty($_POST['aktif']) ? 1 : 0;

            if (strlen($kode) < 3) throw new RuntimeException('Kode voucher minimal 3 karakter (huruf, angka, - atau _).');
            if ($nama === '' || mb_strlen($nama) > 120) throw new RuntimeException('Nama voucher wajib diisi (maksimal 120 karakter).');
            if (mb_strlen($desk) > 500) throw new RuntimeException('Deskripsi maksimal 500 karakter.');
            if (!isset(VOUCHER_JENIS[$jenis])) throw new RuntimeException('Pilih jenis diskon.');
            if ($nilai <= 0) throw new RuntimeException('Nilai diskon harus lebih dari 0.');
            if ($jenis === 'persen' && $nilai > 100) throw new RuntimeException('Diskon persentase maksimal 100%.');
            if ($jenis === 'nominal') $maks = null;
            if ($kuota !== null && $kuota < 1) throw new RuntimeException('Kuota minimal 1, atau kosongkan untuk tanpa batas.');
            if ($cur && $kuota !== null && $kuota < (int)$cur['terpakai']) throw new RuntimeException('Kuota tidak boleh lebih kecil dari jumlah yang sudah terpakai (' . (int)$cur['terpakai'] . ').');
            if ($batas < 0 || $batas > 1000) throw new RuntimeException('Batas per pengguna harus 0–1000 (0 = tanpa batas).');
            if (($mulai !== '' && !$mulaiDb) || ($akhir !== '' && !$akhirDb)) throw new RuntimeException('Format tanggal tidak valid.');
            if ($mulaiDb && $akhirDb && $akhirDb <= $mulaiDb) throw new RuntimeException('Tanggal berakhir harus setelah tanggal mulai.');

            $dup = $pdo->prepare('SELECT id FROM vouchers WHERE kode = ? AND id <> ?'); $dup->execute([$kode, $id]);
            if ($dup->fetch()) throw new RuntimeException('Kode voucher "' . $kode . '" sudah dipakai.');

            if ($cur) {
                if ($kode !== $cur['kode'] && (int)$cur['terpakai'] > 0) throw new RuntimeException('Kode tidak dapat diubah karena voucher sudah pernah dipakai.');
                $pdo->prepare('UPDATE vouchers SET kode=?, nama=?, deskripsi=?, jenis=?, nilai=?, min_transaksi=?, maks_potongan=?, kuota=?, batas_per_user=?, mulai_at=?, berakhir_at=?, aktif=?, updated_by=?, updated_at=NOW() WHERE id=?')
                    ->execute([$kode, $nama, $desk ?: null, $jenis, $nilai, $min, $maks, $kuota, $batas, $mulaiDb, $akhirDb, $aktif, $adminId ?: null, $id]);
                adminLog($pdo, 'voucher', 'Edit voucher', $kode);
                adminFlash('success', 'Voucher ' . $kode . ' diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO vouchers (kode, nama, deskripsi, jenis, nilai, min_transaksi, maks_potongan, kuota, batas_per_user, mulai_at, berakhir_at, aktif, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$kode, $nama, $desk ?: null, $jenis, $nilai, $min, $maks, $kuota, $batas, $mulaiDb, $akhirDb, $aktif, $adminId ?: null]);
                adminLog($pdo, 'voucher', 'Tambah voucher', $kode);
                adminFlash('success', 'Voucher ' . $kode . ' dibuat.');
            }
        } elseif ($action === 'toggle' && $cur) {
            $new = (int)$cur['aktif'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE vouchers SET aktif = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$new, $adminId ?: null, $id]);
            adminLog($pdo, 'voucher', $new ? 'Aktifkan voucher' : 'Nonaktifkan voucher', $cur['kode']);
            adminFlash('success', 'Voucher ' . $cur['kode'] . ($new ? ' diaktifkan.' : ' dinonaktifkan.'));
        } elseif ($action === 'delete' && $cur) {
            // Riwayat pemakaian & pesanan lama harus tetap utuh -> hapus lunak (kode dilepas agar bisa dipakai ulang di voucher baru).
            $pdo->prepare('UPDATE vouchers SET aktif = 0, deleted_at = NOW(), kode = CONCAT(LEFT(kode, 28), \'~\', id), updated_by = ? WHERE id = ?')->execute([$adminId ?: null, $id]);
            adminLog($pdo, 'voucher', 'Hapus voucher', $cur['kode']);
            adminFlash('success', 'Voucher ' . $cur['kode'] . ' dihapus. Riwayat pemakaian tetap tersimpan.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect('voucher.php');
}

$csrf = adminCsrfToken();
$statusFilter = (string)($_GET['status'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));
$rows = []; $sum = ['n' => 0, 'aktif' => 0, 'exp' => 0, 'pakai' => 0]; $edit = null;
if ($ready) {
    $now = shopNowString();
    $all = $pdo->query('SELECT * FROM vouchers WHERE deleted_at IS NULL ORDER BY id DESC')->fetchAll();
    foreach ($all as $v) {
        $st = voucherStatus($v, $now); $v['_st'] = $st;
        $sum['n']++; $sum['pakai'] += (int)$v['terpakai'];
        if ($st === 'aktif') $sum['aktif']++;
        if ($st === 'kedaluwarsa') $sum['exp']++;
        if ($statusFilter !== '' && $st !== $statusFilter) continue;
        if ($search !== '' && stripos($v['kode'] . ' ' . $v['nama'], $search) === false) continue;
        $rows[] = $v;
    }
    $eid = (int)($_GET['edit'] ?? 0);
    if ($eid > 0) foreach ($all as $v) if ((int)$v['id'] === $eid) $edit = $v;
}
$showForm = $ready && (isset($_GET['baru']) || $edit) && rbacCan('voucher.edit');
$f = fn(string $k, string $d = '') => $edit ? (string)($edit[$k] ?? $d) : $d;
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string)$v)) : '';
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Pemasaran / Voucher</div>
<div class="page-heading"><div><strong>Voucher Checkout</strong><p>Kode voucher yang dimasukkan pelanggan saat checkout. Terpisah dari promo diskon produk; tidak dapat digabung dengan reward loyalty.</p></div>
    <?php if ($ready && !$showForm && rbacCan('voucher.edit')): ?><div class="heading-actions"><a class="btn btn-primary" href="voucher.php?baru=1" data-nav><?=adminIcon('plus')?>Tambah Voucher</a></div><?php endif; ?></div>

<?php if (!$ready): ?>
<section class="panel data-card"><div class="empty-state"><strong>Tabel voucher belum tersedia.</strong>Jalankan <code>migrations/20261201_voucher_blog_pesan_qris.sql</code> pada database (lihat docs/PANDUAN-IMPLEMENTASI.md).</div></section>
<?php else: ?>

<section class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <?php foreach ([['Total Voucher', $sum['n'], 'metric-brown', 'brown', 'tag'], ['Sedang Aktif', $sum['aktif'], 'metric-darkgreen', 'darkgreen', 'check'], ['Kedaluwarsa', $sum['exp'], 'metric-orange', 'orange', 'clock'], ['Total Pemakaian', $sum['pakai'], 'metric-purple', 'purple', 'wallet']] as [$l, $v, $c, $ic, $i]): ?>
    <article class="metric-card <?=$c?>"><div class="metric-top"><div><div class="metric-label"><?=e($l)?></div><div class="metric-value"><?=(int)$v?></div></div><div class="metric-icon <?=$ic?>"><?=adminIcon($i)?></div></div></article>
    <?php endforeach; ?>
</section>

<?php if ($showForm): ?>
<section class="panel form-panel" style="margin:13px 0">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('tag')?></span><div><div class="panel-title"><?=$edit ? 'Edit Voucher' : 'Voucher Baru'?></div><div class="panel-sub">Diskon dihitung dari subtotal produk (ongkir tidak didiskon).</div></div></div></div>
    <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$edit ? (int)$edit['id'] : 0?>">
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="kode">Kode voucher</label><input class="form-input" id="kode" name="kode" maxlength="40" required style="text-transform:uppercase" value="<?=e($f('kode'))?>" placeholder="HEMAT10" <?=$edit && (int)$edit['terpakai'] > 0 ? 'readonly' : ''?>><div class="form-hint">Huruf/angka/-/_ . Pelanggan boleh menulis huruf besar atau kecil.</div></div>
            <div class="form-group"><label class="form-label" for="nama">Nama voucher</label><input class="form-input" id="nama" name="nama" maxlength="120" required value="<?=e($f('nama'))?>" placeholder="Diskon Pengguna Baru"></div>
            <div class="form-group full"><label class="form-label" for="deskripsi">Deskripsi</label><textarea class="form-input" id="deskripsi" name="deskripsi" rows="2" maxlength="500"><?=e($f('deskripsi'))?></textarea></div>
            <div class="form-group"><label class="form-label" for="jenis">Jenis diskon</label><select class="form-select" id="jenis" name="jenis"><?php foreach (VOUCHER_JENIS as $k => $l): ?><option value="<?=e($k)?>" <?=$f('jenis', 'persen') === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label" for="nilai">Nilai diskon</label><input class="form-input" id="nilai" name="nilai" type="number" min="0.01" step="0.01" required value="<?=e($f('nilai') !== '' ? rtrim(rtrim($f('nilai'), '0'), '.') : '')?>" placeholder="10 (%) atau 10000 (Rp)"></div>
            <div class="form-group"><label class="form-label" for="min_transaksi">Minimal transaksi (Rp)</label><input class="form-input" id="min_transaksi" name="min_transaksi" type="number" min="0" step="1" value="<?=e((string)(int)$f('min_transaksi', '0'))?>"></div>
            <div class="form-group"><label class="form-label" for="maks_potongan">Maksimal potongan (Rp, untuk %)</label><input class="form-input" id="maks_potongan" name="maks_potongan" type="number" min="0" step="1" value="<?=$edit && $edit['maks_potongan'] !== null ? (int)$edit['maks_potongan'] : ''?>" placeholder="Kosong = tanpa batas"></div>
            <div class="form-group"><label class="form-label" for="kuota">Kuota keseluruhan</label><input class="form-input" id="kuota" name="kuota" type="number" min="1" step="1" value="<?=$edit && $edit['kuota'] !== null ? (int)$edit['kuota'] : ''?>" placeholder="Kosong = tanpa batas"></div>
            <div class="form-group"><label class="form-label" for="batas_per_user">Batas per pengguna</label><input class="form-input" id="batas_per_user" name="batas_per_user" type="number" min="0" step="1" value="<?=(int)$f('batas_per_user', '1')?>"><div class="form-hint">0 = tanpa batas.</div></div>
            <div class="form-group"><label class="form-label" for="mulai_at">Mulai berlaku</label><input class="form-input" id="mulai_at" name="mulai_at" type="datetime-local" value="<?=e($dt($f('mulai_at')))?>"></div>
            <div class="form-group"><label class="form-label" for="berakhir_at">Berakhir</label><input class="form-input" id="berakhir_at" name="berakhir_at" type="datetime-local" value="<?=e($dt($f('berakhir_at')))?>"></div>
            <div class="form-group full"><label><input type="checkbox" name="aktif" value="1" <?=!$edit || (int)$edit['aktif'] === 1 ? 'checked' : ''?>> Voucher aktif</label></div>
        </div>
        <div class="form-actions"><a class="btn btn-ghost" href="voucher.php" data-nav>Batal</a><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Voucher</button></div>
    </form>
</section>
<?php endif; ?>

<section class="panel data-card" style="margin-top:13px">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <input class="filter-input" type="search" name="q" value="<?=e($search)?>" placeholder="Cari kode atau nama..." aria-label="Cari voucher">
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (['aktif', 'nonaktif', 'terjadwal', 'kedaluwarsa', 'habis'] as $k): ?><option value="<?=$k?>" <?=$statusFilter === $k ? 'selected' : ''?>><?=e(voucherStatusLabel($k))?></option><?php endforeach; ?></select>
        <?php if ($statusFilter !== '' || $search !== ''): ?><a class="btn btn-ghost btn-sm" href="voucher.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted"><?=count($rows)?> voucher</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Voucher</th><th>Diskon</th><th>Syarat</th><th>Penggunaan</th><th>Periode</th><th>Status</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $st = $r['_st']; ?>
        <tr>
            <td><strong><?=e($r['kode'])?></strong><br><small class="muted"><?=e($r['nama'])?></small></td>
            <td><?=e(voucherValueText($r))?></td>
            <td><small>Min. <?=e(formatRupiah($r['min_transaksi']))?><br>Per pengguna: <?=(int)$r['batas_per_user'] > 0 ? (int)$r['batas_per_user'] . 'x' : '∞'?></small></td>
            <td><?=(int)$r['terpakai']?> / <?=$r['kuota'] === null ? '∞' : (int)$r['kuota']?></td>
            <td><small><?=$r['mulai_at'] ? e(date('d M Y H:i', strtotime($r['mulai_at']))) : 'Sekarang'?><br>s/d <?=$r['berakhir_at'] ? e(date('d M Y H:i', strtotime($r['berakhir_at']))) : 'Tanpa batas'?></small></td>
            <td><span class="order-status <?=$st === 'aktif' ? 'completed' : (in_array($st, ['terjadwal', 'nonaktif'], true) ? 'pending' : 'cancelled')?>"><?=e(voucherStatusLabel($st))?></span></td>
            <td><div class="row-actions">
                <?php if (rbacCan('voucher.edit')): ?>
                <a class="btn btn-ghost btn-sm" href="voucher.php?edit=<?=(int)$r['id']?>" data-nav><?=adminIcon('edit')?>Edit</a>
                <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="toggle"><button class="btn btn-ghost btn-sm" type="submit"><?=(int)$r['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan'?></button></form>
                <form method="post" data-confirm="Hapus voucher <?=e($r['kode'])?>? Riwayat pemakaian tetap tersimpan." data-confirm-title="Hapus Voucher" data-confirm-ok="Hapus" data-confirm-danger><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Hapus</button></form>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="7"><div class="empty-state"><strong>Belum ada voucher.</strong><?=$statusFilter !== '' || $search !== '' ? 'Tidak ada voucher yang cocok dengan filter.' : 'Buat voucher pertama lewat tombol Tambah Voucher.'?></div></td></tr>
    <?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
