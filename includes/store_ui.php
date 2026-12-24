<?php
/**
 * TAMPILAN STATUS OPERASIONAL (sisi pelanggan)
 * -------------------------------------------
 * Hanya merender data dari storeStatus() (includes/store_hours.php). Tidak ada jadwal yang ditulis di sini.
 * Dipakai oleh includes/navbar.php (render awal) dan store_status.php (HTML segar untuk polling),
 * sehingga hanya ada SATU renderer — modal tidak mungkin berbeda antara muat awal dan pembaruan otomatis.
 * Semua teks dari admin di-escape (storeH) — aman dari XSS.
 */

if (!function_exists('storeH')) {
    function storeH($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/** Ikon & label per status. */
function storeStateMeta(string $state): array
{
    $m = [
        'open'         => ['icon' => 'bi-shop',              'badge' => 'Buka',             'pill' => 'Buka'],
        'closed'       => ['icon' => 'bi-moon-stars-fill',   'badge' => 'Tutup',            'pill' => 'Tutup'],
        'holiday'      => ['icon' => 'bi-calendar-x-fill',   'badge' => 'Libur',            'pill' => 'Libur'],
        'unconfigured' => ['icon' => 'bi-clock-history',     'badge' => 'Jam belum diatur', 'pill' => 'Jam belum diatur'],
    ];
    return $m[$state] ?? $m['unconfigured'];
}

/** Teks tooltip pill, mis. "Toko buka · 08.00–21.00 WIB". */
function storePillTitle(array $s): string
{
    switch ($s['state']) {
        case 'open':
            return 'Toko buka' . (!empty($s['hours_text']) ? ' · ' . $s['hours_text'] : '');
        case 'closed':
            return 'Toko tutup' . (!empty($s['next_open_label']) ? ' · buka ' . $s['next_open_label'] : '');
        case 'holiday':
            return 'Toko libur' . (!empty($s['next_open_label']) ? ' · buka ' . $s['next_open_label'] : '');
        default:
            return 'Jam operasional belum tersedia';
    }
}

/** Tombol status ringkas (navbar). Klik membuka modal informasi. */
function storePillHtml(array $s, string $extraClass = ''): string
{
    $meta = storeStateMeta($s['state']);
    return '<button type="button" class="hc-store-pill ' . storeH($extraClass) . '" data-state="' . storeH($s['state']) . '"'
        . ' aria-haspopup="dialog" aria-controls="storeModal"'
        . ' aria-label="Status toko: ' . storeH($meta['pill']) . '. Buka informasi operasional."'
        . ' title="' . storeH(storePillTitle($s)) . '">'
        . '<span class="hc-store-dot" aria-hidden="true"></span>'
        . '<span class="hc-store-pill-text">' . storeH($meta['pill']) . '</span></button>';
}

/**
 * Isi modal (tanpa pembungkus .modal). $base = awalan path ke root aplikasi ('' atau '../').
 */
function storeModalBodyHtml(array $s, string $base = ''): string
{
    $meta = storeStateMeta($s['state']);
    $state = $s['state'];
    $isOpen = $state === 'open';
    $ov = $s['override'] ?? ['active' => false];

    // --- baris informasi ---
    $rows = [['bi-calendar3', 'Hari ini', $s['date_label'], '']];
    if (!empty($s['hours_text'])) {
        $extra = '';
        if (!empty($s['closes_label'])) $extra = $s['closes_label'];
        if (!empty($s['hours_note'])) $extra = trim($extra . ($extra !== '' ? ' · ' : '') . $s['hours_note']);
        $rows[] = ['bi-clock', 'Jam operasional', $s['hours_text'], $extra];
    } elseif ($state === 'holiday') {
        $rows[] = ['bi-clock', 'Jam operasional', 'Libur khusus', ''];
    } elseif ($state === 'closed') {
        $rows[] = ['bi-clock', 'Jam operasional', ($s['source'] ?? '') === 'override' ? 'Ditutup sementara' : 'Tutup hari ini', ''];
    } elseif ($isOpen) {
        $rows[] = ['bi-clock', 'Jam operasional', 'Buka sementara (di luar jadwal biasa)', ''];
    }
    if (!empty($s['breakfast'])) {
        $b = $s['breakfast'];
        $rows[] = ['bi-cup-hot', 'Menu sarapan', (string)($b['hours_text'] ?? 'Tidak tersedia hari ini'), !empty($b['is_available']) ? 'Tersedia sekarang' : (string)($b['message'] ?? '')];
    }
    if (!empty($ov['active']) && !empty($ov['until_label'])) {
        $rows[] = ['bi-hourglass-split', 'Berlaku hingga', $ov['until_label'], ''];
    }
    if ($state === 'closed' || $state === 'holiday') {
        $rows[] = ['bi-arrow-repeat', 'Buka kembali', !empty($s['next_open_label']) ? $s['next_open_label'] : 'Akan diumumkan', ''];
    }

    ob_start();
    ?>
    <div class="hc-sm-hero" data-state="<?= storeH($state) ?>">
        <span class="hc-sm-icon" aria-hidden="true"><i class="bi <?= storeH($meta['icon']) ?>"></i></span>
        <span class="hc-sm-badge"><?= storeH($meta['badge']) ?></span>
        <h2 class="hc-sm-title" id="storeModalTitle"><?= storeH($s['title']) ?></h2>
        <p class="hc-sm-msg" id="storeModalDesc"><?= nl2br(storeH($s['message'])) ?></p>
    </div>

    <dl class="hc-sm-info">
        <?php foreach ($rows as [$icon, $label, $value, $extra]): ?>
            <div class="hc-sm-row">
                <dt><i class="bi <?= storeH($icon) ?>" aria-hidden="true"></i><?= storeH($label) ?></dt>
                <dd><?= storeH($value) ?><?php if ($extra !== ''): ?><small><?= storeH($extra) ?></small><?php endif; ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <?php if (!empty($s['announcement'])): ?>
        <div class="hc-sm-announce" role="note">
            <i class="bi bi-megaphone-fill" aria-hidden="true"></i>
            <div><strong>Pengumuman</strong><p><?= nl2br(storeH($s['announcement'])) ?></p></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($s['week'])): ?>
        <details class="hc-sm-week">
            <summary>Lihat jadwal mingguan</summary>
            <ul>
                <?php foreach ($s['week'] as $d): ?>
                    <li class="<?= $d['today'] ? 'is-today' : '' ?> <?= $d['open'] ? '' : 'is-off' ?>">
                        <span><?= storeH($d['day']) ?><?= $d['today'] ? ' <em>(hari ini)</em>' : '' ?></span>
                        <span class="hc-sm-week-times"><span><?= storeH($d['text']) ?></span><?php if (isset($d['breakfast_text'])): ?><small>Sarapan: <?= storeH($d['breakfast_text']) ?></small><?php endif; ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <div class="hc-sm-actions">
        <?php if ($isOpen): ?>
            <a class="hc-sm-btn primary" href="<?= storeH($base) ?>katalog.php">Mulai belanja <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <button type="button" class="hc-sm-btn ghost" data-bs-dismiss="modal">Tutup</button>
        <?php else: ?>
            <button type="button" class="hc-sm-btn primary" data-bs-dismiss="modal">Mengerti</button>
            <a class="hc-sm-btn ghost" href="<?= storeH($base) ?>katalog.php">Lihat katalog</a>
        <?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}
