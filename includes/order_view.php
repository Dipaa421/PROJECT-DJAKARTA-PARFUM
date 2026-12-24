<?php
/** Tampilan status pesanan untuk pelanggan & admin: label ramah, alur per jenis pesanan, label pembayaran. */

/** Label status pesanan sesuai jenis (pickup / delivery). Nilai internal di database tidak berubah. */
function dpOrderStatusLabel(string $status, string $tipe = 'delivery'): string
{
    $pickup = $tipe === 'pickup';
    return match ($status) {
        'Menunggu', 'Menunggu Konfirmasi' => 'Menunggu Konfirmasi',
        'Dikonfirmasi' => 'Pesanan Dikonfirmasi',
        'Diproses' => 'Sedang Disiapkan',
        'Siap Diantar' => $pickup ? 'Siap Diambil' : 'Siap Dikirim',
        'Dikirim' => 'Sedang Dikirim',
        'Selesai' => $pickup ? 'Sudah Diambil — Pesanan Selesai' : 'Diterima Pelanggan — Pesanan Selesai',
        'Dibatalkan' => 'Dibatalkan',
        'Gagal Diproses' => 'Gagal Diproses',
        default => $status,
    };
}
/** Keterangan singkat per status (untuk timeline). */
function dpOrderStatusNote(string $status, string $tipe = 'delivery'): string
{
    $pickup = $tipe === 'pickup';
    return match ($status) {
        'Menunggu' => 'Pesanan diterima dan menunggu konfirmasi toko.',
        'Dikonfirmasi' => 'Toko mengonfirmasi pesanan Anda.',
        'Diproses' => 'Pesanan sedang disiapkan oleh tim Djakarta Parfum.',
        'Siap Diantar' => $pickup ? 'Pesanan siap diambil di toko. Bawa kode pesanan Anda.' : 'Pesanan sudah dikemas dan siap dikirim.',
        'Dikirim' => 'Pesanan dalam pengiriman ke alamat Anda.',
        'Selesai' => $pickup ? 'Pesanan sudah diambil pelanggan.' : 'Pesanan sudah diterima pelanggan.',
        'Dibatalkan' => 'Pesanan dibatalkan.',
        'Gagal Diproses' => 'Pesanan tidak dapat diproses.',
        default => '',
    };
}
/** Urutan langkah timeline untuk jenis pesanan. */
function dpOrderSteps(string $tipe = 'delivery'): array
{
    return $tipe === 'pickup'
        ? ['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Selesai']
        : ['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai'];
}
function dpPayStatusLabel(?string $status, ?string $metode = 'COD'): string
{
    return match ((string)$status) {
        'Lunas' => 'Lunas (pembayaran sudah diterima)',
        'Gagal' => 'Dibatalkan / Gagal',
        'Menunggu', '' => 'Belum Dibayar',
        default => (string)$status,
    };
}
function dpPayMethodLabel(?string $metode, ?string $channel = null): string
{
    return ($metode === 'COD' || $metode === null || $metode === '') ? 'COD / Bayar di Tempat' : (($channel ?: $metode));
}
/** Riwayat status pesanan (lama -> baru), dengan waktu & keterangan. */
function dpOrderHistory(PDO $pdo, int $orderId): array
{
    $q = $pdo->prepare('SELECT status_lama, status_baru, oleh, catatan, created_at FROM order_status_history WHERE order_id = ? ORDER BY id ASC');
    $q->execute([$orderId]);
    return $q->fetchAll();
}
/** Pembayaran terbaru pesanan (tidak void). */
function dpOrderPayment(PDO $pdo, int $orderId): array
{
    $q = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1');
    $q->execute([$orderId]);
    return $q->fetch() ?: [];
}
/** Timeline visual (HTML). $hist = hasil dpOrderHistory. */
function dpOrderTimelineHtml(array $order, array $hist): string
{
    $tipe = (string)($order['tipe_pesanan'] ?: 'delivery');
    $cur = (string)$order['status']; if ($cur === 'Menunggu Konfirmasi') $cur = 'Menunggu';
    $steps = dpOrderSteps($tipe);
    $at = []; $note = [];
    foreach ($hist as $h) { $at[$h['status_baru']] = $h['created_at']; $note[$h['status_baru']] = $h['catatan']; }
    $void = in_array($cur, ['Dibatalkan', 'Gagal Diproses'], true);
    $curIdx = array_search($cur, $steps, true);
    $h = '<ol class="trk">';
    foreach ($steps as $i => $s) {
        $done = isset($at[$s]); $isNow = ($s === $cur);
        if ($void && !$done) continue;                       // pesanan batal: tampilkan hanya tahap yang pernah dilalui
        $cls = $isNow ? 'now' : ($done ? 'done' : 'todo');
        $h .= '<li class="' . $cls . '"><span class="dot"></span><div><b>' . e(dpOrderStatusLabel($s, $tipe)) . '</b>';
        $h .= $done ? '<time>' . e(date('d M Y, H:i', strtotime($at[$s]))) . ' WIB</time>' : '<time>Belum</time>';
        $n = trim((string)($note[$s] ?? '')) ?: ($done ? dpOrderStatusNote($s, $tipe) : '');
        if ($n !== '') $h .= '<small>' . e($n) . '</small>';
        $h .= '</div></li>';
    }
    if ($void) {
        $h .= '<li class="now void"><span class="dot"></span><div><b>' . e(dpOrderStatusLabel($cur, $tipe)) . '</b>'
            . (isset($at[$cur]) ? '<time>' . e(date('d M Y, H:i', strtotime($at[$cur]))) . ' WIB</time>' : '')
            . '<small>' . e(trim((string)($order['cancel_reason'] ?? '')) ?: dpOrderStatusNote($cur, $tipe)) . '</small></div></li>';
    }
    return $h . '</ol>';
}
function dpOrderTimelineCss(): string
{
    return '<style>.trk{list-style:none;margin:0;padding:0}.trk li{position:relative;display:flex;gap:12px;padding:0 0 18px 0}.trk li:not(:last-child)::before{content:"";position:absolute;left:8px;top:18px;bottom:0;width:2px;background:#e2d9c9}.trk .dot{width:18px;height:18px;border-radius:50%;border:2px solid #cdbfa3;background:#fff;flex:none;margin-top:2px;position:relative;z-index:1}.trk .done .dot{background:#11100F;border-color:#11100F}.trk .done:not(:last-child)::before{background:#11100F}.trk .now .dot{background:#C9A66B;border-color:#C9A66B;box-shadow:0 0 0 4px rgba(201,166,107,.3)}.trk .todo{opacity:.55}.trk .void .dot{background:#B3261E;border-color:#B3261E;box-shadow:none}.trk b{display:block}.trk time{display:block;font-size:12.5px;color:#6F665A}.trk small{display:block;font-size:13px;color:#4a4238}</style>';
}

/** Item pesanan beserta gambar produk. */
function dpOrderItems(PDO $pdo, int $orderId): array
{
    $q = $pdo->prepare('SELECT oi.*, p.gambar FROM order_items oi LEFT JOIN products p ON p.id = oi.id_produk WHERE oi.id_order = ? ORDER BY oi.id_item');
    $q->execute([$orderId]);
    return $q->fetchAll();
}

/**
 * Ringkasan pesanan lengkap (dipakai halaman "Pesanan Berhasil", detail pesanan, dan cetak).
 * Ini RINGKASAN PEMESANAN — bukan bukti pembayaran lunas.
 */
function dpOrderSummaryHtml(PDO $pdo, array $o, string $base = ''): string
{
    $tipe = (string)($o['tipe_pesanan'] ?: 'delivery');
    $items = dpOrderItems($pdo, (int)$o['id_order']);
    $pay = dpOrderPayment($pdo, (int)$o['id_order']);
    $store = dpStore($pdo);
    $units = array_sum(array_column($items, 'qty'));
    $disc = max(0.0, round((float)$o['subtotal_produk'] + (float)$o['ongkir'] - (float)$o['total_bayar'], 2));
    $h = '<div class="os">';
    $h .= '<div class="os-top"><div><small>Kode pesanan</small><div class="os-code">' . e($o['kode_pesanan']) . '</div><small>' . e(date('d M Y, H:i', strtotime($o['created_at']))) . ' WIB</small></div>'
        . '<div class="os-badges"><span class="dp-status warn">' . e(dpOrderStatusLabel((string)$o['status'], $tipe)) . '</span><span class="dp-status ' . (($pay['status'] ?? '') === 'Lunas' ? 'ok' : 'warn') . '">' . e(dpPayStatusLabel($pay['status'] ?? 'Menunggu')) . '</span></div></div>';
    $h .= '<div class="os-grid"><div><h4>Pelanggan</h4><p><b>' . e($o['nama_penerima']) . '</b><br>' . e($o['no_hp']) . (!empty($o['email_pemesan']) ? '<br>' . e($o['email_pemesan']) : '') . '</p></div>';
    if ($tipe === 'pickup') {
        $h .= '<div><h4>Ambil Sendiri (Pickup)</h4><p><b>' . e($store['nama']) . '</b><br>' . ($store['address'] !== '' ? nl2br(e($store['address'])) : '<i>Alamat toko belum diisi admin</i>')
            . '<br>' . e($store['jam']) . ($store['phone'] !== '' ? '<br>Telp. ' . e($store['phone']) : '') . '</p></div>';
    } else {
        $h .= '<div><h4>Dikirim ke Alamat</h4><p><b>' . e($o['nama_penerima']) . '</b> · ' . e($o['no_hp']) . '<br>' . e($o['alamat_pengiriman'])
            . (!empty($o['patokan']) ? '<br><small>Patokan: ' . e($o['patokan']) . '</small>' : '') . '</p></div>';
    }
    $h .= '</div>';
    $h .= '<table class="os-tbl"><thead><tr><th>Produk</th><th>Varian</th><th class="n">Jml</th><th class="n">Harga</th><th class="n">Subtotal</th></tr></thead><tbody>';
    foreach ($items as $it) {
        $nm = $it['nama_produk']; $var = (string)($it['varian_label'] ?? '');
        if ($var !== '' && str_ends_with($nm, ' — ' . $var)) $nm = substr($nm, 0, -strlen(' — ' . $var));
        $h .= '<tr><td><b>' . e($nm) . '</b>' . (!empty($it['brand_nama']) ? '<br><small>' . e($it['brand_nama']) . '</small>' : '') . '</td><td>' . e($var ?: '—') . (!empty($it['sku']) ? '<br><small>SKU ' . e($it['sku']) . '</small>' : '')
            . '</td><td class="n">' . (int)$it['qty'] . '</td><td class="n">' . e(formatRupiah($it['harga_satuan'])) . '</td><td class="n">' . e(formatRupiah($it['subtotal'])) . '</td></tr>';
    }
    $h .= '</tbody></table>';
    $konf = isset($o['ongkir_dikonfirmasi']) && (int)$o['ongkir_dikonfirmasi'] === 0 && $tipe !== 'pickup';
    $h .= '<dl class="os-sum"><dt>Jumlah produk</dt><dd>' . (int)$units . ' unit</dd><dt>Subtotal produk</dt><dd>' . e(formatRupiah($o['subtotal_produk'])) . '</dd>'
        . '<dt>Ongkos pengiriman</dt><dd>' . ($tipe === 'pickup' ? 'Gratis (pickup)' : ($konf ? 'Menunggu konfirmasi toko' : e(formatRupiah($o['ongkir'])))) . '</dd>'
        . '<dt>Diskon' . (!empty($o['voucher_code']) ? ' (' . e($o['voucher_code']) . ')' : '') . '</dt><dd>' . ($disc > 0 ? '−' . e(formatRupiah($disc)) : e(formatRupiah(0))) . '</dd>'
        . '<dt class="tot">TOTAL PEMBAYARAN</dt><dd class="tot">' . e(formatRupiah($o['total_bayar'])) . '</dd></dl>';
    if ($konf) $h .= '<p class="os-note">Total belum termasuk ongkos kirim. Toko akan mengonfirmasi ongkir; total akan diperbarui dan Anda diberi tahu.</p>';
    $h .= '<dl class="os-meta"><dt>Metode pembayaran</dt><dd>' . e(dpPayMethodLabel($pay['metode'] ?? 'COD', $pay['channel'] ?? null)) . '</dd>'
        . '<dt>Status pembayaran</dt><dd>' . e(dpPayStatusLabel($pay['status'] ?? 'Menunggu')) . '</dd>'
        . '<dt>Status pesanan</dt><dd>' . e(dpOrderStatusLabel((string)$o['status'], $tipe)) . '</dd>'
        . (!empty($o['catatan']) ? '<dt>Catatan</dt><dd>' . e($o['catatan']) . '</dd>' : '') . '</dl>';
    $h .= '<p class="os-foot">' . (($pay['status'] ?? '') === 'Lunas' ? 'Pembayaran telah diterima toko.' : 'Dokumen ini adalah <b>ringkasan pemesanan</b>, bukan bukti pembayaran lunas. Pembayaran COD dilakukan ' . ($tipe === 'pickup' ? 'saat Anda mengambil pesanan di toko.' : 'saat pesanan diterima.')) . '</p></div>';
    return $h;
}
function dpOrderSummaryCss(): string
{
    return '<style>.os{background:#fff;border:1px solid var(--dp-line,#E2D9C9);border-radius:12px;padding:20px}.os-top{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;border-bottom:1px solid var(--dp-line,#E2D9C9);padding-bottom:12px}.os-code{font:700 22px/1.2 var(--dp-serif,Georgia,serif);letter-spacing:.03em}.os-badges{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start}.os-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:14px 0}@media(max-width:640px){.os-grid{grid-template-columns:1fr}}.os h4{margin:0 0 4px;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#6F665A}.os p{margin:0;font-size:14px}.os-tbl{width:100%;border-collapse:collapse;font-size:14px;margin-top:6px}.os-tbl th{text-align:left;font-size:12px;text-transform:uppercase;color:#6F665A;border-bottom:2px solid #11100F;padding:6px 4px}.os-tbl td{padding:9px 4px;border-bottom:1px solid #EFE7DA;vertical-align:top}.os-tbl .n{text-align:right;white-space:nowrap}.os-sum,.os-meta{display:grid;grid-template-columns:1fr auto;gap:6px 14px;margin:12px 0 0;font-size:14px}.os-sum dd,.os-meta dd{margin:0;text-align:right}.os-sum .tot{font-size:17px;font-weight:700;border-top:2px solid #11100F;padding-top:8px}.os-meta{border-top:1px dashed #cdbfa3;padding-top:10px}.os-meta dd{font-weight:600}.os-note{margin-top:10px;background:#fbf3df;border:1px dashed #C9A66B;padding:8px 10px;border-radius:6px;font-size:13px}.os-foot{margin-top:14px;font-size:12.5px;color:#6F665A}@media print{body.dp .dp-top,body.dp header,body.dp footer,.dp-noprint,.dp-announce,.dp-toast,.dpm-backdrop{display:none!important}.os{border:0;padding:0}body{background:#fff!important}}</style>';
}
