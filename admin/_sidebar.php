<?php
require_once __DIR__ . '/../includes/admin_icons.php';
require_once __DIR__ . '/../includes/rbac.php';
$activePage = $activePage ?? 'dashboard';
$menus = [
    ['key'=>'overview','section'=>'','items'=>[
        ['key'=>'dashboard','label'=>'Dashboard','icon'=>'grid','href'=>'index.php','perm'=>'dashboard.view']
    ]],
    ['key'=>'master-data','section'=>'MASTER DATA','items'=>[
        ['key'=>'produk','label'=>'Produk','icon'=>'box','href'=>'produk.php','perm'=>'produk.view'],
        ['key'=>'kategori','label'=>'Kategori','icon'=>'category','href'=>'kategori.php','perm'=>'kategori.view'],
        ['key'=>'taksonomi','label'=>'Brand & Aroma','icon'=>'category','href'=>'taksonomi.php','perm'=>'kategori.view'],
        ['key'=>'stok','label'=>'Stok','icon'=>'box','href'=>'stok.php','perm'=>'stok.view'],
        ['key'=>'pelanggan','label'=>'Pelanggan','icon'=>'users','href'=>'pelanggan.php','perm'=>'pelanggan.view'],
        ['key'=>'favorit','label'=>'Favorit','icon'=>'users','href'=>'favorit.php','perm'=>'pelanggan.view'],
        ['key'=>'pengguna','label'=>'Pengguna & Administrator','icon'=>'user','href'=>'pengguna.php','perm'=>'pengguna.view'],
    ]],
    ['key'=>'transaksi','section'=>'TRANSAKSI','items'=>[
        ['key'=>'pesanan','label'=>'Pesanan','icon'=>'cart','href'=>'pesanan.php','perm'=>'pesanan.view'],
        ['key'=>'pembayaran','label'=>'Pembayaran','icon'=>'wallet','href'=>'pembayaran.php','perm'=>'pembayaran.view'],
        ['key'=>'pengiriman','label'=>'Pengiriman','icon'=>'cart','href'=>'pengiriman.php','perm'=>'pengiriman.view'],
    ]],
    ['key'=>'penjualan','section'=>'PEMASARAN','items'=>[
        ['key'=>'promo','label'=>'Promo','icon'=>'tag','href'=>'promo.php','perm'=>'promo.view'],
        ['key'=>'voucher','label'=>'Voucher','icon'=>'tag','href'=>'voucher.php','perm'=>'voucher.view'],
        ['key'=>'testimoni','label'=>'Testimoni','icon'=>'star','href'=>'testimoni.php','perm'=>'testimoni.view'],
        ['key'=>'crm','label'=>'CRM','icon'=>'users','href'=>'crm.php','perm'=>'crm.view'],
        ['key'=>'pengumuman','label'=>'Pengumuman','icon'=>'tag','href'=>'pengumuman.php','perm'=>'pengumuman.view'],
    ]],
    ['key'=>'konten','section'=>'KONTEN WEBSITE','items'=>[
        ['key'=>'blog','label'=>'Blog & Berita','icon'=>'file-text','href'=>'blog.php','perm'=>'blog.view'],
    ]],
    ['key'=>'layanan','section'=>'LAYANAN PELANGGAN','items'=>[
        ['key'=>'pesan','label'=>'Pesan Masuk','icon'=>'inbox','href'=>'pesan.php','perm'=>'pesan.view','badge'=>'pesan_baru'],
    ]],
    ['key'=>'laporan','section'=>'KEUANGAN','items'=>[
        ['key'=>'laporan-keuangan','label'=>'Laporan Keuangan','icon'=>'file-chart','href'=>'laporan.php?jenis=keuangan','perm'=>'laporan.view'],
        ['key'=>'pengeluaran','label'=>'Pengeluaran','icon'=>'wallet','href'=>'pengeluaran.php','perm'=>'pengeluaran.view'],
        ['key'=>'laporan-penjualan','label'=>'Laporan Penjualan','icon'=>'trend-up','href'=>'laporan.php?jenis=penjualan','perm'=>'laporan.view'],
        ['key'=>'laporan-produk','label'=>'Laporan Produk','icon'=>'file-text','href'=>'laporan.php?jenis=produk','perm'=>'laporan.view'],
    ]],
    ['key'=>'analitik','section'=>'ANALITIK','items'=>[
        ['key'=>'analitik','label'=>'Analitik & Statistik','icon'=>'trend-up','href'=>'analitik.php','perm'=>'analitik.view'],
    ]],
    ['key'=>'pengaturan','section'=>'PENGATURAN','items'=>[
        ['key'=>'pengaturan','label'=>'Pengaturan Website','icon'=>'percent','href'=>'pengaturan.php','perm'=>'pengaturan.view'],
        ['key'=>'profil-admin','label'=>'Profil Admin','icon'=>'user','href'=>'profil.php'],
        ['key'=>'aktivitas','label'=>'Riwayat Aktivitas','icon'=>'clock','href'=>'aktivitas.php','perm'=>'aktivitas.view'],
        ['key'=>'logout','label'=>'Logout','icon'=>'logout','href'=>'logout.php','logout'=>true],
    ]],
];
// Jumlah pesan pelanggan berstatus "baru" (satu query ringan, hanya bila pengguna berhak melihat menu).
$sidebarBadges = ['pesan_baru' => 0];
if (rbacCan('pesan.view') && function_exists('shopHasTable') && isset($pdo) && shopHasTable($pdo, 'contact_messages')) {
    try { $sidebarBadges['pesan_baru'] = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'baru'")->fetchColumn(); } catch (Throwable $e) {}
}
// Tampilkan hanya menu yang diizinkan untuk role saat ini (pemeriksaan sebenarnya tetap di server).
foreach ($menus as $gi => $g) {
    $menus[$gi]['items'] = array_values(array_filter($g['items'], fn($it) => empty($it['perm']) || rbacCan($it['perm'])));
}
$menus = array_values(array_filter($menus, fn($g) => $g['items']));
function navIcon(string $name): string { return adminIcon($name); }

// Semua grup terbuka secara default; JS menutup grup yang sebelumnya dilipat user.
$openGroups = [];
foreach ($menus as $group) { if ($group['section']) $openGroups[$group['key']] = true; }
$groupKeys = array_values(array_map(fn($g) => $g['key'], array_filter($menus, fn($g) => $g['section'] !== '')));
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-mark"><img src="../assets/logo-round.png" alt="Logo Djakarta Parfum" width="40" height="40"></div>
        <div class="brand-copy"><strong>Djakarta Parfum</strong><span>Parfum · Admin</span></div>
        <button class="sidebar-close" id="sidebarClose" type="button" aria-label="Tutup menu"><?=adminIcon('x')?></button>
    </div>

    <div class="sidebar-scroll" id="sidebarScroll">
        <nav class="sidebar-nav" aria-label="Navigasi admin">
            <?php foreach ($menus as $group): ?>
                <?php if (!$group['section']): ?>
                    <?php foreach ($group['items'] as $item): ?>
                        <a class="nav-item nav-dashboard <?=($activePage===$item['key']?'active':'')?>" href="<?=e($item['href'])?>" data-nav data-page-key="<?=e($item['key'])?>"<?=($activePage===$item['key']?' aria-current="page"':'')?>>
                            <span class="nav-icon icon-blue"><?=navIcon($item['icon'])?></span>
                            <span class="nav-text"><?=e($item['label'])?></span>
                            <?php if ($activePage === $item['key']): ?><span class="nav-current" aria-hidden="true"></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <section class="nav-section is-open" data-nav-group="<?=e($group['key'])?>">
                        <button class="nav-section-head" type="button" aria-expanded="true" data-group-toggle>
                            <span><?=e($group['section'])?></span><span class="group-chevron"><?=adminIcon('chevron-down')?></span>
                        </button>
                        <div class="nav-section-items"><div class="nav-section-inner">
                            <?php foreach ($group['items'] as $item): ?>
                                <?php if (!empty($item['logout'])): ?>
                                    <form method="post" action="logout.php" class="logout-form" data-confirm="Keluar dari panel admin sekarang?" data-confirm-title="Konfirmasi Logout" data-confirm-ok="Logout">
                                        <input type="hidden" name="csrf" value="<?=e(adminCsrfToken())?>">
                                        <button type="submit" class="nav-item logout-link" data-page-key="logout">
                                            <span class="nav-icon icon-<?=e($group['key'])?>"><?=navIcon($item['icon'])?></span>
                                            <span class="nav-text"><?=e($item['label'])?></span>
                                        </button>
                                    </form>
                                <?php else: ?>
                                <a class="nav-item <?=($activePage===$item['key']?'active':'')?>" href="<?=e($item['href'])?>" data-nav data-page-key="<?=e($item['key'])?>"<?=($activePage===$item['key']?' aria-current="page"':'')?>>
                                    <span class="nav-icon icon-<?=e($group['key'])?>"><?=navIcon($item['icon'])?></span>
                                    <span class="nav-text"><?=e($item['label'])?></span>
                                    <?php $bd = !empty($item['badge']) ? (int)($sidebarBadges[$item['badge']] ?? 0) : 0; if ($bd > 0): ?><span class="nav-badge" data-badge="<?=e($item['badge'])?>" aria-label="<?=$bd?> pesan baru"><?=$bd > 99 ? '99+' : $bd?></span><?php endif; ?>
                                    <?php if ($activePage === $item['key']): ?><span class="nav-current" aria-hidden="true"></span><?php endif; ?>
                                </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div></div>
                    </section>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="sidebar-footer"><span class="status-dot"></span><span class="sidebar-footer-copy">Sistem aktif</span></div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<script>
/* Pulihkan state sidebar SEBELUM browser menggambar (tanpa kedip / lompat ke atas). */
(function(){
  try {
    var sc = document.getElementById('sidebarScroll');
    var v = Number(sessionStorage.getItem('djakartaparfum-admin-sidebar-scroll') || 0);
    if (sc && v) sc.scrollTop = v;
    var g = JSON.parse(localStorage.getItem('djakartaparfum-admin-sidebar-groups') || '{}') || {};
    document.querySelectorAll('[data-nav-group]').forEach(function(el){
      var k = el.getAttribute('data-nav-group');
      if (g[k] === false) { el.classList.remove('is-open'); var b = el.querySelector('[data-group-toggle]'); if (b) b.setAttribute('aria-expanded','false'); }
    });
    var act = document.querySelector('.nav-item.active');
    if (act) { var grp = act.closest('[data-nav-group]'); if (grp) grp.classList.add('is-open'); }
  } catch (e) {}
})();
</script>
