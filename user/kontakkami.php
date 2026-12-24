<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/contact_messages.php';
require_once '../includes/dp_layout.php';
$store = dpStore($pdo);
$formResult = null;
$old = ['nama' => '', 'email' => '', 'subjek' => '', 'pesan' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formResult = contactSubmit($pdo, $_POST, !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
    if (!$formResult['ok']) foreach ($old as $k => $_) $old[$k] = (string)($_POST[$k] ?? '');
} else {
    contactFormStart();
    if (!empty($_SESSION['user_id'])) {
        try { $u = $pdo->prepare('SELECT * FROM `user` WHERE id_user = ?'); $u->execute([(int)$_SESSION['user_id']]); $u = $u->fetch();
              if ($u) { $old['nama'] = (string)($u['nama'] ?? ''); $old['email'] = (string)($u['email'] ?? ''); } } catch (Throwable $e) {}
    }
}
$fe = fn($k) => !empty($formResult['errors'][$k]) ? '<div class="hint" style="color:#B3261E">' . e($formResult['errors'][$k]) . '</div>' : '';
dpPageStart($pdo, ['title' => 'Kontak', 'base' => '../', 'active' => 'kontak']);
?>
<section class="dp-pagehead"><div class="dp-wrap"><h1>Kontak Kami</h1><p>Tanya aroma, stok, atau status pesanan — kami siap membantu.</p></div></section>
<div class="dp-wrap dp-section"><div class="dp-two" style="padding-top:0">
  <div class="dp-box">
    <h2>Kirim Pesan</h2>
    <?php if ($formResult): ?><div class="dp-alert <?= $formResult['ok'] ? 'ok' : 'err' ?>" role="status"><?= e($formResult['message']) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>">
      <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="dp-field"><label for="nama">Nama</label><input class="dp-input" id="nama" name="nama" value="<?= e($old['nama']) ?>" required maxlength="100"><?= $fe('nama') ?></div>
      <div class="dp-field"><label for="email">Email</label><input class="dp-input" id="email" type="email" name="email" value="<?= e($old['email']) ?>" required maxlength="150"><?= $fe('email') ?></div>
      <div class="dp-field"><label for="subjek">Subjek</label><input class="dp-input" id="subjek" name="subjek" value="<?= e($old['subjek']) ?>" required maxlength="150"><?= $fe('subjek') ?></div>
      <div class="dp-field"><label for="pesan">Pesan</label><textarea class="dp-input" id="pesan" name="pesan" rows="5" required maxlength="3000"><?= e($old['pesan']) ?></textarea><?= $fe('pesan') ?></div>
      <button class="dp-btn dp-btn-dark" type="submit">Kirim Pesan</button>
    </form>
  </div>
  <aside class="dp-box">
    <h3>Informasi Toko</h3>
    <p><b>Jam operasional</b><br><?= e($store['jam']) ?></p>
    <?php if ($store['address']): ?><p><b>Alamat</b><br><?= nl2br(e($store['address'])) ?></p><?php endif; ?>
    <?php if ($store['phone']): ?><p><b>Telepon</b><br><?= e($store['phone']) ?></p><?php endif; ?>
    <?php if ($store['wa']): ?><p><b>WhatsApp</b><br><a href="<?= e(dpWaLink($store)) ?>" target="_blank" rel="noopener">+<?= e($store['wa']) ?></a></p><?php endif; ?>
    <?php if ($store['address']): $mapQ = trim(preg_replace('/\bRT\s*\d+\s*\/\s*RW\s*\d+,?\s*/i', '', $store['address'])); ?><iframe class="dp-map" title="Peta lokasi toko" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=<?= rawurlencode($mapQ) ?>&amp;z=16&amp;output=embed"></iframe><?php endif; ?>
    <?php if ($store['maps']): ?><p><a class="dp-btn dp-btn-line" href="<?= e($store['maps']) ?>" target="_blank" rel="noopener">Buka di Peta</a></p><?php endif; ?>
    <?php if ($store['area']): ?><p><b>Area pengiriman</b><br><?= nl2br(e($store['area'])) ?></p><?php endif; ?>
    <?php if (!$store['address'] && !$store['wa'] && !$store['phone']): ?><p class="dp-card-meta">Alamat, telepon, dan WhatsApp akan tampil di sini setelah diisi admin (Admin → Tampilan).</p><?php endif; ?>
  </aside>
</div></div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
