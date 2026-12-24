<?php
$activePage = 'blog';
$pageTitle = 'Blog & Berita';
require __DIR__ . '/_header.php';   // login admin + RBAC (GET=blog.view, POST=blog.edit)
require_once __DIR__ . '/../includes/blog_content.php';

$ready = shopHasTable($pdo, 'blog_posts') && shopHasTable($pdo, 'blog_categories');
$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $savedFile = null;
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $cur = null;
        if ($id > 0) {
            $q = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?'); $q->execute([$id]); $cur = $q->fetch();
            if (!$cur) throw new RuntimeException('Artikel tidak ditemukan.');
        }
        $now = shopNowString();

        if ($action === 'save') {
            $judul = trim((string)($_POST['judul'] ?? ''));
            $slugIn = trim((string)($_POST['slug'] ?? ''));
            $kat = trim((string)($_POST['kategori'] ?? ''));
            $ring = trim((string)($_POST['ringkasan'] ?? ''));
            $isi = trim((string)($_POST['isi'] ?? ''));
            $penulis = trim((string)($_POST['penulis'] ?? ''));
            $status = (string)($_POST['status'] ?? 'draft');
            $tgl = trim((string)($_POST['published_at'] ?? ''));
            $unggulan = !empty($_POST['unggulan']) ? 1 : 0;
            if ($judul === '' || mb_strlen($judul) > 200) throw new RuntimeException('Judul wajib diisi (maksimal 200 karakter).');
            $cat = $pdo->prepare('SELECT COUNT(*) FROM blog_categories WHERE nama = ?'); $cat->execute([$kat]);
            if ($kat === '' || (int)$cat->fetchColumn() === 0) throw new RuntimeException('Pilih kategori artikel.');
            if ($ring === '' || mb_strlen($ring) > 500) throw new RuntimeException('Ringkasan wajib diisi (maksimal 500 karakter).');
            if (mb_strlen($isi) < 50) throw new RuntimeException('Isi artikel minimal 50 karakter.');
            if (mb_strlen($isi) > 60000) throw new RuntimeException('Isi artikel terlalu panjang (maksimal 60.000 karakter).');
            if ($penulis === '' || mb_strlen($penulis) > 100) throw new RuntimeException('Nama penulis wajib diisi (maksimal 100 karakter).');
            if (!isset(BLOG_STATUS[$status])) throw new RuntimeException('Status artikel tidak valid.');
            $pubTs = $tgl !== '' ? strtotime($tgl) : false;
            if ($tgl !== '' && !$pubTs) throw new RuntimeException('Format tanggal publikasi tidak valid.');
            $pubDb = $pubTs ? date('Y-m-d H:i:00', $pubTs) : null;
            if ($status === 'published' && !$pubDb) $pubDb = $cur && $cur['published_at'] ? $cur['published_at'] : $now;

            $slug = blogUniqueSlug($pdo, $slugIn !== '' ? $slugIn : $judul, $id);
            $img = $cur['gambar'] ?? null;
            $savedFile = blogSaveUpload($_FILES['gambar'] ?? []);
            if ($savedFile) $img = $savedFile;
            elseif (!empty($_POST['hapus_gambar'])) $img = null;

            $pdo->beginTransaction();
            if ($unggulan) $pdo->prepare('UPDATE blog_posts SET unggulan = 0 WHERE id <> ?')->execute([$id]);
            $wt = blogReadTime($isi);
            if ($cur) {
                $pdo->prepare('UPDATE blog_posts SET judul=?, slug=?, kategori=?, ringkasan=?, isi=?, gambar=?, penulis=?, status=?, unggulan=?, waktu_baca=?, published_at=?, updated_by=?, updated_at=NOW() WHERE id=?')
                    ->execute([$judul, $slug, $kat, $ring, $isi, $img, $penulis, $status, $unggulan, $wt, $pubDb, $adminId ?: null, $id]);
            } else {
                $pdo->prepare('INSERT INTO blog_posts (judul, slug, kategori, ringkasan, isi, gambar, penulis, status, unggulan, waktu_baca, published_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$judul, $slug, $kat, $ring, $isi, $img, $penulis, $status, $unggulan, $wt, $pubDb, $adminId ?: null]);
            }
            $pdo->commit();
            if ($cur && ($savedFile || !empty($_POST['hapus_gambar'])) && $cur['gambar'] !== $img) blogDeleteLocalImage($cur['gambar']);
            adminLog($pdo, 'blog', $cur ? 'Edit artikel' : 'Tambah artikel', $judul . ' [' . $status . ']');
            adminFlash('success', 'Artikel "' . $judul . '" ' . ($status === 'published' ? 'disimpan dan diterbitkan.' : 'disimpan sebagai ' . strtolower(BLOG_STATUS[$status]) . '.'));
        } elseif (in_array($action, ['publish', 'unpublish', 'archive', 'delete'], true) && $cur) {
            if ($action === 'publish') {
                $pdo->prepare("UPDATE blog_posts SET status='published', published_at = COALESCE(published_at, ?), updated_by=?, updated_at=NOW() WHERE id=?")->execute([$now, $adminId ?: null, $id]);
                adminFlash('success', 'Artikel diterbitkan.');
            } elseif ($action === 'unpublish') {
                $pdo->prepare("UPDATE blog_posts SET status='draft', updated_by=?, updated_at=NOW() WHERE id=?")->execute([$adminId ?: null, $id]);
                adminFlash('success', 'Publikasi dibatalkan. Artikel kembali menjadi draft dan tidak tampil bagi pelanggan.');
            } elseif ($action === 'archive') {
                $pdo->prepare("UPDATE blog_posts SET status='archived', unggulan=0, updated_by=?, updated_at=NOW() WHERE id=?")->execute([$adminId ?: null, $id]);
                adminFlash('success', 'Artikel diarsipkan.');
            } else {
                $pdo->prepare('DELETE FROM blog_posts WHERE id = ?')->execute([$id]);
                blogDeleteLocalImage($cur['gambar']);
                adminFlash('success', 'Artikel dihapus permanen.');
            }
            adminLog($pdo, 'blog', ['publish' => 'Terbitkan artikel', 'unpublish' => 'Batalkan publikasi', 'archive' => 'Arsipkan artikel', 'delete' => 'Hapus artikel'][$action], $cur['judul']);
        } elseif ($action === 'cat_add') {
            $nm = trim((string)($_POST['nama'] ?? ''));
            if ($nm === '' || mb_strlen($nm) > 60) throw new RuntimeException('Nama kategori wajib diisi (maksimal 60 karakter).');
            $d = $pdo->prepare('SELECT COUNT(*) FROM blog_categories WHERE nama = ? OR slug = ?'); $d->execute([$nm, blogSlugify($nm)]);
            if ((int)$d->fetchColumn() > 0) throw new RuntimeException('Kategori sudah ada.');
            $pdo->prepare('INSERT INTO blog_categories (nama, slug, urutan) VALUES (?,?, (SELECT COALESCE(MAX(x.urutan),0)+1 FROM (SELECT urutan FROM blog_categories) x))')->execute([$nm, blogSlugify($nm)]);
            adminLog($pdo, 'blog', 'Tambah kategori', $nm);
            adminFlash('success', 'Kategori "' . $nm . '" ditambahkan.');
        } elseif ($action === 'cat_toggle' || $action === 'cat_delete') {
            $cid = (int)($_POST['cid'] ?? 0);
            $c = $pdo->prepare('SELECT * FROM blog_categories WHERE id = ?'); $c->execute([$cid]); $cat = $c->fetch();
            if (!$cat) throw new RuntimeException('Kategori tidak ditemukan.');
            if ($action === 'cat_toggle') {
                $pdo->prepare('UPDATE blog_categories SET aktif = 1 - aktif WHERE id = ?')->execute([$cid]);
                adminFlash('success', 'Status kategori diperbarui.');
            } else {
                $n = $pdo->prepare('SELECT COUNT(*) FROM blog_posts WHERE kategori = ?'); $n->execute([$cat['nama']]);
                if ((int)$n->fetchColumn() > 0) throw new RuntimeException('Kategori masih dipakai artikel. Nonaktifkan saja atau pindahkan artikelnya.');
                $pdo->prepare('DELETE FROM blog_categories WHERE id = ?')->execute([$cid]);
                adminFlash('success', 'Kategori dihapus.');
            }
            adminLog($pdo, 'blog', $action === 'cat_toggle' ? 'Ubah status kategori' : 'Hapus kategori', $cat['nama']);
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($savedFile) blogDeleteLocalImage($savedFile);   // jangan menyisakan file yatim bila penyimpanan gagal
        adminFlash('error', $ex->getMessage());
    }
    adminRedirect('blog.php');
}

$csrf = adminCsrfToken();
$statusFilter = (string)($_GET['status'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));
$rows = []; $cats = []; $edit = null; $sum = ['n' => 0, 'published' => 0, 'draft' => 0, 'archived' => 0];
if ($ready) {
    $cats = blogCategoryList($pdo, false);
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM blog_posts GROUP BY status')->fetchAll() as $r) { $sum[$r['status']] = (int)$r['c']; $sum['n'] += (int)$r['c']; }
    $sql = 'SELECT id, judul, slug, kategori, gambar, penulis, status, unggulan, published_at, updated_at FROM blog_posts WHERE 1=1'; $par = [];
    if (isset(BLOG_STATUS[$statusFilter])) { $sql .= ' AND status = ?'; $par[] = $statusFilter; }
    if ($search !== '') { $sql .= ' AND (judul LIKE ? OR kategori LIKE ? OR penulis LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%'; array_push($par, $like, $like, $like); }
    $st = $pdo->prepare($sql . ' ORDER BY COALESCE(published_at, created_at) DESC, id DESC LIMIT 200'); $st->execute($par); $rows = $st->fetchAll();
    $eid = (int)($_GET['edit'] ?? 0);
    if ($eid > 0) { $q = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?'); $q->execute([$eid]); $edit = $q->fetch() ?: null; }
}
$showForm = $ready && (isset($_GET['baru']) || $edit) && rbacCan('blog.edit');
$f = fn(string $k, string $d = '') => $edit ? (string)($edit[$k] ?? $d) : $d;
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Konten Website / Blog &amp; Berita</div>
<div class="page-heading"><div><strong>Blog &amp; Berita</strong><p>Artikel yang tampil di halaman Blog pelanggan. Hanya artikel berstatus <b>Terbit</b> yang terlihat publik; draft dan arsip tidak dapat dibuka lewat URL.</p></div>
    <?php if ($ready && !$showForm && rbacCan('blog.edit')): ?><div class="heading-actions"><a class="btn btn-primary" href="blog.php?baru=1" data-nav><?=adminIcon('plus')?>Tambah Artikel</a></div><?php endif; ?></div>

<?php if (!$ready): ?>
<section class="panel data-card"><div class="empty-state"><strong>Tabel blog belum tersedia.</strong>Jalankan <code>migrations/20261201_voucher_blog_pesan_qris.sql</code> (lihat docs/PANDUAN-IMPLEMENTASI.md).</div></section>
<?php else: ?>

<section class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <?php foreach ([['Total Artikel', $sum['n'], 'metric-brown', 'brown', 'file-text'], ['Terbit', $sum['published'], 'metric-darkgreen', 'darkgreen', 'eye'], ['Draft', $sum['draft'], 'metric-orange', 'orange', 'edit'], ['Diarsipkan', $sum['archived'], 'metric-purple', 'purple', 'inbox']] as [$l, $v, $c, $ic, $i]): ?>
    <article class="metric-card <?=$c?>"><div class="metric-top"><div><div class="metric-label"><?=e($l)?></div><div class="metric-value"><?=(int)$v?></div></div><div class="metric-icon <?=$ic?>"><?=adminIcon($i)?></div></div></article>
    <?php endforeach; ?>
</section>

<?php if ($showForm): ?>
<section class="panel form-panel" style="margin:13px 0">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('file-text')?></span><div><div class="panel-title"><?=$edit ? 'Edit Artikel' : 'Artikel Baru'?></div><div class="panel-sub">Pisahkan paragraf dengan baris kosong. <code>## Subjudul</code> untuk subjudul, <code>- item</code> untuk daftar.</div></div></div></div>
    <form method="post" enctype="multipart/form-data" novalidate id="blogForm">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$edit ? (int)$edit['id'] : 0?>">
        <div class="form-group-grid">
            <div class="form-group full"><label class="form-label" for="judul">Judul artikel</label><input class="form-input" id="judul" name="judul" maxlength="200" required value="<?=e($f('judul'))?>"></div>
            <div class="form-group"><label class="form-label" for="slug">Slug URL</label><input class="form-input" id="slug" name="slug" maxlength="150" value="<?=e($f('slug'))?>" placeholder="otomatis dari judul"><div class="form-hint">Otomatis dari judul; boleh diubah. Alamat: <code>user/blog.php?artikel=<span id="slugPrev"><?=e($f('slug', 'slug-artikel'))?></span></code></div></div>
            <div class="form-group"><label class="form-label" for="kategori">Kategori</label><select class="form-select" id="kategori" name="kategori" required><option value="">Pilih kategori</option><?php foreach ($cats as $c): if (!$c['aktif'] && $f('kategori') !== $c['nama']) continue; ?><option value="<?=e($c['nama'])?>" <?=$f('kategori') === $c['nama'] ? 'selected' : ''?>><?=e($c['nama'])?></option><?php endforeach; ?></select></div>
            <div class="form-group full"><label class="form-label" for="gambar">Gambar cover / thumbnail <small class="muted">(JPG/PNG/WEBP, maks. 3 MB, min. 400×200 px)</small></label>
                <input class="form-input" id="gambar" name="gambar" type="file" accept="image/jpeg,image/png,image/webp">
                <?php if ($edit && $edit['gambar']): ?><img class="img-preview" src="../<?=e(blogImageUrl($edit['gambar']))?>" alt="Cover saat ini" onerror="this.style.display='none'"><br><label><input type="checkbox" name="hapus_gambar" value="1"> Hapus gambar</label><?php endif; ?>
                <img class="img-preview" id="imgPrev" alt="" hidden></div>
            <div class="form-group full"><label class="form-label" for="ringkasan">Ringkasan</label><textarea class="form-input" id="ringkasan" name="ringkasan" rows="2" maxlength="500" required><?=e($f('ringkasan'))?></textarea></div>
            <div class="form-group full"><label class="form-label" for="isi">Isi artikel</label><textarea class="form-input" id="isi" name="isi" rows="14" required><?=e($f('isi'))?></textarea><div class="form-hint">Waktu baca dihitung otomatis.</div></div>
            <div class="form-group"><label class="form-label" for="penulis">Nama penulis</label><input class="form-input" id="penulis" name="penulis" maxlength="100" required value="<?=e($f('penulis', 'Tim Djakarta Parfum'))?>"></div>
            <div class="form-group"><label class="form-label" for="published_at">Tanggal publikasi</label><input class="form-input" id="published_at" name="published_at" type="datetime-local" value="<?=$edit && $edit['published_at'] ? e(date('Y-m-d\TH:i', strtotime($edit['published_at']))) : ''?>"><div class="form-hint">Kosong = sekarang saat diterbitkan. Tanggal mendatang = tayang terjadwal.</div></div>
            <div class="form-group"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach (BLOG_STATUS as $k => $l): ?><option value="<?=$k?>" <?=$f('status', 'draft') === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label">&nbsp;</label><label><input type="checkbox" name="unggulan" value="1" <?=$edit && (int)$edit['unggulan'] === 1 ? 'checked' : ''?>> Jadikan artikel unggulan</label></div>
        </div>
        <div class="form-actions"><a class="btn btn-ghost" href="blog.php" data-nav>Batal</a><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Artikel</button></div>
    </form>
    <script>
    (function(){
        var t=document.getElementById('judul'),s=document.getElementById('slug'),p=document.getElementById('slugPrev'),touched=<?=$edit ? 'true' : 'false'?>;
        function slug(x){return x.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,150)}
        s.addEventListener('input',function(){touched=true;p.textContent=slug(s.value)||'slug-artikel'});
        t.addEventListener('input',function(){if(!touched){s.value=slug(t.value);p.textContent=s.value||'slug-artikel'}});
        var g=document.getElementById('gambar'),i=document.getElementById('imgPrev');
        g.addEventListener('change',function(){var f=g.files[0];if(f&&f.type.indexOf('image/')===0){i.src=URL.createObjectURL(f);i.hidden=false}else i.hidden=true});
    })();
    </script>
</section>
<?php endif; ?>

<section class="panel data-card" style="margin-top:13px">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <input class="filter-input" type="search" name="q" value="<?=e($search)?>" placeholder="Cari judul, kategori, penulis..." aria-label="Cari artikel">
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (BLOG_STATUS as $k => $l): ?><option value="<?=$k?>" <?=$statusFilter === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select>
        <?php if ($statusFilter !== '' || $search !== ''): ?><a class="btn btn-ghost btn-sm" href="blog.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted"><?=count($rows)?> artikel</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Artikel</th><th>Kategori</th><th>Penulis</th><th>Tanggal terbit</th><th>Status</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $s = $r['status']; $sched = $s === 'published' && $r['published_at'] && $r['published_at'] > shopNowString(); ?>
        <tr>
            <td style="max-width:380px"><div style="display:flex;gap:10px;align-items:center"><?php if ($r['gambar']): ?><img class="thumb-sm" src="../<?=e(blogImageUrl($r['gambar']))?>" alt="" loading="lazy" onerror="this.style.display='none'"><?php endif; ?><div><strong><?=e($r['judul'])?></strong><?=(int)$r['unggulan'] ? ' <span class="muted">· unggulan</span>' : ''?><br><small class="muted"><?=e($r['slug'])?></small></div></div></td>
            <td><?=e($r['kategori'])?></td><td><?=e($r['penulis'])?></td>
            <td><?=$r['published_at'] ? e(date('d M Y H:i', strtotime($r['published_at']))) : '<span class="muted">—</span>'?></td>
            <td><span class="order-status <?=$s === 'published' ? ($sched ? 'pending' : 'completed') : ($s === 'draft' ? 'pending' : 'cancelled')?>"><?=$sched ? 'Terjadwal' : e(BLOG_STATUS[$s] ?? $s)?></span></td>
            <td><div class="row-actions">
                <?php if ($s === 'published' && !$sched): ?><a class="btn btn-ghost btn-sm" href="../user/blog.php?artikel=<?=e(rawurlencode($r['slug']))?>" target="_blank" rel="noopener">Lihat</a><?php endif; ?>
                <?php if (rbacCan('blog.edit')): ?>
                <a class="btn btn-ghost btn-sm" href="blog.php?edit=<?=(int)$r['id']?>" data-nav><?=adminIcon('edit')?>Edit</a>
                <?php foreach ($s === 'published' ? [['unpublish', 'Batalkan Publikasi']] : [['publish', 'Terbitkan']] as [$a, $l]): ?>
                <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="<?=$a?>"><button class="btn btn-ghost btn-sm" type="submit"><?=$l?></button></form>
                <?php endforeach; ?>
                <?php if ($s !== 'archived'): ?><form method="post" data-confirm="Arsipkan &quot;<?=e($r['judul'])?>&quot;? Artikel tidak tampil bagi pelanggan." data-confirm-title="Arsipkan Artikel" data-confirm-ok="Arsipkan"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="archive"><button class="btn btn-ghost btn-sm" type="submit">Arsipkan</button></form><?php endif; ?>
                <form method="post" data-confirm="Hapus permanen &quot;<?=e($r['judul'])?>&quot;? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Artikel" data-confirm-ok="Hapus" data-confirm-danger><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Hapus</button></form>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="6"><div class="empty-state"><strong>Belum ada artikel.</strong><?=$statusFilter !== '' || $search !== '' ? 'Tidak ada artikel yang cocok dengan filter.' : 'Tulis artikel pertama lewat tombol Tambah Artikel.'?></div></td></tr>
    <?php endif; ?>
    </tbody></table></div>
</section>

<section class="panel data-card" style="margin-top:13px">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('category')?></span><div><div class="panel-title">Kategori Artikel</div><div class="panel-sub">Kategori nonaktif tidak muncul sebagai pilihan baru.</div></div></div></div>
    <div style="padding:14px 16px">
        <?php if (rbacCan('blog.edit')): ?>
        <form method="post" class="filter-bar" style="margin-bottom:12px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="cat_add">
            <input class="filter-input" name="nama" maxlength="60" required placeholder="Nama kategori baru" aria-label="Nama kategori"><button class="btn btn-primary btn-sm" type="submit"><?=adminIcon('plus')?>Tambah</button></form>
        <?php endif; ?>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($cats as $c): ?>
            <span style="display:inline-flex;align-items:center;gap:6px;border:1px solid #dfd9cc;border-radius:999px;padding:4px 6px 4px 12px;background:<?=$c['aktif'] ? '#fff' : '#efece6'?>"><?=e($c['nama'])?>
            <?php if (rbacCan('blog.edit')): ?>
                <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="cat_toggle"><input type="hidden" name="cid" value="<?=(int)$c['id']?>"><button class="btn btn-ghost btn-sm" type="submit"><?=$c['aktif'] ? 'Nonaktifkan' : 'Aktifkan'?></button></form>
                <form method="post" style="display:inline" data-confirm="Hapus kategori <?=e($c['nama'])?>?" data-confirm-title="Hapus Kategori" data-confirm-ok="Hapus" data-confirm-danger><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="cat_delete"><input type="hidden" name="cid" value="<?=(int)$c['id']?>"><button class="btn btn-ghost btn-sm" type="submit">Hapus</button></form>
            <?php endif; ?></span>
        <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
