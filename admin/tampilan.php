<?php
/**
 * Admin › Tampilan Beranda — alur DRAFT -> PRATINJAU -> TERBITKAN.
 *  - Simpan Draft  : menyimpan isian beranda ke tabel app_settings_draft (tidak mengubah halaman publik).
 *  - Pratinjau     : beranda.php?preview=1 (hanya sesi admin) membaca draft tersimpan.
 *  - Terbitkan     : menyalin draft ke app_settings dalam satu transaksi (POST + CSRF).
 *  - Kontak resmi  : form terpisah, langsung tersimpan (tidak ikut draft).
 * Sebelum migration 20261024 dijalankan, halaman memberi peringatan dan menyediakan "Simpan Langsung" (perilaku lama).
 * Foto memakai validasi unggah yang sama dengan foto produk (adminSaveUploadedImage).
 */
require_once __DIR__ . '/../includes/site_settings.php';
require_once __DIR__ . '/../includes/home_draft.php';
$activePage = 'tampilan';
$pageTitle = 'Tampilan Beranda';
$hideSidebar = true;
require __DIR__ . '/_header.php';

$draftReady = homeDraftReady($pdo);
$draftRows  = homeDraftRows($pdo);
$draftInfo  = homeDraftInfo($pdo);
$published  = homePublishedValues($pdo);
if ($published['announce_on'] === '') $published['announce_on'] = '1';
$E = fn(string $k) => $draftRows[$k] ?? $published[$k] ?? ''; // nilai efektif: draft bila ada, selain itu yang terbit
$S = fn(string $k, string $d = '') => adminSetting($pdo, $k, $d) ?? $d;

$v = [
    'hero_title'    => $E('hero_title'),
    'hero_desc'     => $E('hero_desc'),
    'announce_on'   => $E('announce_on') === '1',
    'announce_text' => $E('announce_text'),
    'about_title'   => $E('about_title'),
    'about_text'    => $E('about_text'),
    'contact_wa'    => $S('contact_wa'),
    'contact_phone' => $S('contact_phone'),
    'contact_address' => $S('contact_address'),
    'contact_maps'  => $S('contact_maps'),
    'pickup_note'   => $S('pickup_note'),
    'ongkir_note'   => $S('ongkir_note'),
    'contact_instagram' => $S('contact_instagram'),
    'contact_tiktok' => $S('contact_tiktok'),
];
$featured = [];
foreach (explode(',', $E('featured_ids')) as $x) { $x = (int)trim($x); if ($x > 0) $featured[$x] = $x; }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newFiles = [];
    $do = (string)($_POST['do'] ?? '');
    try {
        adminRequirePostCsrf();
        $t = fn(string $k) => trim((string)($_POST[$k] ?? ''));

        if ($do === 'publish') {
            $n = homeDraftPublish($pdo);
            adminFlash('success', 'Draft diterbitkan: ' . $n . ' pengaturan beranda kini tampil di halaman pelanggan.');
            adminRedirect('tampilan.php');
        }
        if ($do === 'discard') {
            homeDraftDiscard($pdo);
            adminFlash('success', 'Draft dibuang. Halaman publik tidak berubah.');
            adminRedirect('tampilan.php');
        }
        if ($do === 'save_contact') {
            foreach (['contact_address' => 200, 'pickup_note' => 250, 'ongkir_note' => 250] as $k => $max) { $v[$k] = $t($k); if (mb_strlen($v[$k]) > $max) $errors[$k] = 'Maksimal ' . $max . ' karakter.'; }
            foreach (['contact_wa', 'contact_phone'] as $k) {
                $v[$k] = $t($k);
                if ($v[$k] !== '' && !preg_match('/^[0-9+\s().-]{6,25}$/', $v[$k])) $errors[$k] = 'Gunakan angka, spasi, +, -, atau tanda kurung (6–25 karakter).';
            }
            foreach (['contact_maps', 'contact_instagram', 'contact_tiktok'] as $k) {
                $v[$k] = $t($k);
                if ($v[$k] !== '' && (siteSafeUrl($v[$k]) === '' || strlen($v[$k]) > 250)) $errors[$k] = 'Tautan harus diawali http:// atau https:// dan maksimal 250 karakter.';
            }
            if ($errors) throw new RuntimeException('Kontak belum disimpan. Periksa isian yang ditandai.');
            $pdo->beginTransaction();
            try { foreach (['contact_wa', 'contact_phone', 'contact_address', 'contact_maps', 'pickup_note', 'ongkir_note', 'contact_instagram', 'contact_tiktok'] as $k) adminSetSetting($pdo, $k, $v[$k]); $pdo->commit(); }
            catch (Throwable $e2) { if ($pdo->inTransaction()) $pdo->rollBack(); throw new RuntimeException('Gagal menyimpan kontak.'); }
            adminFlash('success', 'Kontak resmi disimpan dan langsung tampil di beranda & footer.');
            adminRedirect('tampilan.php');
        }
        if ($do !== 'save_draft' && $do !== 'save_direct') throw new RuntimeException('Aksi tidak dikenali.');
        if ($do === 'save_draft' && !$draftReady) throw new RuntimeException('Tabel draft belum ada. Backup database lalu jalankan migrations/20261024_tahap7_final.sql.');

        // ----- Validasi isian beranda (server-side) -----
        $v['announce_on'] = !empty($_POST['announce_on']);
        foreach (['hero_title' => 80, 'hero_desc' => 200, 'announce_text' => 200, 'about_title' => 60, 'about_text' => 240] as $k => $max) {
            $v[$k] = $t($k);
            if (mb_strlen($v[$k]) > $max) $errors[$k] = 'Maksimal ' . $max . ' karakter.';
        }
        $featured = [];
        foreach ((array)($_POST['featured'] ?? []) as $x) { $x = (int)$x; if ($x > 0) $featured[$x] = $x; }
        if (count($featured) > 6) $errors['featured'] = 'Pilih maksimal 6 produk unggulan.';
        if ($featured) {
            $in = implode(',', array_map('intval', $featured));
            $exist = array_map('intval', $pdo->query("SELECT id FROM products WHERE id IN ($in)")->fetchAll(PDO::FETCH_COLUMN));
            $featured = array_values(array_intersect($featured, $exist));
        }

        // Foto: unggah baru / kembalikan ke bawaan / pertahankan nilai efektif saat ini.
        $imgNew = []; $imgReset = [];
        foreach (HOME_DRAFT_IMG_KEYS as $k) {
            if (!empty($_POST['reset_' . $k])) { $imgReset[$k] = true; continue; }
            $f = $_FILES[$k] ?? null;
            if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && !$errors) {
                try { $imgNew[$k] = adminSaveUploadedImage($f); $newFiles[] = $imgNew[$k]; }
                catch (RuntimeException $ex) { $errors[$k] = $ex->getMessage(); }
            }
        }
        if ($errors) throw new RuntimeException('Pengaturan belum disimpan. Periksa isian yang ditandai.');

        $vals = [
            'hero_title' => $v['hero_title'], 'hero_desc' => $v['hero_desc'],
            'announce_on' => $v['announce_on'] ? '1' : '0', 'announce_text' => $v['announce_text'],
            'featured_ids' => implode(',', $featured),
            'about_title' => $v['about_title'], 'about_text' => $v['about_text'],
        ];
        foreach (HOME_DRAFT_IMG_KEYS as $k) $vals[$k] = isset($imgReset[$k]) ? '' : ($imgNew[$k] ?? $E($k));

        if ($do === 'save_draft') {
            $before = $draftRows;
            homeDraftSave($pdo, $vals, (string)($_SESSION['admin_username'] ?? 'admin'));
            // File draft lama yang tergantikan dan tidak dipakai di mana pun ikut dibersihkan.
            $keep = array_values(array_filter(array_map(fn($k) => ($published[$k] ?? ''), HOME_DRAFT_IMG_KEYS)));
            foreach (HOME_DRAFT_IMG_KEYS as $k) if (!empty($before[$k]) && $before[$k] !== $vals[$k] && !in_array($before[$k], $vals, true)) homeDraftDeleteImageIfOrphan($pdo, $before[$k], $keep);
            adminFlash('success', 'Draft tersimpan. Halaman publik belum berubah — gunakan Pratinjau, lalu Terbitkan.');
        } else { // save_direct: hanya sebelum migration (perilaku lama); langsung memengaruhi halaman publik
            $pdo->beginTransaction();
            try { foreach ($vals as $k => $val) adminSetSetting($pdo, $k, (string)$val); $pdo->commit(); }
            catch (Throwable $e2) { if ($pdo->inTransaction()) $pdo->rollBack(); throw new RuntimeException('Gagal menyimpan pengaturan.'); }
            adminFlash('success', 'Pengaturan tampilan beranda disimpan langsung (tanpa draft).');
        }
        adminRedirect('tampilan.php');
    } catch (Throwable $ex) {
        foreach ($newFiles as $nf) { $f = adminUploadDir() . DIRECTORY_SEPARATOR . $nf; if (is_file($f)) @unlink($f); }
        adminFlash('error', $ex->getMessage());
        $flashItems = adminTakeFlash();
    }
}

$products = $pdo->query('SELECT p.id, p.nama, c.nama AS kategori FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.nama')->fetchAll();
$csrf = adminCsrfToken();
$err = fn(string $k) => isset($errors[$k]) ? '<div class="form-error" role="alert">' . e($errors[$k]) . '</div>' : '';
$heroPrev = function (string $key, int $i) use ($pdo, $E): array {
    $f = siteUploadedImage($E($key));
    return [$f ? adminProductImageUrl($f) : '../' . SITE_HERO_DEFAULTS[$i], (bool)$f];
};
$aboutF = siteUploadedImage($E('about_img'));
$aboutPrev = $aboutF ? adminProductImageUrl($aboutF) : '../' . SITE_ABOUT_IMG_DEFAULT;
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Pengaturan / Tampilan Beranda</div>
<div class="page-heading"><div><strong>Tampilan Beranda</strong><p>Alur <strong>Draft → Pratinjau → Terbitkan</strong>: ubah isian, simpan sebagai draft, lihat pratinjau, baru terbitkan. Halaman pelanggan hanya membaca versi yang sudah diterbitkan. Bagian yang dikosongkan tidak ditampilkan.</p></div></div>

<?php if (!$draftReady): ?>
<section class="panel form-panel" style="margin-bottom:14px;border-color:#c2a572"><div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Draft belum aktif</div><div class="panel-sub">Tabel draft belum ada. Backup database, lalu jalankan <code>migrations/20261024_tahap7_final.sql</code> di phpMyAdmin. Sampai itu dilakukan, tombol <strong>Simpan Langsung</strong> memakai perilaku lama (langsung memengaruhi halaman publik).</div></div></div></div></section>
<?php else: ?>
<section class="panel form-panel hc-draftbar" style="margin-bottom:14px" aria-label="Status draft">
    <div class="panel-head"><div class="panel-title-wrap"><div>
        <div class="panel-title"><?= $draftInfo['exists'] ? 'Draft tersimpan — belum terbit' : 'Tidak ada draft' ?></div>
        <div class="panel-sub"><?php if ($draftInfo['exists']): ?>Terakhir disimpan <?=e($draftInfo['updated_at'])?> <?= $draftInfo['updated_by'] ? 'oleh ' . e($draftInfo['updated_by']) : '' ?>. Form di bawah menampilkan isi draft ini. Halaman publik masih memakai versi terbit.<?php else: ?>Form di bawah menampilkan isi yang sedang terbit. Ubah lalu tekan <strong>Simpan Draft</strong> untuk memulai draft.<?php endif; ?></div>
    </div></div></div>
    <div class="form-actions" style="justify-content:flex-start;flex-wrap:wrap;gap:10px">
        <?php if ($draftInfo['exists']): ?>
            <a class="btn btn-ghost" href="../index.php?preview=1" target="_blank" rel="noopener"><?=adminIcon('eye')?>Pratinjau Draft (tab baru)</a>
            <form method="post" style="display:inline" data-confirm="Terbitkan draft tersimpan ke halaman pelanggan sekarang?" data-confirm-title="Terbitkan Draft" data-confirm-ok="Terbitkan"><input type="hidden" name="csrf" value="<?=e(adminCsrfToken())?>"><input type="hidden" name="do" value="publish"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Terbitkan Draft Tersimpan</button></form>
            <form method="post" style="display:inline" data-confirm="Buang draft? Isi yang sedang terbit tidak berubah." data-confirm-title="Buang Draft" data-confirm-ok="Buang Draft" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e(adminCsrfToken())?>"><input type="hidden" name="do" value="discard"><button class="btn btn-ghost" type="submit">Buang Draft</button></form>
        <?php else: ?><span class="muted">Pratinjau dan Terbitkan aktif setelah draft pertama disimpan.</span><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf" value="<?=e($csrf)?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?=ADMIN_MAX_UPLOAD?>">

    <section class="panel form-panel hc-preview" id="hcPreview" style="margin-bottom:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Pratinjau sebelum terbit</div><div class="panel-sub">Pratinjau cepat dari isian yang sedang diketik (hanya di browser ini, belum disimpan). Pratinjau penuh halaman ada pada tombol <strong>Pratinjau Draft</strong> setelah Simpan Draft.</div></div></div></div>
        <div class="pv-marquee" id="pvMarquee" hidden><span id="pvMarqueeText"></span></div>
        <div class="pv-hero"><div class="pv-slides" id="pvSlides"></div><div class="pv-dots" id="pvDots"></div></div>
        <div class="pv-about"><img id="pvAboutImg" alt="" width="160" height="120"><div><strong id="pvAboutTitle"></strong><p id="pvAboutText"></p></div></div>
    </section>

    <section class="panel form-panel">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Teks hero</div><div class="panel-sub">Judul dan deskripsi di sisi kiri hero beranda. Dikosongkan = memakai teks bawaan (tagline Djakarta Parfum).</div></div></div></div>
        <div class="form-group-grid">
            <div class="form-group full"><label class="form-label" for="hero_title">Judul hero (maks. 80 karakter)</label><input class="form-input" id="hero_title" name="hero_title" maxlength="80" value="<?=e($v['hero_title'])?>" placeholder="<?=e(SITE_HERO_TITLE_DEFAULT)?>"><?=$err('hero_title')?></div>
            <div class="form-group full"><label class="form-label" for="hero_desc">Deskripsi hero (maks. 200 karakter)</label><textarea class="form-textarea" id="hero_desc" name="hero_desc" maxlength="200" rows="2" placeholder="<?=e(SITE_HERO_DESC_DEFAULT)?>"><?=e($v['hero_desc'])?></textarea><?=$err('hero_desc')?></div>
        </div>
    </section>

    <section class="panel form-panel" style="margin-top:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Running text pengumuman</div><div class="panel-sub">Tampil di bawah navbar, diikuti promo produk yang sedang aktif. Disembunyikan bila tidak ada pengumuman maupun promo.</div></div></div></div>
        <div class="form-group-grid">
            <div class="form-group full"><label class="form-label" for="announce_text">Teks pengumuman</label>
                <input class="form-input" id="announce_text" name="announce_text" maxlength="200" value="<?=e($v['announce_text'])?>" placeholder="Promo spesial Djakarta Parfum — More Than a Fragrance, It’s a Lifestyle."><?=$err('announce_text')?></div>
            <div class="form-group"><label class="form-label"><input type="checkbox" name="announce_on" value="1" <?=$v['announce_on']?'checked':''?>> Tampilkan pengumuman</label></div>
        </div>
    </section>

    <section class="panel form-panel" style="margin-top:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Foto hero (maksimal 3 slide)</div><div class="panel-sub">JPG/PNG/WEBP, maks. 5 MB. Tanpa unggahan, slide memakai foto bawaan proyek (placeholder). Slide berganti otomatis tiap 3 detik.</div></div></div></div>
        <div class="form-group-grid">
        <?php for ($i = 1; $i <= 3; $i++): [$src, $custom] = $heroPrev('hero_img' . $i, $i - 1); ?>
            <div class="form-group"><label class="form-label" for="hero_img<?=$i?>">Slide <?=$i?></label>
                <img src="<?=e($src)?>" alt="Pratinjau slide <?=$i?>" style="width:100%;max-width:260px;aspect-ratio:4/3;object-fit:cover;border-radius:10px;display:block;margin-bottom:8px">
                <input class="upload-file" id="hero_img<?=$i?>" name="hero_img<?=$i?>" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><?=$err('hero_img' . $i)?>
                <?php if ($custom): ?><label class="form-hint"><input type="checkbox" name="reset_hero_img<?=$i?>" value="1"> Kembalikan ke foto bawaan</label><?php endif; ?></div>
        <?php endfor; ?>
        </div>
    </section>

    <section class="panel form-panel" style="margin-top:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Menu pilihan (cadangan Best Seller)</div><div class="panel-sub">Best Seller dihitung otomatis dari penjualan. Bila data penjualan belum cukup, beranda menampilkan "Menu Pilihan" dari produk yang Anda centang di sini (maks. 6).</div></div></div></div>
        <?=$err('featured')?>
        <div style="display:grid;gap:6px;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));max-height:240px;overflow:auto;padding:4px">
            <?php foreach ($products as $p): ?><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="featured[]" value="<?=(int)$p['id']?>" <?=in_array((int)$p['id'], $featured, true)?'checked':''?>> <span><?=e($p['nama'])?> <small class="muted"><?=e($p['kategori'] ?? '')?></small></span></label><?php endforeach; ?>
            <?php if (!$products): ?><span class="muted">Belum ada produk.</span><?php endif; ?>
        </div>
    </section>

    <section class="panel form-panel" style="margin-top:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Bagian Tentang Djakarta Parfum</div><div class="panel-sub">Ringkasan di beranda; tombol Selengkapnya menuju halaman Tentang Kami yang sudah ada.</div></div></div></div>
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="about_title">Judul</label><input class="form-input" id="about_title" name="about_title" maxlength="60" value="<?=e($v['about_title'])?>" placeholder="Djakarta Parfum"><?=$err('about_title')?></div>
            <div class="form-group full"><label class="form-label" for="about_text">Deskripsi singkat (maks. 240 karakter)</label><textarea class="form-textarea" id="about_text" name="about_text" maxlength="240" rows="3"><?=e($v['about_text'])?></textarea><?=$err('about_text')?></div>
            <div class="form-group"><label class="form-label" for="about_img">Foto suasana</label>
                <img src="<?=e($aboutPrev)?>" alt="Pratinjau foto Tentang" style="width:100%;max-width:260px;aspect-ratio:4/3;object-fit:cover;border-radius:10px;display:block;margin-bottom:8px">
                <input class="upload-file" id="about_img" name="about_img" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><?=$err('about_img')?>
                <?php if ($aboutF): ?><label class="form-hint"><input type="checkbox" name="reset_about_img" value="1"> Kembalikan ke foto bawaan</label><?php endif; ?></div>
        </div>
    </section>

    <div class="panel form-panel" style="margin-top:14px"><div class="form-actions">
        <?php if ($draftReady): ?><button class="btn btn-primary" type="submit" name="do" value="save_draft"><?=adminIcon('check')?>Simpan Draft</button>
        <?php else: ?><button class="btn btn-primary" type="submit" name="do" value="save_direct"><?=adminIcon('check')?>Simpan Langsung</button><?php endif; ?>
    </div></div>
</form>
<form method="post" novalidate style="margin-top:14px">
    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="do" value="save_contact">
    <section class="panel form-panel" style="margin-top:14px">
        <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Kontak resmi</div><div class="panel-sub">Tampil di beranda dan footer hanya jika diisi. <strong>Disimpan langsung</strong> (tidak ikut draft). Jangan isi data contoh.</div></div></div></div>
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="contact_wa">Nomor WhatsApp</label><input class="form-input" id="contact_wa" name="contact_wa" inputmode="tel" maxlength="25" value="<?=e($v['contact_wa'])?>" placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx"><?=$err('contact_wa')?></div>
            <div class="form-group"><label class="form-label" for="contact_phone">Telepon (opsional)</label><input class="form-input" id="contact_phone" name="contact_phone" inputmode="tel" maxlength="25" value="<?=e($v['contact_phone'])?>"><?=$err('contact_phone')?></div>
            <div class="form-group full"><label class="form-label" for="contact_address">Alamat</label><input class="form-input" id="contact_address" name="contact_address" maxlength="200" value="<?=e($v['contact_address'])?>"><?=$err('contact_address')?></div>
            <div class="form-group full"><label class="form-label" for="pickup_note">Catatan pengambilan (tampil di checkout Pickup)</label><input class="form-input" id="pickup_note" name="pickup_note" maxlength="250" value="<?=e($v['pickup_note'])?>"><?=$err('pickup_note')?></div>
            <div class="form-group full"><label class="form-label" for="ongkir_note">Catatan ongkir (tampil di checkout Dikirim)</label><input class="form-input" id="ongkir_note" name="ongkir_note" maxlength="250" value="<?=e($v['ongkir_note'])?>"><?=$err('ongkir_note')?></div>
            <div class="form-group full"><label class="form-label" for="contact_maps">Tautan Google Maps</label><input class="form-input" id="contact_maps" name="contact_maps" type="url" maxlength="250" value="<?=e($v['contact_maps'])?>" placeholder="https://maps.google.com/..."><?=$err('contact_maps')?></div>
            <div class="form-group"><label class="form-label" for="contact_instagram">Instagram (URL)</label><input class="form-input" id="contact_instagram" name="contact_instagram" type="url" maxlength="250" value="<?=e($v['contact_instagram'])?>" placeholder="https://instagram.com/..."><?=$err('contact_instagram')?></div>
            <div class="form-group"><label class="form-label" for="contact_tiktok">TikTok (URL)</label><input class="form-input" id="contact_tiktok" name="contact_tiktok" type="url" maxlength="250" value="<?=e($v['contact_tiktok'])?>" placeholder="https://tiktok.com/@..."><?=$err('contact_tiktok')?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Kontak</button></div>
    </section>
</form>
<script>
/* Pratinjau langsung (hanya di browser admin; tidak menyimpan apa pun) */
(function(){
  var $=function(id){return document.getElementById(id);};
  var txt=$('announce_text'), on=document.querySelector('input[name="announce_on"]');
  var tt=$('about_title'), tx=$('about_text'), ai=$('about_img');
  function marquee(){var m=$('pvMarquee'); var show=on&&on.checked&&txt&&txt.value.trim()!==''; m.hidden=!show; $('pvMarqueeText').textContent=txt?txt.value:'';}
  function about(){$('pvAboutTitle').textContent=(tt&&tt.value.trim())||'Judul bagian Tentang'; $('pvAboutText').textContent=(tx&&tx.value.trim())||'Deskripsi singkat akan tampil di sini.';}
  var urls={};
  function src(inp,fallback){var f=inp&&inp.files&&inp.files[0]; if(f){if(urls[inp.id]) URL.revokeObjectURL(urls[inp.id]); urls[inp.id]=URL.createObjectURL(f); return urls[inp.id];} return fallback;}
  var heroBase=[1,2,3].map(function(i){var im=document.querySelector('img[alt="Pratinjau slide '+i+'"]'); return im?im.getAttribute('src'):'';});
  var aboutBase=(document.querySelector('img[alt="Pratinjau foto Tentang"]')||{}).src||'';
  var idx=0, timer=null;
  function hero(){
    var box=$('pvSlides'), dots=$('pvDots'); box.textContent=''; dots.textContent='';
    [1,2,3].forEach(function(i){var im=document.createElement('img'); im.alt='Pratinjau slide '+i; im.src=src($('hero_img'+i),heroBase[i-1]); im.className='pv-slide'+(i-1===idx?' on':''); box.appendChild(im);
      var d=document.createElement('span'); d.className=i-1===idx?'on':''; dots.appendChild(d);});
  }
  function tick(){idx=(idx+1)%3; document.querySelectorAll('#pvSlides .pv-slide').forEach(function(im,i){im.classList.toggle('on',i===idx);}); document.querySelectorAll('#pvDots span').forEach(function(d,i){d.classList.toggle('on',i===idx);});}
  [txt,on,tt,tx].forEach(function(e){e&&e.addEventListener('input',function(){marquee();about();});});
  [1,2,3].forEach(function(i){var e=$('hero_img'+i); e&&e.addEventListener('change',hero);});
  ai&&ai.addEventListener('change',function(){$('pvAboutImg').src=src(ai,aboutBase);});
  $('pvAboutImg').src=aboutBase; marquee(); about(); hero();
  var reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if(!reduce) timer=setInterval(tick,3000);
})();
</script>
<?php require __DIR__ . '/_footer.php'; ?>
