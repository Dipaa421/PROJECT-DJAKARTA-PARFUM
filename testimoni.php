<?php
/**
 * Halaman "Semua Testimoni": hanya ulasan berstatus Tampil (disetujui admin).
 * Rating rata-rata, jumlah ulasan, dan distribusi 5..1 dihitung dari database; tidak ada data contoh.
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/home_sections.php';

$total = 0; $avg = 0.0; $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$page = max(1, (int)($_GET['page'] ?? 1)); $perPage = 10;
$rows = [];
try {
    foreach ($pdo->query("SELECT rating, COUNT(*) n FROM testimonials WHERE status = 'Tampil' GROUP BY rating")->fetchAll() as $r) {
        $k = max(1, min(5, (int)$r['rating'])); $dist[$k] += (int)$r['n']; $total += (int)$r['n'];
    }
    if ($total > 0) {
        $sum = 0; foreach ($dist as $star => $n) $sum += $star * $n;
        $avg = round($sum / $total, 1);
    }
    $pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages);
    $off = ($page - 1) * $perPage;
    $rows = $pdo->query("SELECT t.nama, t.rating, t.isi, t.created_at, p.nama AS produk FROM testimonials t LEFT JOIN products p ON p.id = t.product_id
                         WHERE t.status = 'Tampil' ORDER BY t.created_at DESC, t.id DESC LIMIT $perPage OFFSET $off")->fetchAll();
} catch (Throwable $e) { error_log('Halaman testimoni: ' . $e->getMessage()); $pages = 1; }
// Lebar bar = porsi rating terhadap total ulasan Tampil (aman: tidak membagi nol karena hanya dipakai bila $total > 0).
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Testimoni Pelanggan — Djakarta Parfum</title>
    <?php require __DIR__ . '/includes/head_icons.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/home.css?v=4" rel="stylesheet">
    <style>
        body{margin:0;background:#f2f0eb}
        .tp{max-width:980px;margin:0 auto;padding:28px clamp(14px,3vw,28px) 20px;font-family:'Segoe UI',system-ui,sans-serif;color:#211e1a}
        .tp h1{font:700 clamp(1.6rem,3vw,2.2rem) Georgia,serif;color:#11100f;margin:0 0 18px}
        .tp-sum{display:grid;gap:22px;grid-template-columns:minmax(0,1fr);background:#fff;border:1px solid #dfd9cc;border-radius:14px;padding:22px;box-shadow:0 6px 22px rgba(17,16,15,.09);margin-bottom:22px}
        @media (min-width:700px){.tp-sum{grid-template-columns:220px 1fr;align-items:center}}
        .tp-avg{text-align:center}.tp-avg strong{display:block;font:700 3rem/1 Georgia,serif;color:#11100f}
        .tp-avg .hc-stars{font-size:1.2rem}.tp-avg small{display:block;margin-top:6px;color:#7d6c5e}
        .tp-bars{display:grid;gap:8px}
        .tp-bar{display:grid;grid-template-columns:34px 1fr 72px;gap:10px;align-items:center;font-size:.85rem}
        .tp-bar .track{height:10px;border-radius:6px;background:#dfd9cc;overflow:hidden}.tp-bar .fill{display:block;height:100%;border-radius:6px;background:#c2a572}
        .tp-bar .n{text-align:right;color:#7d6c5e}
        .tp-list{display:grid;gap:14px}
        .tp-pg{display:flex;gap:8px;justify-content:center;margin:22px 0}
        .tp-pg a,.tp-pg span{min-width:38px;height:38px;padding:0 12px;border-radius:999px;border:1px solid #dfd9cc;background:#fff;display:inline-flex;align-items:center;justify-content:center;color:#11100f;text-decoration:none;font-size:.88rem}
        .tp-pg .cur{background:#1f5d46;border-color:#1f5d46;color:#fff;font-weight:700}
    </style>
</head>
<body>
<?php $base = ''; $activeNav = ''; include 'includes/navbar.php'; ?>
<main class="tp" id="konten">
    <h1>Testimoni Pelanggan</h1>
    <?php if ($total === 0): ?>
        <div class="hc-empty">Belum ada ulasan yang ditampilkan. Ulasan muncul setelah pelanggan menilai pesanan dan disetujui admin.</div>
    <?php else: ?>
        <section class="tp-sum" aria-label="Ringkasan rating">
            <div class="tp-avg">
                <strong><?= e(number_format($avg, 1, ',', '.')) ?></strong>
                <?= homeStars($avg) ?>
                <small><?= (int)$total ?> ulasan</small>
            </div>
            <div class="tp-bars">
                <?php foreach ([5, 4, 3, 2, 1] as $star): $n = $dist[$star]; $pct = $total > 0 ? round($n / $total * 100) : 0; ?>
                    <div class="tp-bar" role="img" aria-label="<?= $star ?> bintang: <?= (int)$n ?> ulasan (<?= (int)$pct ?>%)">
                        <span><?= $star ?> ★</span>
                        <span class="track"><span class="fill" style="width:<?= (int)$pct ?>%"></span></span>
                        <span class="n"><?= (int)$n ?> <small>(<?= (int)$pct ?>%)</small></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="tp-list" aria-label="Daftar ulasan">
            <?php foreach ($rows as $t): ?>
                <figure class="hc-testi-card" style="min-height:0;margin:0">
                    <div class="hc-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim($t['nama']), 0, 1)) ?: '?') ?></div>
                    <div class="hc-testi-main">
                        <figcaption><strong><?= e(homePrivacyName($t['nama'])) ?></strong> <?= homeStars((float)$t['rating']) ?></figcaption>
                        <blockquote><?= e($t['isi']) ?></blockquote>
                        <small><?= !empty($t['produk']) ? 'Menu: ' . e($t['produk']) . ' · ' : '' ?><?= e(date('d M Y', strtotime($t['created_at']))) ?></small>
                    </div>
                </figure>
            <?php endforeach; ?>
        </section>
        <?php if (($pages ?? 1) > 1): ?>
            <nav class="tp-pg" aria-label="Halaman ulasan">
                <?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $page ? '<span class="cur" aria-current="page">' . $i . '</span>' : '<a href="?page=' . $i . '">' . $i . '</a>' ?><?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
