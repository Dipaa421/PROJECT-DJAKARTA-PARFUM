<?php
$activePage = 'pengaturan';
$pageTitle = 'Pengaturan Website';
require __DIR__ . '/_header.php';
require_once __DIR__ . '/../includes/site_settings.php';

const PG_FIELDS = ['site_name' => 120, 'site_tagline' => 160, 'contact_email' => 120, 'shipping_info' => 500, 'retur_window_jam' => 4];

/** Simpan gambar branding (logo/favicon): hanya png/jpg/webp, maks 2 MB, dicek isi sebenarnya (getimagesize). */
function pgSaveImage(array $f, string $prefix): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload gagal.');
    if ($f['size'] > 2 * 1024 * 1024) throw new RuntimeException('Ukuran gambar maksimal 2 MB.');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) throw new RuntimeException('Format gambar harus PNG, JPG, atau WEBP.');
    $name = $prefix . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../uploads/branding/' . $name)) throw new RuntimeException('Gagal menyimpan gambar.');
    return $name;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        foreach (PG_FIELDS as $k => $max) {
            if (!isset($_POST[$k])) continue;
            $v = trim((string)$_POST[$k]);
            if (mb_strlen($v) > $max) throw new RuntimeException("Isian $k terlalu panjang.");
            if ($k === 'contact_email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email tidak valid.');
            if ($k === 'retur_window_jam' && $v !== '' && (!ctype_digit($v) || (int)$v < 1 || (int)$v > 720)) throw new RuntimeException('Jendela retur 1–720 jam.');
            adminSetSetting($pdo, $k, $v);
        }
        foreach (['logo' => 'site_logo', 'favicon' => 'site_favicon'] as $field => $key) {
            if (!empty($_FILES[$field]['name'])) { $old = adminSetting($pdo, $key, ''); $new = pgSaveImage($_FILES[$field], $field); adminSetSetting($pdo, $key, $new); if ($old && preg_match('/^[a-z]+_[a-f0-9]{12}\.(png|jpg|webp)$/', $old)) @unlink(__DIR__ . '/../uploads/branding/' . $old); }
            if (!empty($_POST['hapus_' . $field])) { adminSetSetting($pdo, $key, ''); }
        }
        adminLog($pdo, 'pengaturan', 'website', 'Pengaturan umum diperbarui');
        adminFlash('success', 'Pengaturan website disimpan dan langsung diterapkan di halaman pelanggan.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect('pengaturan.php');
}
$csrf = adminCsrfToken();
$v = fn(string $k, string $d = '') => (string)adminSetting($pdo, $k, $d);
?>
<div class="breadcrumb">Dashboard / Pengaturan / Website</div>
<div class="page-heading"><div><strong>Pengaturan Website</strong><p>Tersimpan di database dan dipakai langsung oleh halaman pelanggan (footer, kontak, favicon). Kontak, alamat, dan media sosial dikelola melalui pengaturan website; jam &amp; status toko di <a href="operasional.php" data-nav>Operasional Toko</a>; QRIS &amp; metode pembayaran di <a href="pembayaran.php" data-nav>Pembayaran</a>; biaya pengiriman di <a href="pengiriman.php?tab=metode" data-nav>Pengiriman</a>.</p></div></div>
<section class="panel form-panel"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e($csrf)?>">
<div class="form-group-grid">
<div class="form-group"><label class="form-label">Nama website</label><input class="form-input" name="site_name" maxlength="120" value="<?=e($v('site_name', 'Djakarta Parfum'))?>"></div>
<div class="form-group"><label class="form-label">Tagline</label><input class="form-input" name="site_tagline" maxlength="160" value="<?=e($v('site_tagline', 'More Than a Fragrance, It’s a Lifestyle.'))?>"></div>
<div class="form-group"><label class="form-label">Email kontak</label><input class="form-input" type="email" name="contact_email" maxlength="120" value="<?=e($v('contact_email'))?>" placeholder="halo@djakartaparfum.com"></div>
<div class="form-group"><label class="form-label">Jendela pengajuan retur (jam)</label><input class="form-input" name="retur_window_jam" inputmode="numeric" maxlength="4" value="<?=e($v('retur_window_jam', '24'))?>"></div>
<div class="form-group full"><label class="form-label">Informasi pengiriman (tampil di checkout)</label><textarea class="form-input" name="shipping_info" rows="2" maxlength="500"><?=e($v('shipping_info'))?></textarea></div>
<div class="form-group"><label class="form-label">Logo (PNG/JPG/WEBP, maks 2 MB)</label><input class="form-input" type="file" name="logo" accept="image/png,image/jpeg,image/webp"><?php if ($v('site_logo')): ?><label><input type="checkbox" name="hapus_logo" value="1"> Hapus logo kustom</label><?php endif; ?></div>
<div class="form-group"><label class="form-label">Favicon (PNG, disarankan persegi)</label><input class="form-input" type="file" name="favicon" accept="image/png,image/jpeg,image/webp"><?php if ($v('site_favicon')): ?><label><input type="checkbox" name="hapus_favicon" value="1"> Hapus favicon kustom</label><?php endif; ?></div>
</div><div class="form-actions"><button class="btn btn-primary">Simpan Pengaturan</button></div></form></section>
<?php require __DIR__ . '/_footer.php'; ?>
