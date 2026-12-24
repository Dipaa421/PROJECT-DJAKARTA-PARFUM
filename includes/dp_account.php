<?php
/** Layout & helper area akun pelanggan Djakarta Parfum. */
require_once __DIR__ . '/dp_layout.php';

function dpRequireUser(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) {
        $here = basename($_SERVER['SCRIPT_NAME']) . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '');
        header('Location: loginUser.php?redirect=' . urlencode('user/' . $here)); exit;
    }
    $s = $pdo->prepare('SELECT * FROM user WHERE id_user = ?'); $s->execute([(int)$_SESSION['user_id']]);
    $u = $s->fetch();
    if (!$u || ($u['status'] ?? 'aktif') !== 'aktif') { session_destroy(); header('Location: loginUser.php'); exit; }
    return $u;
}
function dpAccountStart(PDO $pdo, array $user, string $active, string $title): void
{
    dpPageStart($pdo, ['title' => $title, 'base' => '../', 'active' => '']);
    $items = ['profil' => ['profil.php', 'Ringkasan & Profil'], 'alamat' => ['alamat.php', 'Buku Alamat'], 'pesanan' => ['riwayat_pesanan.php', 'Pesanan Saya'],
              'favorit' => ['favorit.php', 'Favorit'], 'notif' => ['notifikasi.php', 'Notifikasi'], 'ulasan' => ['../testimoni.php', 'Ulasan'], 'retur' => ['pengajuan.php', 'Pengajuan Retur'],
              'password' => ['profil.php?tab=password', 'Ubah Password']];
    echo '<div class="dp-wrap dp-acc"><nav class="dp-acc-nav" aria-label="Menu akun">';
    foreach ($items as $k => [$href, $label]) echo '<a href="' . e($href) . '" class="' . ($active === $k ? 'on' : '') . '">' . e($label) . '</a>';
    echo '<a href="logoutUser.php" style="color:#B3261E">Keluar</a></nav><div>';
    if (!empty($user['is_demo'])) echo '<div class="dp-notice-demo"><b>AKUN DEMO</b> — data pada akun ini adalah contoh untuk demonstrasi.</div>';
}
function dpAccountEnd(PDO $pdo): void { echo '</div></div>'; dpPageEnd($pdo, ['base' => '../']); }

function dpStatusClass(string $s): string
{
    return match ($s) { 'Selesai', 'Lunas', 'Diterima', 'Diambil' => 'ok', 'Dibatalkan', 'Gagal', 'Gagal Diproses' => 'err', 'Menunggu' => 'warn', 'Dikonfirmasi', 'Diproses' => 'blue', 'Dikirim', 'Siap Diantar', 'Siap Diambil' => 'blue', default => '' };
}
function dpBadge(string $s, ?string $label = null): string { return '<span class="dp-status ' . dpStatusClass($s) . '">' . e($label ?? $s) . '</span>'; }

/** Pembatalan oleh pemilik: hanya status Menunggu & pembayaran belum Lunas. Mengembalikan stok tepat sekali (lewat jalur admin yang sama). */
function dpCancelOwnOrder(PDO $pdo, int $orderId, int $userId): string
{
    $s = $pdo->prepare("SELECT o.status, (SELECT COUNT(*) FROM payments p WHERE p.order_id = o.id_order AND p.status = 'Lunas' AND p.is_void = 0) AS lunas FROM orders o WHERE o.id_order = ? AND o.id_user = ?");
    $s->execute([$orderId, $userId]); $o = $s->fetch();
    if (!$o) throw new RuntimeException('Pesanan tidak ditemukan.');
    if ($o['status'] !== 'Menunggu' || (int)$o['lunas'] > 0) throw new RuntimeException('Pesanan sudah diproses/dibayar dan tidak dapat dibatalkan sendiri. Hubungi kami.');
    require_once __DIR__ . '/admin_setup.php';
    return adminUpdateOrderStatus($pdo, $orderId, 'Dibatalkan', false, 'Dibatalkan oleh pelanggan', 'pelanggan');
}

/** Alamat default/semua alamat pelanggan. */
function dpAddresses(PDO $pdo, int $userId): array
{
    $s = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC'); $s->execute([$userId]); return $s->fetchAll();
}
/** 38 provinsi Indonesia (data geografis publik) untuk saran isian formulir alamat. */
function dpProvinces(): array
{
    return ['Aceh','Sumatera Utara','Sumatera Barat','Riau','Kepulauan Riau','Jambi','Sumatera Selatan','Kepulauan Bangka Belitung','Bengkulu','Lampung',
        'DKI Jakarta','Jawa Barat','Banten','Jawa Tengah','DI Yogyakarta','Jawa Timur','Bali','Nusa Tenggara Barat','Nusa Tenggara Timur',
        'Kalimantan Barat','Kalimantan Tengah','Kalimantan Selatan','Kalimantan Timur','Kalimantan Utara',
        'Sulawesi Utara','Gorontalo','Sulawesi Tengah','Sulawesi Barat','Sulawesi Selatan','Sulawesi Tenggara',
        'Maluku','Maluku Utara','Papua','Papua Barat','Papua Barat Daya','Papua Selatan','Papua Tengah','Papua Pegunungan'];
}
/** Normalisasi nomor HP Indonesia -> 08xxxxxxxxx (atau '' bila tidak valid). */
function dpNormalizePhone(string $raw): string
{
    $hp = preg_replace('/[\s\-\.\(\)]+/', '', $raw);
    if (preg_match('/^(\+62|62)(8\d+)$/', $hp, $m)) $hp = '0' . $m[2];
    return preg_match('/^0[0-9]{8,14}$/', $hp) ? $hp : '';
}
/** Validasi alamat terstruktur. Mengembalikan data bersih atau melempar RuntimeException berisi pesan galat. */
function dpValidateAddress(array $in, bool $needName = true): array
{
    $g = fn($k, $max) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);
    $out = ['label' => $g('label', 40) ?: 'Rumah', 'penerima' => $g('penerima', 120), 'no_hp' => dpNormalizePhone((string)($in['no_hp'] ?? '')),
        'provinsi' => $g('provinsi', 80), 'kota' => $g('kota', 80), 'kecamatan' => $g('kecamatan', 80), 'kelurahan' => $g('kelurahan', 80),
        'kode_pos' => $g('kode_pos', 10), 'alamat' => $g('alamat', 255), 'patokan' => $g('patokan', 160)];
    if ($needName && mb_strlen($out['penerima']) < 2) throw new RuntimeException('Nama penerima wajib diisi.');
    if ($out['no_hp'] === '') throw new RuntimeException('Nomor HP penerima tidak valid. Contoh: 081234567890.');
    if ($out['provinsi'] === '') throw new RuntimeException('Provinsi wajib diisi.');
    if ($out['kota'] === '') throw new RuntimeException('Kota/Kabupaten wajib diisi.');
    if ($out['kecamatan'] === '') throw new RuntimeException('Kecamatan wajib diisi.');
    if ($out['kelurahan'] === '') throw new RuntimeException('Kelurahan wajib diisi.');
    if (!preg_match('/^[0-9]{5}$/', $out['kode_pos'])) throw new RuntimeException('Kode pos harus 5 digit.');
    if (mb_strlen($out['alamat']) < 8) throw new RuntimeException('Alamat lengkap wajib diisi (jalan, nomor, RT/RW; minimal 8 karakter).');
    return $out;
}
/** Satu baris teks alamat (untuk tampilan ringkas / struk). */
function dpFormatAddress(array $a): string
{
    $parts = [trim((string)($a['alamat'] ?? ''))];
    foreach (['kelurahan' => 'Kel. ', 'kecamatan' => 'Kec. ', 'kota' => '', 'provinsi' => ''] as $k => $pre) {
        if (!empty($a[$k])) $parts[] = $pre . $a[$k];
    }
    $s = implode(', ', array_filter($parts));
    if (!empty($a['kode_pos'])) $s .= ' ' . $a['kode_pos'];
    return $s;
}
/** Validasi & simpan alamat (buku alamat). Melempar RuntimeException berisi pesan galat. */
function dpSaveAddress(PDO $pdo, int $userId, array $in, int $id = 0): int
{
    $d = dpValidateAddress($in);
    if (mb_strlen($d['label']) > 40) throw new RuntimeException('Label alamat maks. 40 karakter.');
    $default = !empty($in['is_default']) ? 1 : 0;
    $count = (int)$pdo->query('SELECT COUNT(*) FROM user_addresses WHERE user_id = ' . $userId)->fetchColumn();
    if ($count === 0) $default = 1;
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $c = $pdo->prepare('SELECT id FROM user_addresses WHERE id = ? AND user_id = ?'); $c->execute([$id, $userId]);
            if (!$c->fetch()) throw new RuntimeException('Alamat tidak ditemukan.');
        }
        if ($default) $pdo->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
        $cols = [$d['label'], $d['penerima'], $d['no_hp'], $d['alamat'], $d['provinsi'], $d['kota'], $d['kecamatan'], $d['kelurahan'], $d['kode_pos'], $d['patokan'] ?: null, $default];
        if ($id > 0) {
            $pdo->prepare('UPDATE user_addresses SET label=?, penerima=?, no_hp=?, alamat=?, provinsi=?, kota=?, kecamatan=?, kelurahan=?, kode_pos=?, patokan=?, is_default=? WHERE id=? AND user_id=?')->execute([...$cols, $id, $userId]);
        } else {
            $pdo->prepare('INSERT INTO user_addresses (label,penerima,no_hp,alamat,provinsi,kota,kecamatan,kelurahan,kode_pos,patokan,is_default,user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute([...$cols, $userId]);
            $id = (int)$pdo->lastInsertId();
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $id;
}
function dpDeleteAddress(PDO $pdo, int $userId, int $id): void
{
    $pdo->prepare('DELETE FROM user_addresses WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    $left = $pdo->prepare('SELECT id FROM user_addresses WHERE user_id = ? AND is_default = 1'); $left->execute([$userId]);
    if (!$left->fetch()) $pdo->prepare('UPDATE user_addresses SET is_default = 1 WHERE user_id = ? ORDER BY id DESC LIMIT 1')->execute([$userId]);
}
