<?php
$activePage = 'pengeluaran';
$pageTitle = 'Pengeluaran';
require __DIR__ . '/_header.php';

const EXPENSE_CATEGORIES = ['Bahan Baku', 'Operasional', 'Listrik & Air', 'Gaji', 'Sewa', 'Peralatan', 'Lainnya'];
[$from, $to] = adminReportRange();
$catFilter = in_array($_GET['kategori'] ?? '', EXPENSE_CATEGORIES, true) ? $_GET['kategori'] : '';
$back = 'pengeluaran.php?' . http_build_query(array_filter(['dari' => $from, 'sampai' => $to, 'kategori' => $catFilter]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $tgl = trim((string)($_POST['tanggal'] ?? '')); $kat = (string)($_POST['kategori'] ?? ''); $ket = trim((string)($_POST['keterangan'] ?? '')); $jum = trim((string)($_POST['jumlah'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || strtotime($tgl) === false) throw new RuntimeException('Tanggal tidak valid.');
            if (!in_array($kat, EXPENSE_CATEGORIES, true)) throw new RuntimeException('Kategori tidak valid.');
            if ($ket === '' || mb_strlen($ket) > 200) throw new RuntimeException('Keterangan wajib diisi (maksimal 200 karakter).');
            if ($jum === '' || !is_numeric($jum) || (float)$jum <= 0) throw new RuntimeException('Jumlah harus berupa angka lebih dari 0.');
            if ((float)$jum > 999999999) throw new RuntimeException('Jumlah terlalu besar.');
            if ($id > 0) {
                $chk = $pdo->prepare('SELECT id FROM expenses WHERE id = ?'); $chk->execute([$id]);
                if (!$chk->fetch()) throw new RuntimeException('Data pengeluaran tidak ditemukan.');
                $pdo->prepare('UPDATE expenses SET tanggal=?, kategori=?, keterangan=?, jumlah=? WHERE id=?')->execute([$tgl, $kat, $ket, (float)$jum, $id]);
                adminFlash('success', 'Pengeluaran berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO expenses (tanggal,kategori,keterangan,jumlah) VALUES (?,?,?,?)')->execute([$tgl, $kat, $ket, (float)$jum]);
                adminFlash('success', 'Pengeluaran berhasil dicatat.');
            }
            // pastikan data yang baru disimpan terlihat pada rentang yang ditampilkan
            if ($tgl < $from || $tgl > $to) $back = 'pengeluaran.php?' . http_build_query(['dari' => min($from, $tgl), 'sampai' => max($to, $tgl)]);
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('DELETE FROM expenses WHERE id = ?'); $st->execute([(int)($_POST['id'] ?? 0)]);
            if ($st->rowCount() === 0) throw new RuntimeException('Data pengeluaran tidak ditemukan.');
            adminFlash('success', 'Pengeluaran berhasil dihapus.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
        if (($_POST['action'] ?? '') === 'save' && (int)($_POST['id'] ?? 0) > 0) $back .= '&edit=' . (int)$_POST['id'];
    }
    adminRedirect($back);
}

$editRow = null;
if ((int)($_GET['edit'] ?? 0) > 0) { $st = $pdo->prepare('SELECT * FROM expenses WHERE id = ?'); $st->execute([(int)$_GET['edit']]); $editRow = $st->fetch() ?: null; }

$sql = 'SELECT * FROM expenses WHERE tanggal BETWEEN ? AND ?'; $params = [$from, $to];
if ($catFilter !== '') { $sql .= ' AND kategori = ?'; $params[] = $catFilter; }
$st = $pdo->prepare($sql . ' ORDER BY tanggal DESC, id DESC LIMIT 500'); $st->execute($params); $rows = $st->fetchAll();

$sumSt = $pdo->prepare('SELECT COUNT(*) n, COALESCE(SUM(jumlah),0) total FROM expenses WHERE tanggal BETWEEN ? AND ?' . ($catFilter !== '' ? ' AND kategori = ?' : ''));
$sumSt->execute($params); $sum = $sumSt->fetch();
$top = $pdo->prepare('SELECT kategori, SUM(jumlah) t FROM expenses WHERE tanggal BETWEEN ? AND ? GROUP BY kategori ORDER BY t DESC LIMIT 1'); $top->execute([$from, $to]); $topCat = $top->fetch();
$allTime = (float)$pdo->query('SELECT COALESCE(SUM(jumlah),0) FROM expenses')->fetchColumn();
$csrf = adminCsrfToken();
?>
<?=adminPrintHeader('Laporan Pengeluaran', $from, $to)?>
<div class="breadcrumb">Dashboard / Laporan / Pengeluaran</div>
<div class="page-heading"><div><strong>Pengeluaran</strong><p>Catat biaya operasional agar laporan laba/rugi akurat.</p></div></div>

<section class="kpi-grid">
    <?=adminKpi('Total Pengeluaran (periode)', formatRupiah($sum['total']), 'trend-down', 'red', $catFilter !== '' ? 'Kategori: ' . $catFilter : 'Semua kategori')?>
    <?=adminKpi('Jumlah Catatan', number_format((int)$sum['n'], 0, ',', '.'), 'receipt', 'brown', 'Pada periode terpilih')?>
    <?=adminKpi('Kategori Terbesar', $topCat ? $topCat['kategori'] : '—', 'award', 'orange', $topCat ? formatRupiah($topCat['t']) : 'Belum ada data')?>
    <?=adminKpi('Total Seluruh Waktu', formatRupiah($allTime), 'wallet', 'blue', 'Dipakai di Laporan Keuangan')?>
</section>

<div class="expense-layout">
    <section class="panel form-panel no-print">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon($editRow ? 'edit' : 'plus')?></span><div><div class="panel-title"><?=$editRow ? 'Edit Pengeluaran' : 'Catat Pengeluaran'?></div><div class="panel-sub">Contoh: beli bahan baku, bayar listrik, gaji.</div></div></div></div>
        <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editRow['id'] ?? 0)?>">
            <div class="form-group-grid">
                <div class="form-group"><label class="form-label" for="tanggal">Tanggal</label><input class="form-input" id="tanggal" name="tanggal" type="date" required value="<?=e($editRow['tanggal'] ?? date('Y-m-d'))?>"></div>
                <div class="form-group"><label class="form-label" for="kategori">Kategori</label><select class="form-select" id="kategori" name="kategori"><?php foreach (EXPENSE_CATEGORIES as $c): ?><option <?=($editRow['kategori'] ?? 'Bahan Baku') === $c ? 'selected' : ''?>><?=e($c)?></option><?php endforeach; ?></select></div>
                <div class="form-group full"><label class="form-label" for="keterangan">Keterangan</label><input class="form-input" id="keterangan" name="keterangan" maxlength="200" required placeholder="Contoh: Beli botol kosong 100 pcs" value="<?=e($editRow['keterangan'] ?? '')?>"></div>
                <div class="form-group full"><label class="form-label" for="jumlah">Jumlah (Rp)</label><input class="form-input" id="jumlah" name="jumlah" type="number" min="1" step="any" inputmode="decimal" required placeholder="Contoh: 250000" value="<?=e(isset($editRow['jumlah']) ? (string)(float)$editRow['jumlah'] : '')?>"></div>
            </div>
            <div class="form-actions"><?php if ($editRow): ?><a class="btn btn-ghost" href="<?=e($back)?>" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary" type="submit"><?=adminIcon('check')?><?=$editRow ? 'Simpan Perubahan' : 'Simpan'?></button></div>
        </form>
    </section>

    <section class="panel data-card">
        <div class="report-toolbar no-print">
            <form class="filter-bar" method="get" data-autosubmit>
                <input class="filter-input" type="date" name="dari" value="<?=e($from)?>" aria-label="Dari tanggal" style="min-width:140px"><input class="filter-input" type="date" name="sampai" value="<?=e($to)?>" aria-label="Sampai tanggal" style="min-width:140px">
                <select class="filter-select" name="kategori" aria-label="Kategori"><option value="">Semua kategori</option><?php foreach (EXPENSE_CATEGORIES as $c): ?><option <?=$catFilter===$c?'selected':''?>><?=e($c)?></option><?php endforeach; ?></select>
                <button class="btn btn-ghost btn-sm" type="submit">Terapkan</button>
            </form>
            <?=adminReportActions('pengeluaran', $from, $to)?>
        </div>
        <div class="report-subbar no-print"><?=adminPresetChips('pengeluaran.php', $catFilter !== '' ? ['kategori' => $catFilter] : [], $from, $to)?><span class="muted"><?=count($rows)?> catatan</span></div>
        <div class="table-scroll"><table class="table-modern"><thead><tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th style="text-align:right">Jumlah</th><th class="no-print" style="text-align:right">Aksi</th></tr></thead><tbody>
        <?php if ($rows): foreach ($rows as $r): ?>
            <tr><td><?=e(date('d M Y', strtotime($r['tanggal'])))?></td><td><span class="tag-pill"><?=e($r['kategori'])?></span></td><td><?=e($r['keterangan'])?></td><td style="text-align:right"><span class="money"><?=formatRupiah($r['jumlah'])?></span></td>
            <td class="no-print"><div class="row-actions"><a class="icon-action" href="<?=e($back . '&edit=' . (int)$r['id'])?>" data-nav title="Edit" aria-label="Edit <?=e($r['keterangan'])?>"><?=adminIcon('edit')?></a>
                <form method="post" action="<?=e($back)?>" data-confirm="Hapus pengeluaran &quot;<?=e($r['keterangan'])?>&quot; (<?=e(formatRupiah($r['jumlah']))?>)?" data-confirm-title="Hapus Pengeluaran" data-confirm-ok="Hapus" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="icon-action danger" type="submit" title="Hapus" aria-label="Hapus <?=e($r['keterangan'])?>"><?=adminIcon('trash')?></button></form></div></td></tr>
        <?php endforeach; ?>
            <tr class="total-row"><td colspan="3">Total</td><td style="text-align:right"><?=formatRupiah($sum['total'])?></td><td class="no-print"></td></tr>
        <?php else: ?><tr><td colspan="5"><div class="empty-state"><strong>Belum ada pengeluaran pada periode ini.</strong>Catat pengeluaran lewat formulir di samping.</div></td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
