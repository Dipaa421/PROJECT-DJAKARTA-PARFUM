<?php
/**
 * RBAC Djakarta Parfum — Role-Based Access Control untuk seluruh backend ERP.
 * Hak akses disimpan di tabel role_permissions (dapat diubah Super Admin di Admin > Pengguna > Hak Akses).
 * Bila tabel belum ada/kosong, RBAC_DEFAULT_PERMS dipakai sebagai cadangan.
 * Setiap request admin diperiksa di server (rbacGuard); menyembunyikan tombol saja TIDAK dianggap cukup.
 */
require_once __DIR__ . '/features.php';
const RBAC_MODULES = [
    'dashboard' => 'Dashboard',
    'produk' => 'Produk',
    'kategori' => 'Kategori',
    'stok' => 'Stok',
    'pelanggan' => 'Pelanggan',
    'pengguna' => 'Pengguna & Administrator',
    'pesanan' => 'Pesanan',
    'pembayaran' => 'Pembayaran',
    'pengiriman' => 'Pengiriman',
    'retur' => 'Pengembalian & Penukaran',
    'promo' => 'Promo',
    'voucher' => 'Voucher',
    'blog' => 'Blog & Berita',
    'pesan' => 'Pesan Masuk',
    'testimoni' => 'Testimoni',
    'crm' => 'CRM',
    'pengumuman' => 'Pengumuman & Notifikasi',
    'laporan' => 'Laporan Keuangan',
    'pengeluaran' => 'Pengeluaran',
    'analitik' => 'Analitik & Statistik',
    'pengaturan' => 'Pengaturan',
    'aktivitas' => 'Riwayat Aktivitas',
];
const RBAC_ROLES = [
    'super_admin' => ['Super Admin', 'Hak akses penuh, termasuk mengelola role dan administrator.'],
    'administrator' => ['Administrator', 'Mengelola seluruh modul operasional; tidak dapat mengubah role/hak akses.'],
    'staff_produk' => ['Staff Produk', 'Produk, kategori, stok, dan promo.'],
    'staff_pesanan' => ['Staff Pesanan/Operasional', 'Pesanan, pengiriman, pengembalian, dan testimoni.'],
    'staff_pembayaran' => ['Staff Pembayaran', 'Pembayaran, pengeluaran, dan laporan keuangan.'],
    'staff_pelanggan' => ['Staff Pelanggan', 'Pelanggan, CRM, pengumuman, dan testimoni.'],
];
const RBAC_DEFAULT_PERMS = [
    'administrator' => ['dashboard.view', 'dashboard.edit', 'produk.view', 'produk.edit', 'kategori.view', 'kategori.edit', 'stok.view', 'stok.edit', 'pelanggan.view', 'pelanggan.edit', 'pengguna.view', 'pengguna.edit', 'pesanan.view', 'pesanan.edit', 'pembayaran.view', 'pembayaran.edit', 'pengiriman.view', 'pengiriman.edit', 'retur.view', 'retur.edit', 'promo.view', 'promo.edit', 'voucher.view', 'voucher.edit', 'blog.view', 'blog.edit', 'pesan.view', 'pesan.edit', 'testimoni.view', 'testimoni.edit', 'crm.view', 'crm.edit', 'pengumuman.view', 'pengumuman.edit', 'laporan.view', 'laporan.edit', 'pengeluaran.view', 'pengeluaran.edit', 'analitik.view', 'analitik.edit', 'pengaturan.view', 'pengaturan.edit', 'aktivitas.view', 'aktivitas.edit'],
    'staff_produk' => ['dashboard.view', 'produk.view', 'produk.edit', 'kategori.view', 'kategori.edit', 'stok.view', 'stok.edit', 'promo.view', 'promo.edit', 'voucher.view', 'voucher.edit', 'blog.view'],
    'staff_pesanan' => ['dashboard.view', 'pesanan.view', 'pesanan.edit', 'pengiriman.view', 'pengiriman.edit', 'retur.view', 'retur.edit', 'pelanggan.view', 'testimoni.view', 'pembayaran.view', 'pesan.view'],
    'staff_pembayaran' => ['dashboard.view', 'pembayaran.view', 'pembayaran.edit', 'pengeluaran.view', 'pengeluaran.edit', 'laporan.view', 'retur.view', 'pesanan.view', 'voucher.view'],
    'staff_pelanggan' => ['dashboard.view', 'pelanggan.view', 'pelanggan.edit', 'crm.view', 'crm.edit', 'pengumuman.view', 'pengumuman.edit', 'testimoni.view', 'testimoni.edit', 'pesanan.view', 'pesan.view', 'pesan.edit', 'blog.view', 'blog.edit'],
];

/**
 * Izin awal untuk modul yang ditambahkan belakangan (voucher, blog, pesan). Hanya MENAMBAH baris yang belum ada,
 * satu kali per versi skema (hcFeatureSchemaEnsure) — pengaturan hak akses khusus yang sudah dibuat Super Admin tidak ditimpa.
 * Super Admin selalu memiliki semua izin ('*').
 */
const RBAC_NEW_MODULE_DEFAULTS = [
    'administrator' => ['voucher.view', 'voucher.edit', 'blog.view', 'blog.edit', 'pesan.view', 'pesan.edit'],
    'staff_produk' => ['voucher.view', 'voucher.edit', 'blog.view'],
    'staff_pesanan' => ['pesan.view'],
    'staff_pembayaran' => ['voucher.view'],
    'staff_pelanggan' => ['pesan.view', 'pesan.edit', 'blog.view', 'blog.edit'],
];

/** Peta activePage (halaman admin) -> modul izin. null = cukup login admin (mis. profil sendiri). */
function rbacModuleForPage(string $page): ?string
{
    if ($page === 'profil-admin' || $page === 'logout') return null;
    if (str_starts_with($page, 'loyalty')) return 'loyalty';
    if (str_starts_with($page, 'laporan')) return 'laporan';
    if (in_array($page, ['operasional', 'tampilan', 'pengaturan', 'pengaturan-pembayaran', 'pengaturan-website'], true)) return 'pengaturan';
    if (in_array($page, ['administrator', 'hak-akses'], true)) return 'pengguna';
    if (in_array($page, ['produk-terlaris', 'statistik'], true)) return 'analitik';
    return array_key_exists($page, RBAC_MODULES) ? $page : 'dashboard';
}

function adminClientIp(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Baris admin yang sedang login (di-cache per request). null bila tidak login / akun nonaktif. */
function rbacCurrent(?PDO $pdo = null, bool $refresh = false): ?array
{
    static $cache = false;
    if ($cache !== false && !$refresh) return $cache;
    $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!isset($_SESSION['admin_id']) || !($pdo instanceof PDO)) return $cache = null;
    try {
        $st = $pdo->prepare('SELECT id, username, nama_lengkap, email, role, status FROM admin WHERE id = ?');
        $st->execute([(int)$_SESSION['admin_id']]);
        $row = $st->fetch();
    } catch (Throwable $e) {
        // Kolom RBAC belum ada (migrasi belum dijalankan): perlakukan akun pertama sebagai Super Admin agar tidak terkunci.
        $st = $pdo->prepare('SELECT id, username FROM admin WHERE id = ?');
        $st->execute([(int)$_SESSION['admin_id']]);
        $row = $st->fetch();
        if ($row) { $row['role'] = ((int)$row['id'] === 1) ? 'super_admin' : 'administrator'; $row['status'] = 'aktif'; $row['nama_lengkap'] = null; $row['email'] = null; }
    }
    if (!$row || ($row['status'] ?? 'aktif') !== 'aktif') return $cache = null;
    return $cache = $row;
}

/** Daftar izin sebuah role. Super Admin = ['*']. */
function rbacPermsForRole(PDO $pdo, string $role): array
{
    static $cache = [];
    if ($role === 'super_admin') return ['*'];
    if (isset($cache[$role])) return $cache[$role];
    try {
        $st = $pdo->prepare('SELECT permission FROM role_permissions WHERE role_key = ?');
        $st->execute([$role]);
        $perms = $st->fetchAll(PDO::FETCH_COLUMN);
        $has = (int)$pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn() > 0;
        if (!$has) $perms = RBAC_DEFAULT_PERMS[$role] ?? [];
    } catch (Throwable $e) {
        $perms = RBAC_DEFAULT_PERMS[$role] ?? [];
    }
    return $cache[$role] = array_map('strval', $perms);
}

function rbacCan(string $perm, ?PDO $pdo = null): bool
{
    $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
    $me = rbacCurrent($pdo);
    if (!$me || !($pdo instanceof PDO)) return false;
    $perms = rbacPermsForRole($pdo, (string)$me['role']);
    return in_array('*', $perms, true) || in_array($perm, $perms, true);
}

function rbacIsSuper(): bool
{
    $me = rbacCurrent();
    return $me !== null && $me['role'] === 'super_admin';
}

function rbacDeny(bool $json, string $msg = 'Anda tidak memiliki izin untuk tindakan ini.'): never
{
    http_response_code(403);
    if ($json) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'error' => $msg]); exit; }
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses ditolak</title>'
       . '<body style="font-family:system-ui,sans-serif;background:#f1eee9;color:#211e1a;display:grid;place-items:center;min-height:100vh;margin:0">'
       . '<div style="background:#fff;border:1px solid #dfd9cc;border-radius:16px;padding:32px;max-width:420px;text-align:center">'
       . '<h2 style="margin:0 0 8px">Akses ditolak</h2><p style="color:#6f665a">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>'
       . '<a href="index.php" style="color:#1b1917;font-weight:700">Kembali ke Dashboard</a></div></body>';
    exit;
}

/** Wajib login sebagai admin aktif (tanpa memeriksa izin modul). */
function rbacRequireLogin(bool $json = false): void
{
    if (rbacCurrent()) return;
    unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_role']);
    if ($json) { http_response_code(401); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'error' => 'Sesi admin berakhir. Login ulang.']); exit; }
    $_SESSION['login_notice'] = 'Silakan login sebagai administrator untuk melanjutkan.';
    header('Location: login.php');
    exit;
}

/** Wajib login admin aktif + izin. Dipakai di _header.php dan endpoint admin lain. */
function rbacRequire(string $perm, bool $json = false): void
{
    rbacRequireLogin($json);
    if (!rbacCan($perm)) rbacDeny($json);
}

/** Guard otomatis: GET/HEAD butuh <modul>.view, metode lain butuh <modul>.edit. */
function rbacGuardPage(string $activePage, bool $json = false): void
{
    $mod = rbacModuleForPage($activePage);
    if ($mod === null) { rbacRequireLogin($json); return; }
    $write = !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
    rbacRequire($mod . ($write ? '.edit' : '.view'), $json);
}

/** Catat aktivitas admin (tidak pernah menjatuhkan halaman bila gagal). */
function adminLog(PDO $pdo, string $modul, string $aksi, string $detail = ''): void
{
    try {
        $pdo->prepare('INSERT INTO admin_activity_logs (admin_id, username, modul, aksi, detail, ip) VALUES (?,?,?,?,?,?)')
            ->execute([isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, (string)($_SESSION['admin_username'] ?? ''),
                       substr($modul, 0, 30), substr($aksi, 0, 60), $detail, adminClientIp()]);
    } catch (Throwable $e) { error_log('adminLog: ' . $e->getMessage()); }
}
