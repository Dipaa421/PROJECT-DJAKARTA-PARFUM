<?php
/**
 * ADMIN — OPERASIONAL TOKO
 * Jadwal mingguan, libur/jam khusus, override manual, pesan & pengumuman modal pelanggan.
 * Logika & validasi ada di includes/store_hours.php; halaman ini hanya form + tampilan.
 */
$activePage = 'operasional';
$pageTitle = 'Operasional Toko';
// Memuat helper metadata status toko agar storeStateMeta() tersedia di halaman admin.
require_once __DIR__ . '/../includes/store_ui.php';
require __DIR__ . '/_header.php';

/* Isian yang gagal tervalidasi dikembalikan ke form (satu kali) agar admin tidak mengetik ulang. */
$old = $_SESSION['ops_old'] ?? [];
unset($_SESSION['ops_old']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    try {
        adminRequirePostCsrf();
        switch ($action) {
            case 'save_weekly':
                storeSaveWeekly($pdo, [
                    'open' => is_array($_POST['open'] ?? null) ? $_POST['open'] : [],
                    'from' => is_array($_POST['from'] ?? null) ? $_POST['from'] : [],
                    'to'   => is_array($_POST['to'] ?? null) ? $_POST['to'] : [],
                ]);
                shopStoreInfoNotify($pdo, 'Jam operasional diperbarui', 'Jam operasional Djakarta Parfum telah diperbarui. Cek jadwal terbaru sebelum memesan.');
                adminFlash('success', 'Jadwal operasional toko berhasil disimpan. Perubahan langsung terlihat pada halaman pelanggan.');
                break;
            case 'save_breakfast':
                storeSaveBreakfastWeekly($pdo, [
                    'available' => is_array($_POST['available'] ?? null) ? $_POST['available'] : [],
                    'from' => is_array($_POST['from'] ?? null) ? $_POST['from'] : [],
                    'to'   => is_array($_POST['to'] ?? null) ? $_POST['to'] : [],
                ]);
                shopStoreInfoNotify($pdo, 'Jadwal menu sarapan diperbarui', 'Jadwal menu sarapan Djakarta Parfum telah diperbarui.');
                adminFlash('success', 'Jadwal menu sarapan berhasil disimpan.');
                break;
            case 'apply_defaults':
                storeApplyDefaultSchedules($pdo);
                shopStoreInfoNotify($pdo, 'Jam operasional diperbarui', 'Jam operasional Djakarta Parfum kembali ke jadwal standar.');
                adminFlash('success', 'Jadwal standar Djakarta Parfum untuk toko dan sarapan berhasil diterapkan.');
                break;
            case 'add_special':
                storeAddSpecialDay($pdo, $_POST);
                shopStoreInfoNotify($pdo, 'Informasi hari khusus', 'Ada jadwal khusus/libur baru di Djakarta Parfum. Lihat detail di halaman Kontak Kami.');
                adminFlash('success', 'Tanggal khusus berhasil ditambahkan dan akan mengesampingkan jadwal mingguan pada tanggal tersebut.');
                break;
            case 'delete_special':
                if (storeDeleteSpecialDay($pdo, (int)($_POST['id'] ?? 0))) {
                    shopStoreInfoNotify($pdo, 'Jadwal khusus diperbarui', 'Jadwal khusus/libur Djakarta Parfum telah diperbarui.');
                    adminFlash('success', 'Tanggal khusus dihapus. Jadwal mingguan berlaku kembali pada tanggal itu.');
                }
                else adminFlash('error', 'Tanggal khusus tidak ditemukan (mungkin sudah dihapus).');
                break;
            case 'save_texts':
                storeSaveTexts($pdo, $_POST);
                adminFlash('success', 'Pesan dan pengaturan modal berhasil disimpan.');
                break;
            case 'override':
                $mode = (string)($_POST['mode'] ?? '');
                storeSetOverride($pdo, $mode, (string)($_POST['duration'] ?? 'indef'), (string)($_POST['note'] ?? ''));
                shopStoreInfoNotify($pdo, $mode === 'closed' ? 'Toko ditutup sementara' : ($mode === 'open' ? 'Toko dibuka sementara' : 'Toko kembali mengikuti jadwal'), $mode === 'closed' ? 'Djakarta Parfum sedang ditutup sementara. Pesanan baru belum dapat diterima.' : ($mode === 'open' ? 'Djakarta Parfum dibuka sementara di luar jadwal biasa.' : 'Djakarta Parfum kembali beroperasi sesuai jadwal biasa.'));
                adminFlash('success', $mode === '' ? 'Override dihentikan. Toko kembali mengikuti jadwal.' : ($mode === 'closed' ? 'Toko ditutup sementara.' : 'Toko dibuka sementara.'));
                break;
            default:
                throw new RuntimeException('Aksi tidak dikenal.');
        }
    } catch (Throwable $ex) {
        if (!($ex instanceof RuntimeException)) error_log('Operasional toko: ' . $ex->getMessage());
        adminFlash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Perubahan gagal disimpan karena gangguan sistem. Silakan coba lagi.');
        if ($action !== 'delete_special' && $action !== 'override') $_SESSION['ops_old'] = [$action => $_POST];
    }
    adminRedirect('operasional.php');
}

$now      = storeNow();
$status   = storeStatus($pdo);
$weekly   = storeLoadWeekly($pdo);
$breakfastWeekly = storeLoadBreakfastWeekly($pdo);
$settings = storeSettings($pdo);
$special  = storeListSpecialDays($pdo, $now);
$csrf     = adminCsrfToken();
$meta     = storeStateMeta($status['state']);
$ovInfo   = $status['override'];

/** Nilai teks: isian lama (bila gagal simpan) > tersimpan. */
$txt = fn(string $k): string => (string)($old['save_texts'][$k] ?? $settings[$k]);
$chk = fn(string $k): bool => isset($old['save_texts']) ? !empty($old['save_texts'][$k]) : ($settings[$k] === '1');
$oldSp = $old['add_special'] ?? [];
$oldBreakfast = $old['save_breakfast'] ?? [];

$sourceText = [
    'override' => 'Override manual (mengalahkan jadwal dan tanggal khusus)',
    'special'  => 'Tanggal khusus (mengalahkan jadwal mingguan)',
    'weekly'   => 'Jadwal mingguan',
    'none'     => 'Jadwal belum diatur',
][$status['source']] ?? 'Jadwal mingguan';

function opsDateRange(array $r): string
{
    $a = new DateTimeImmutable($r['date_from'], storeTz());
    $b = new DateTimeImmutable($r['date_to'], storeTz());
    return $r['date_from'] === $r['date_to'] ? storeDateLabel($a) : storeDateLabel($a, false) . ' – ' . storeDateLabel($b, false);
}
function opsSpecialKind(array $r): string
{
    if ((int)$r['is_open'] !== 1) return 'Libur (tutup)';
    $o = storeParseTime($r['open_time'] ?? null); $c = storeParseTime($r['close_time'] ?? null);
    return 'Jam khusus ' . ($o !== null && $c !== null ? storeFmtTime($o) . '–' . storeFmtTime($c) : '');
}
?>
<div class="breadcrumb">Dashboard / Pengaturan / Operasional Toko</div>
<div class="page-heading">
    <div><strong>Operasional Toko</strong><p>Atur jam buka, libur, dan pesan yang dilihat pelanggan. Perubahan langsung dipakai di halaman pelanggan, tanpa mengubah kode. Zona waktu: Asia/Jakarta (WIB).</p></div>
    <div class="heading-actions">
        <form method="post" data-confirm="Terapkan jadwal standar? Ini akan mengganti jadwal mingguan toko dan sarapan yang tersimpan saat ini." data-confirm-title="Terapkan Jadwal Standar" data-confirm-ok="Terapkan" data-confirm-danger="1">
            <input type="hidden" name="csrf" value="<?=e(adminCsrfToken())?>"><input type="hidden" name="action" value="apply_defaults">
            <button class="btn btn-ghost" type="submit"><?=adminIcon('refresh')?>Terapkan Jadwal Standar</button>
        </form>
        <a class="btn btn-ghost" href="../index.php" target="_blank" rel="noopener"><?=adminIcon('eye')?>Lihat sisi pelanggan</a>
    </div>
</div>

<?php if (!$weekly): ?>
<div class="ops-banner warn" role="status"><strong>Jadwal belum disimpan.</strong> Selama belum diatur, pelanggan melihat "Jam operasional belum tersedia" dan toko tidak dianggap buka. Isian pada tabel jadwal di bawah hanyalah usulan — klik <em>Simpan Jadwal</em> untuk menerapkannya.</div>
<?php endif; ?>

<section class="panel ops-panel">
    <div class="ops-now" data-state="<?=e($status['state'])?>">
        <div class="ops-now-main">
            <span class="ops-state-pill" data-state="<?=e($status['state'])?>"><span class="ops-dot"></span><?=e($meta['badge'])?></span>
            <h3><?=e($status['title'])?></h3>
            <p><?=e($status['message'])?></p>
            <ul class="ops-facts">
                <li><span>Sekarang</span><strong><?=e($status['date_label'])?> · <?=e($status['time_label'])?></strong></li>
                <li><span>Jam hari ini</span><strong><?=e($status['hours_text'] ?? '—')?></strong></li>
                <?php if (isset($status['breakfast'])): ?><li><span>Menu sarapan</span><strong><?=e($status['breakfast']['hours_text'])?><?=!empty($status['breakfast']['is_available']) ? ' · Tersedia sekarang' : ''?></strong></li><?php endif; ?>
                <li><span>Sumber status</span><strong><?=e($sourceText)?></strong></li>
                <?php if (!empty($status['next_open_label']) && $status['state'] !== 'open'): ?><li><span>Buka kembali</span><strong><?=e($status['next_open_label'])?></strong></li><?php endif; ?>
            </ul>
        </div>
    </div>

    <?php if ($ovInfo['active']): ?>
        <div class="ops-banner <?=$ovInfo['mode'] === 'closed' ? 'danger' : 'ok'?>" role="status">
            <div><strong>Override manual aktif: <?=$ovInfo['mode'] === 'closed' ? 'DITUTUP sementara' : 'DIBUKA sementara'?>.</strong>
            <?=$ovInfo['indefinite'] ? 'Berlaku sampai Anda menghentikannya.' : 'Berlaku hingga ' . e($ovInfo['until_label']) . ', lalu otomatis kembali ke jadwal.'?>
            <?php if ($ovInfo['note'] !== ''): ?><br>Catatan untuk pelanggan: <?=e($ovInfo['note'])?><?php endif; ?></div>
            <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="override"><input type="hidden" name="mode" value="">
                <button class="btn btn-primary btn-sm" type="submit"><?=adminIcon('refresh')?>Kembali ke jadwal</button></form>
        </div>
    <?php endif; ?>

    <form method="post" class="ops-override" id="overrideForm" data-confirm="Ubah status toko secara manual?" data-confirm-title="Override Status Toko" data-confirm-ok="Terapkan">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="override"><input type="hidden" name="mode" id="ov_mode" value="">
        <div class="panel-title-wrap"><div><div class="panel-title">Buka / Tutup Manual</div><div class="panel-sub">Untuk keadaan mendadak. Pilih masa berlaku agar toko kembali mengikuti jadwal secara otomatis.</div></div></div>
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="ov_duration">Masa berlaku</label>
                <select class="form-select" id="ov_duration" name="duration">
                    <option value="1h">1 jam</option><option value="3h">3 jam</option><option value="today" selected>Sampai pergantian hari (00.00 WIB)</option><option value="indef">Sampai saya hentikan manual</option>
                </select></div>
            <div class="form-group"><label class="form-label" for="ov_note">Catatan untuk pelanggan (opsional)</label>
                <input class="form-input" id="ov_note" name="note" maxlength="200" placeholder="Contoh: Tutup sebentar karena listrik padam"></div>
        </div>
        <div class="form-actions ops-actions">
            <button class="btn btn-danger-solid" type="button" data-ov-mode="closed">Tutup Sementara</button>
            <button class="btn btn-primary" type="button" data-ov-mode="open">Buka Sementara</button>
        </div>
    </form>
</section>

<section class="panel ops-panel">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('clock')?></span><div><div class="panel-title">Jadwal Mingguan</div><div class="panel-sub">Jam buka tiap hari. Hari yang dimatikan dianggap tutup sepanjang hari. Jam tutup harus setelah jam buka (tidak melewati tengah malam).</div></div></div></div>
    <form method="post" id="weeklyForm">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_weekly">
        <div class="table-scroll"><table class="table-modern ops-week"><thead><tr><th>Hari</th><th>Status</th><th>Jam buka</th><th>Jam tutup</th></tr></thead><tbody>
        <?php foreach (storeDayNames() as $dow => $name):
            if (isset($old['save_weekly'])) {
                $isOpen = !empty($old['save_weekly']['open'][$dow]);
                $from = (string)($old['save_weekly']['from'][$dow] ?? ''); $to = (string)($old['save_weekly']['to'][$dow] ?? '');
            } elseif (isset($weekly[$dow])) {
                $isOpen = (int)$weekly[$dow]['is_open'] === 1;
                $from = storeFmtTimeInput(storeParseTime($weekly[$dow]['open_time'] ?? null)); $to = storeFmtTimeInput(storeParseTime($weekly[$dow]['close_time'] ?? null));
            } else {
                $preset = storeDefaultWeeklySchedule()[$dow];
                $isOpen = (int)$preset['is_open'] === 1;
                $from = storeFmtTimeInput(storeParseTime($preset['open_time']));
                $to = storeFmtTimeInput(storeParseTime($preset['close_time']));
            }
            if ($from === '') $from = '08:00';
            if ($to === '') $to = ($dow === 6) ? '23:00' : '22:00';
            $isToday = $dow === (int)$now->format('N');
        ?>
            <tr class="<?=$isToday ? 'is-today' : ''?>" data-day-row="general">
                <td><strong><?=e($name)?></strong><?php if ($isToday): ?> <span class="tag-pill">Hari ini</span><?php endif; ?></td>
                <td><label class="ops-switch"><input type="checkbox" name="open[<?=$dow?>]" value="1" <?=$isOpen ? 'checked' : ''?> data-day-toggle aria-label="<?=e($name)?> buka"><span class="ops-track" aria-hidden="true"></span><span class="ops-switch-text"><?=$isOpen ? 'Buka' : 'Tutup'?></span></label></td>
                <td><input class="form-input ops-time" type="time" name="from[<?=$dow?>]" value="<?=e($from)?>" aria-label="Jam buka <?=e($name)?>" <?=$isOpen ? '' : 'readonly'?>></td>
                <td><input class="form-input ops-time" type="time" name="to[<?=$dow?>]" value="<?=e($to)?>" aria-label="Jam tutup <?=e($name)?>" <?=$isOpen ? '' : 'readonly'?>></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <div class="form-actions"><button type="button" class="btn btn-ghost" id="copyMonday">Samakan semua hari dengan Senin</button><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Jadwal</button></div>
    </form>
</section>

<section class="panel ops-panel">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('cup')?></span><div><div class="panel-title">Jadwal Menu Sarapan</div><div class="panel-sub">Atur ketersediaan sarapan secara terpisah dari jam buka toko. Jadwal standar: Selasa–Jumat dan Minggu, 08.00–11.00 WIB; Senin dan Sabtu tidak tersedia.</div></div></div></div>
    <form method="post" id="breakfastForm">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_breakfast">
        <div class="table-scroll"><table class="table-modern ops-week"><thead><tr><th>Hari</th><th>Ketersediaan</th><th>Mulai sarapan</th><th>Akhir sarapan</th></tr></thead><tbody>
        <?php foreach (storeDayNames() as $dow => $name):
            if (isset($old['save_breakfast'])) {
                $isAvailable = !empty($oldBreakfast['available'][$dow]);
                $from = (string)($oldBreakfast['from'][$dow] ?? ''); $to = (string)($oldBreakfast['to'][$dow] ?? '');
            } elseif (isset($breakfastWeekly[$dow])) {
                $isAvailable = (int)$breakfastWeekly[$dow]['is_available'] === 1;
                $from = storeFmtTimeInput(storeParseTime($breakfastWeekly[$dow]['open_time'] ?? null));
                $to = storeFmtTimeInput(storeParseTime($breakfastWeekly[$dow]['close_time'] ?? null));
            } else {
                $preset = storeDefaultBreakfastSchedule()[$dow];
                $isAvailable = (int)$preset['is_available'] === 1;
                $from = storeFmtTimeInput(storeParseTime($preset['open_time'])); $to = storeFmtTimeInput(storeParseTime($preset['close_time']));
            }
            if ($from === '') $from = '08:00';
            if ($to === '') $to = '11:00';
            $isToday = $dow === (int)$now->format('N');
        ?>
            <tr class="<?=$isToday ? 'is-today' : ''?>" data-day-row="breakfast">
                <td><strong><?=e($name)?></strong><?php if ($isToday): ?> <span class="tag-pill">Hari ini</span><?php endif; ?></td>
                <td><label class="ops-switch"><input type="checkbox" name="available[<?=$dow?>]" value="1" <?=$isAvailable ? 'checked' : ''?> data-day-toggle aria-label="Menu sarapan tersedia hari <?=e($name)?>"><span class="ops-track" aria-hidden="true"></span><span class="ops-switch-text"><?=$isAvailable ? 'Tersedia' : 'Tidak tersedia'?></span></label></td>
                <td><input class="form-input ops-time" type="time" name="from[<?=$dow?>]" value="<?=e($from)?>" aria-label="Jam mulai sarapan <?=e($name)?>" <?=$isAvailable ? '' : 'readonly'?>></td>
                <td><input class="form-input ops-time" type="time" name="to[<?=$dow?>]" value="<?=e($to)?>" aria-label="Jam akhir sarapan <?=e($name)?>" <?=$isAvailable ? '' : 'readonly'?>></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Jadwal Sarapan</button></div>
    </form>
</section>

<section class="panel ops-panel">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('calendar')?></span><div><div class="panel-title">Libur &amp; Jam Khusus</div><div class="panel-sub">Mengalahkan jadwal mingguan pada tanggal terkait, tanpa mengubah jadwal harian. Bila tumpang tindih, rentang yang lebih pendek yang dipakai.</div></div></div></div>
    <form method="post" id="specialForm">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="add_special">
        <?php $spOpen = !empty($oldSp['open']); ?>
        <div class="form-group-grid ops-grid-3">
            <div class="form-group"><label class="form-label" for="sp_from">Tanggal mulai</label><input class="form-input" id="sp_from" type="date" name="from" required value="<?=e($oldSp['from'] ?? '')?>"></div>
            <div class="form-group"><label class="form-label" for="sp_to">Tanggal selesai <small class="muted">(kosongkan bila 1 hari)</small></label><input class="form-input" id="sp_to" type="date" name="to" value="<?=e($oldSp['to'] ?? '')?>"></div>
            <div class="form-group"><label class="form-label" for="sp_open">Status pada tanggal ini</label><select class="form-select" id="sp_open" name="open"><option value="0" <?=$spOpen ? '' : 'selected'?>>Tutup (libur)</option><option value="1" <?=$spOpen ? 'selected' : ''?>>Buka dengan jam khusus</option></select></div>
            <div class="form-group" data-sp-times <?=$spOpen ? '' : 'hidden'?>><label class="form-label" for="sp_ft">Jam buka khusus</label><input class="form-input" id="sp_ft" type="time" name="from_time" value="<?=e($oldSp['from_time'] ?? '10:00')?>"></div>
            <div class="form-group" data-sp-times <?=$spOpen ? '' : 'hidden'?>><label class="form-label" for="sp_tt">Jam tutup khusus</label><input class="form-input" id="sp_tt" type="time" name="to_time" value="<?=e($oldSp['to_time'] ?? '15:00')?>"></div>
            <div class="form-group full"><label class="form-label" for="sp_title">Nama / alasan</label><input class="form-input" id="sp_title" name="title" maxlength="120" required placeholder="Contoh: Libur Hari Raya" value="<?=e($oldSp['title'] ?? '')?>"></div>
            <div class="form-group full"><label class="form-label" for="sp_msg">Pesan untuk pelanggan <small class="muted">(opsional, maks. 500 karakter)</small></label><textarea class="form-input" id="sp_msg" name="message" rows="2" maxlength="500" placeholder="Contoh: Kami libur dan kembali beroperasi sesuai jadwal setelahnya."><?=e($oldSp['message'] ?? '')?></textarea></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('plus')?>Tambah Tanggal Khusus</button></div>
    </form>

    <div class="table-scroll ops-list"><table class="table-modern"><thead><tr><th>Tanggal</th><th>Jenis</th><th>Nama &amp; pesan</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($special['upcoming']): foreach ($special['upcoming'] as $r): ?>
        <tr><td><strong><?=e(opsDateRange($r))?></strong></td><td><span class="tag-pill"><?=e(opsSpecialKind($r))?></span></td>
            <td><strong><?=e($r['title'])?></strong><?php if ($r['message'] !== ''): ?><br><small class="muted"><?=e($r['message'])?></small><?php endif; ?></td>
            <td><div class="row-actions"><form method="post" data-confirm="Hapus &quot;<?=e($r['title'])?>&quot; (<?=e(opsDateRange($r))?>)? Jadwal mingguan berlaku kembali pada tanggal itu." data-confirm-title="Hapus Tanggal Khusus" data-confirm-ok="Hapus" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete_special"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="icon-action danger" type="submit" title="Hapus" aria-label="Hapus <?=e($r['title'])?>"><?=adminIcon('trash')?></button></form></div></td></tr>
    <?php endforeach; else: ?><tr><td colspan="4"><div class="empty-state"><strong>Belum ada libur atau jam khusus yang akan datang.</strong>Tambahkan lewat formulir di atas.</div></td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($special['past']): ?>
    <details class="ops-past"><summary>Riwayat tanggal khusus yang sudah lewat (<?=count($special['past'])?>)</summary>
        <div class="table-scroll"><table class="table-modern"><tbody>
        <?php foreach ($special['past'] as $r): ?><tr><td><?=e(opsDateRange($r))?></td><td><?=e(opsSpecialKind($r))?></td><td><?=e($r['title'])?></td></tr><?php endforeach; ?>
        </tbody></table></div></details>
    <?php endif; ?>
</section>

<section class="panel ops-panel">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('edit')?></span><div><div class="panel-title">Pesan &amp; Pengumuman Pelanggan</div><div class="panel-sub">Teks pada modal informasi. Hanya teks biasa; tampilan dibuat otomatis dan aman. Kosongkan judul/pesan untuk memakai teks bawaan.</div></div></div></div>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_texts">
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="t_ot">Judul saat toko buka</label><input class="form-input" id="t_ot" name="open_title" maxlength="120" value="<?=e($txt('open_title'))?>"></div>
            <div class="form-group"><label class="form-label" for="t_ct">Judul saat toko tutup</label><input class="form-input" id="t_ct" name="closed_title" maxlength="120" value="<?=e($txt('closed_title'))?>"></div>
            <div class="form-group"><label class="form-label" for="t_ob">Pesan saat toko buka</label><textarea class="form-input" id="t_ob" name="open_body" rows="3" maxlength="500"><?=e($txt('open_body'))?></textarea></div>
            <div class="form-group"><label class="form-label" for="t_cb">Pesan saat toko tutup</label><textarea class="form-input" id="t_cb" name="closed_body" rows="3" maxlength="500"><?=e($txt('closed_body'))?></textarea></div>
        </div>
        <div class="ops-announce">
            <label class="ops-check"><input type="checkbox" name="announce_on" value="1" <?=$chk('announce_on') ? 'checked' : ''?>><span><strong>Tampilkan pengumuman khusus</strong><small>Mis. libur, perubahan jam operasional, atau pemberitahuan lain.</small></span></label>
            <div class="form-group-grid">
                <div class="form-group full"><label class="form-label" for="t_at">Teks pengumuman</label><textarea class="form-input" id="t_at" name="announce_text" rows="2" maxlength="500" placeholder="Contoh: Tanggal 25 Desember toko tutup. Selamat merayakan!"><?=e($txt('announce_text'))?></textarea></div>
                <div class="form-group"><label class="form-label" for="t_au">Tampil sampai tanggal <small class="muted">(opsional)</small></label><input class="form-input" id="t_au" type="date" name="announce_until" value="<?=e($txt('announce_until'))?>"></div>
            </div>
        </div>
        <div class="ops-switches">
            <label class="ops-check"><input type="checkbox" name="modal_enabled" value="1" <?=$chk('modal_enabled') ? 'checked' : ''?>><span><strong>Tampilkan modal otomatis di beranda</strong><small>Muncul satu kali per sesi kunjungan. Indikator status di navbar tetap tampil.</small></span></label>
            <label class="ops-check"><input type="checkbox" name="block_orders" value="1" <?=$chk('block_orders') ? 'checked' : ''?>><span><strong>Tolak pesanan baru saat toko tutup</strong><small>Bila aktif, checkout ditolak di sisi server ketika status bukan "Buka" (termasuk bila jadwal belum diatur). Bawaan: aktif.</small></span></label>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Perubahan</button></div>
    </form>
</section>

<script>
(function () {
  var rows = document.querySelectorAll('[data-day-row="general"]');
  var breakfastRows = document.querySelectorAll('[data-day-row="breakfast"]');
  function sync(row, labelOn, labelOff) {
    var cb = row.querySelector('[data-day-toggle]'), t = row.querySelectorAll('.ops-time');
    t.forEach(function (i) { i.readOnly = !cb.checked; });
    row.classList.toggle('is-off', !cb.checked);
    var tx = row.querySelector('.ops-switch-text'); if (tx) tx.textContent = cb.checked ? labelOn : labelOff;
  }
  rows.forEach(function (r) { sync(r, 'Buka', 'Tutup'); r.querySelector('[data-day-toggle]').addEventListener('change', function () { sync(r, 'Buka', 'Tutup'); }); });
  breakfastRows.forEach(function (r) { sync(r, 'Tersedia', 'Tidak tersedia'); r.querySelector('[data-day-toggle]').addEventListener('change', function () { sync(r, 'Tersedia', 'Tidak tersedia'); }); });
  var copy = document.getElementById('copyMonday');
  if (copy) copy.addEventListener('click', function () {
    var first = rows[0]; if (!first) return;
    var on = first.querySelector('[data-day-toggle]').checked, ti = first.querySelectorAll('.ops-time');
    rows.forEach(function (r, i) { if (!i) return; r.querySelector('[data-day-toggle]').checked = on; var t = r.querySelectorAll('.ops-time'); t[0].value = ti[0].value; t[1].value = ti[1].value; sync(r, 'Buka', 'Tutup'); });
  });
  /* Tombol override: isi mode lewat input tersembunyi lalu requestSubmit() agar dialog konfirmasi admin tetap muncul
     (konfirmasi memakai form.submit() yang membuang nilai tombol yang diklik). */
  var ovf = document.getElementById('overrideForm');
  if (ovf) ovf.querySelectorAll('[data-ov-mode]').forEach(function (b) {
    b.addEventListener('click', function () {
      var m = b.getAttribute('data-ov-mode'), dur = ovf.querySelector('[name=duration]');
      ovf.querySelector('#ov_mode').value = m;
      var until = dur.options[dur.selectedIndex].text;
      ovf.dataset.confirm = (m === 'closed' ? 'Tutup toko sementara? Pelanggan akan melihat toko TUTUP' : 'Buka toko sementara? Pelanggan akan melihat toko BUKA')
        + ' (' + until.toLowerCase() + '), walaupun jadwal berkata lain.';
      ovf.dataset.confirmDanger = m === 'closed' ? '1' : '';
      ovf.requestSubmit();
    });
  });
  var sel = document.getElementById('sp_open');
  function spSync() { document.querySelectorAll('[data-sp-times]').forEach(function (el) { el.hidden = sel.value !== '1'; }); }
  if (sel) { sel.addEventListener('change', spSync); spSync(); }
})();
</script>
<?php require __DIR__ . '/_footer.php'; ?>
