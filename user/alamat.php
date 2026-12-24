<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_account.php';
$user = dpRequireUser($pdo); $uid = (int)$user['id_user'];
$msg = ''; $err = '';
$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sesi formulir kedaluwarsa. Muat ulang halaman.');
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'save') { dpSaveAddress($pdo, $uid, $_POST, (int)($_POST['id'] ?? 0)); $msg = 'Alamat disimpan.'; }
        elseif ($act === 'delete') { dpDeleteAddress($pdo, $uid, (int)($_POST['id'] ?? 0)); $msg = 'Alamat dihapus.'; }
        elseif ($act === 'default') { $pdo->prepare('UPDATE user_addresses SET is_default = (id = ?) WHERE user_id = ?')->execute([(int)$_POST['id'], $uid]); $msg = 'Alamat utama diperbarui.'; }
        if (!empty($_POST['next'])) { header('Location: ../checkout.php'); exit; }
    } catch (Throwable $e) { $err = $e->getMessage(); $edit = $_POST; }
}
if (!$edit && !empty($_GET['edit'])) { $s = $pdo->prepare('SELECT * FROM user_addresses WHERE id = ? AND user_id = ?'); $s->execute([(int)$_GET['edit'], $uid]); $edit = $s->fetch() ?: null; }
$rows = dpAddresses($pdo, $uid);
dpAccountStart($pdo, $user, 'alamat', 'Buku Alamat');
?>
<h1>Buku Alamat</h1>
<?php if ($msg): ?><div class="dp-alert ok"><?= e($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="dp-alert err" role="alert"><?= e($err) ?></div><?php endif; ?>
<div class="dp-two" style="padding-top:0">
  <div>
    <?php foreach ($rows as $a): ?>
    <div class="dp-box" style="margin-bottom:12px">
      <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><b><?= e($a['label']) ?></b><?= $a['is_default'] ? '<span class="dp-pill gold">Utama</span>' : '' ?><?= !empty($a['is_demo']) ? '<span class="dp-pill demo">DEMO</span>' : '' ?></div>
      <p style="margin:6px 0"><?= e($a['penerima']) ?> · <?= e($a['no_hp']) ?><br><?= e(dpFormatAddress($a)) ?><?= !empty($a['patokan']) ? '<br><small>Patokan: ' . e($a['patokan']) . '</small>' : '' ?></p>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="dp-btn dp-btn-line" style="min-height:38px;padding:8px 14px" href="alamat.php?edit=<?= (int)$a['id'] ?>">Edit</a>
        <?php if (!$a['is_default']): ?><form method="post"><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="action" value="default"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="dp-btn dp-btn-line" style="min-height:38px;padding:8px 14px">Jadikan utama</button></form><?php endif; ?>
        <form method="post" onsubmit="return confirm('Hapus alamat ini?')"><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="dp-btn dp-btn-line" style="min-height:38px;padding:8px 14px;color:#B3261E;border-color:#B3261E">Hapus</button></form>
      </div></div>
    <?php endforeach; if (!$rows): ?><div class="dp-empty">Belum ada alamat. Tambahkan alamat pengiriman pertama Anda.</div><?php endif; ?>
  </div>
  <form class="dp-box" method="post"><h3><?= !empty($edit['id']) ? 'Edit Alamat' : 'Tambah Alamat' ?></h3>
    <input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <?php if (!empty($_GET['next'])): ?><input type="hidden" name="next" value="1"><?php endif; ?>
    <?php foreach ([['label', 'Label (Rumah/Kantor)', 'Rumah', 40, 0], ['penerima', 'Nama penerima', $user['nama'], 120, 1], ['no_hp', 'Nomor HP', $user['no_hp'] ?? '', 20, 1],
        ['provinsi', 'Provinsi', '', 80, 1], ['kota', 'Kota/Kabupaten', '', 80, 1], ['kecamatan', 'Kecamatan', '', 80, 1], ['kelurahan', 'Kelurahan', '', 80, 1],
        ['kode_pos', 'Kode pos', '', 5, 1], ['alamat', 'Alamat lengkap (jalan, nomor, RT/RW)', '', 255, 1], ['patokan', 'Patokan rumah (opsional)', '', 160, 0]] as [$f, $l, $d, $mx, $req]): ?>
      <div class="dp-field"><label for="a_<?= $f ?>"><?= e($l) ?></label><input class="dp-input" id="a_<?= $f ?>" name="<?= $f ?>" maxlength="<?= $mx ?>" value="<?= e($edit[$f] ?? ($edit ? '' : $d)) ?>" <?= $req ? 'required' : '' ?> <?= $f === 'provinsi' ? 'list="dpProv"' : '' ?> <?= $f === 'kode_pos' ? 'inputmode="numeric" pattern="[0-9]{5}"' : '' ?>></div>
    <?php endforeach; ?>
    <datalist id="dpProv"><?php foreach (dpProvinces() as $pv): ?><option value="<?= e($pv) ?>"><?php endforeach; ?></datalist>
    <label style="display:flex;gap:8px;margin-bottom:12px"><input type="checkbox" name="is_default" value="1" <?= !empty($edit['is_default']) ? 'checked' : '' ?>> Jadikan alamat utama</label>
    <button class="dp-btn dp-btn-dark dp-btn-block" type="submit">Simpan Alamat</button>
    <?php if (!empty($edit['id'])): ?><a class="dp-btn dp-btn-line dp-btn-block" style="margin-top:8px" href="alamat.php">Batal</a><?php endif; ?>
  </form>
</div>
<?php dpAccountEnd($pdo); ?>
