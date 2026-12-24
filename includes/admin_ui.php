<?php
/** Komponen UI laporan: tombol unduh/cetak, preset periode, kop cetak. */

function adminReportRange(): array
{
    $valid = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
    $from = $valid($_GET['dari'] ?? null) ? $_GET['dari'] : date('Y-m-d', strtotime('-29 days'));
    $to   = $valid($_GET['sampai'] ?? null) ? $_GET['sampai'] : date('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];
    return [$from, $to];
}

/** Tiga tombol: Export Excel, Download PDF, Cetak. */
function adminReportActions(string $jenis, string $from, string $to): string
{
    $qs = htmlspecialchars(http_build_query(['jenis' => $jenis, 'dari' => $from, 'sampai' => $to]), ENT_QUOTES);
    return '<div class="report-actions" role="group" aria-label="Unduh dan cetak laporan">'
        . '<a class="rbtn rbtn-excel" href="laporan_export.php?' . $qs . '&amp;format=xlsx">' . adminIcon('sheet') . '<span>Export Excel</span></a>'
        . '<a class="rbtn rbtn-pdf" href="laporan_export.php?' . $qs . '&amp;format=pdf">' . adminIcon('pdf') . '<span>Download PDF</span></a>'
        . '<button class="rbtn rbtn-print" type="button" data-print>' . adminIcon('printer') . '<span>Cetak</span></button>'
        . '</div>';
}

/** Chip preset periode (Hari ini, 7 hari, 30 hari, bulan ini, tahun ini). */
function adminPresetChips(string $page, array $extra, string $from, string $to): string
{
    $today = date('Y-m-d');
    $presets = [
        'Hari Ini'  => [$today, $today],
        '7 Hari'    => [date('Y-m-d', strtotime('-6 days')), $today],
        '30 Hari'   => [date('Y-m-d', strtotime('-29 days')), $today],
        'Bulan Ini' => [date('Y-m-01'), $today],
        'Tahun Ini' => [date('Y-01-01'), $today],
    ];
    $out = '<div class="chips preset-chips" aria-label="Periode cepat">';
    foreach ($presets as $label => [$a, $b]) {
        $href = htmlspecialchars($page . '?' . http_build_query($extra + ['dari' => $a, 'sampai' => $b]), ENT_QUOTES);
        $out .= '<a class="chip-link ' . ($a === $from && $b === $to ? 'active' : '') . '" href="' . $href . '" data-nav>' . $label . '</a>';
    }
    return $out . '</div>';
}

/** Kop yang hanya tampil saat dicetak. */
function adminPrintHeader(string $title, string $from, string $to): string
{
    return '<div class="print-header">'
        . '<img src="../assets/logo-round.png" alt="" width="56" height="56">'
        . '<div class="ph-brand"><strong>Djakarta Parfum</strong><span>Parfum</span></div>'
        . '<div class="ph-meta"><strong>' . htmlspecialchars($title) . '</strong>'
        . '<span>Periode ' . date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to)) . '</span>'
        . '<span>Dicetak ' . date('d M Y H:i') . '</span></div></div>';
}

/** Kartu ringkasan (KPI). $tone: brown|green|red|blue|orange */
function adminKpi(string $label, string $value, string $icon, string $tone = 'brown', string $note = ''): string
{
    return '<article class="kpi kpi-' . $tone . '"><div class="kpi-icon">' . adminIcon($icon) . '</div><div class="kpi-body"><span class="kpi-label">'
        . htmlspecialchars($label) . '</span><strong class="kpi-value">' . htmlspecialchars($value) . '</strong>'
        . ($note !== '' ? '<span class="kpi-note">' . htmlspecialchars($note) . '</span>' : '') . '</div></article>';
}
