<?php
/**
 * Ekspor laporan ke Excel (.xlsx) dan PDF — murni PHP, tanpa library/extension tambahan
 * (cukup berjalan di XAMPP/Laragon standar).
 *
 * Struktur data laporan (hasil adminReportData):
 *   ['title','subtitle','summary'=>[[label,value]], 'tables'=>[['title','columns'=>[[label,align,weight]],'rows'=>[[cell,...]]]]]
 * Cell: string atau ['n'=>angka,'t'=>'rp'|'int'] (angka dipertahankan sebagai angka di Excel).
 */

const REPORT_BRAND = 'Djakarta Parfum';
const REPORT_TAGLINE = 'Parfum';

function rpCell($n): array  { return ['n' => (float)$n, 't' => 'rp']; }
function intCell($n): array { return ['n' => (float)$n, 't' => 'int']; }

function reportCellText($c): string
{
    if (is_array($c)) return ($c['t'] ?? '') === 'rp' ? formatRupiah($c['n']) : number_format((float)$c['n'], 0, ',', '.');
    return (string)$c;
}

function adminReportTypes(): array
{
    return ['penjualan' => 'Laporan Penjualan', 'produk' => 'Laporan Produk', 'keuangan' => 'Laporan Keuangan', 'pengeluaran' => 'Laporan Pengeluaran', 'pembayaran' => 'Data Pembayaran'];
}

function adminReportData(PDO $pdo, string $jenis, string $from, string $to): array
{
    $range = [$from . ' 00:00:00', $to . ' 23:59:59'];
    $periode = date('d M Y', strtotime($from)) . ' - ' . date('d M Y', strtotime($to));
    $data = ['title' => adminReportTypes()[$jenis] ?? 'Laporan', 'subtitle' => 'Periode ' . $periode, 'summary' => [], 'tables' => []];

    if ($jenis === 'penjualan') {
        $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(status='Selesai'),0) selesai, COALESCE(SUM(status='Dibatalkan'),0) batal,
            COALESCE(SUM(CASE WHEN status='Selesai' THEN total_bayar END),0) omzet FROM v_orders WHERE created_at BETWEEN ? AND ?");
        $st->execute($range); $s = $st->fetch();
        $avg = (int)$s['selesai'] > 0 ? (float)$s['omzet'] / (int)$s['selesai'] : 0;
        $data['summary'] = [['Total Pesanan', intCell($s['n'])], ['Pesanan Selesai', intCell($s['selesai'])], ['Pesanan Dibatalkan', intCell($s['batal'])],
            ['Pendapatan (pesanan selesai)', rpCell($s['omzet'])], ['Rata-rata nilai pesanan selesai', rpCell($avg)]];

        $st = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) n, COALESCE(SUM(CASE WHEN status='Selesai' THEN total_bayar END),0) omzet FROM v_orders WHERE created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d");
        $st->execute($range);
        $rows = [];
        foreach ($st->fetchAll() as $r) $rows[] = [date('d M Y', strtotime($r['d'])), intCell($r['n']), rpCell($r['omzet'])];
        $data['tables'][] = ['title' => 'Rekap Per Hari', 'columns' => [['Tanggal', 'l', 2], ['Jumlah Pesanan', 'r', 2], ['Pendapatan (Selesai)', 'r', 3]], 'rows' => $rows];

        $st = $pdo->prepare("SELECT o.kode_pesanan, o.created_at, o.nama_penerima, o.status, o.total_bayar, o.subtotal, o.ongkir,
            (SELECT COALESCE(SUM(qty),0) FROM v_order_items oi WHERE oi.order_id=o.id) item_qty FROM v_orders o WHERE o.created_at BETWEEN ? AND ? ORDER BY o.created_at, o.id LIMIT 20000");
        $st->execute($range);
        $rows = []; $i = 0;
        foreach ($st->fetchAll() as $r) {
            $sub = (float)$r['subtotal'] > 0 ? (float)$r['subtotal'] : (float)$r['total_bayar'];
            $rows[] = [(string)++$i, $r['kode_pesanan'], date('d M Y H:i', strtotime($r['created_at'])), $r['nama_penerima'], intCell($r['item_qty']), $r['status'], rpCell($sub), rpCell(max(0, $sub + (float)$r['ongkir'] - (float)$r['total_bayar'])), rpCell($r['total_bayar'])];
        }
        $data['tables'][] = ['title' => 'Detail Pesanan', 'columns' => [['No', 'c', 1], ['No Invoice', 'l', 3], ['Tanggal', 'l', 3], ['Customer', 'l', 3], ['Item', 'r', 1], ['Status', 'l', 2], ['Subtotal', 'r', 2.4], ['Diskon', 'r', 2], ['Total', 'r', 2.4]], 'rows' => $rows];
    } elseif ($jenis === 'produk') {
        $st = $pdo->prepare("SELECT p.nama, p.stok, c.nama kategori,
            COALESCE(SUM(CASE WHEN o.status <> 'Dibatalkan' THEN oi.qty END),0) terjual, COALESCE(SUM(CASE WHEN o.status <> 'Dibatalkan' THEN oi.subtotal END),0) omzet
            FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN v_order_items oi ON oi.product_id=p.id
            LEFT JOIN v_orders o ON o.id=oi.order_id AND o.created_at BETWEEN ? AND ? GROUP BY p.id, p.nama, p.stok, c.nama ORDER BY terjual DESC, p.nama");
        $st->execute($range);
        $rows = []; $totalQty = 0; $totalOmzet = 0.0;
        foreach ($st->fetchAll() as $r) {
            $totalQty += (int)$r['terjual']; $totalOmzet += (float)$r['omzet'];
            $rows[] = [$r['nama'], $r['kategori'] ?? '-', intCell($r['terjual']), rpCell($r['omzet']), intCell($r['stok']), adminStockStatus((int)$r['stok'])['label']];
        }
        $data['summary'] = [['Jumlah produk', intCell(count($rows))], ['Total unit terjual', intCell($totalQty)], ['Total omzet produk', rpCell($totalOmzet)]];
        $data['tables'][] = ['title' => 'Kinerja Produk', 'columns' => [['Produk', 'l', 4], ['Kategori', 'l', 2.4], ['Terjual', 'r', 1.4], ['Omzet', 'r', 2.4], ['Stok', 'r', 1.2], ['Status Stok', 'l', 1.8]], 'rows' => $rows];
    } elseif ($jenis === 'keuangan') {
        $st = $pdo->prepare("SELECT COALESCE(SUM(o.total_bayar),0) pendapatan, COALESCE(SUM(" . voucherDiscountSql($pdo) . "),0) diskon FROM orders o WHERE " . erpRevenueCond('o') . " AND o.created_at BETWEEN ? AND ?");
        $st->execute($range); $f = $st->fetch();
        $bj = $pdo->prepare("SELECT COALESCE(SUM(total_bayar),0) FROM orders WHERE status IN ('Menunggu','Dikonfirmasi','Diproses','Siap Diantar','Dikirim') AND created_at BETWEEN ? AND ?"); $bj->execute($range); $f['berjalan'] = $bj->fetchColumn();
        $rf = $pdo->prepare('SELECT COALESCE(SUM(jumlah),0) FROM refunds WHERE created_at BETWEEN ? AND ?'); $rf->execute($range); $refund = (float)$rf->fetchColumn();
        $f['bersih'] = (float)$f['pendapatan'] - $refund;
        $rows = [['Pendapatan kotor (pembayaran Lunas, tidak dibatalkan)', rpCell($f['pendapatan'])], ['Refund (pengurang)', rpCell(-$refund)], ['Pendapatan bersih', rpCell($f['bersih'])], ['Diskon/voucher yang diberikan', rpCell($f['diskon'])], ['Pesanan berjalan (belum selesai)', rpCell($f['berjalan'])]];
        $exp = null;
        if (adminTableExists($pdo, 'expenses')) { try { $es = $pdo->prepare('SELECT COALESCE(SUM(jumlah),0) FROM expenses WHERE tanggal BETWEEN ? AND ?'); $es->execute([$from, $to]); $exp = (float)$es->fetchColumn(); } catch (Throwable $e) { $exp = null; } }
        $rows[] = ['Pengeluaran', $exp === null ? 'Belum ada data pengeluaran' : rpCell($exp)];
        $rows[] = ['Laba / Rugi', $exp === null ? 'Tersedia setelah pengeluaran dicatat' : rpCell((float)$f['bersih'] - $exp)];
        $data['tables'][] = ['title' => 'Ringkasan Keuangan', 'columns' => [['Keterangan', 'l', 4], ['Nilai', 'r', 3]], 'rows' => $rows];
        if ($exp !== null) {
            $cs = $pdo->prepare('SELECT kategori, COUNT(*) n, SUM(jumlah) total FROM expenses WHERE tanggal BETWEEN ? AND ? GROUP BY kategori ORDER BY total DESC');
            $cs->execute([$from, $to]);
            $crow = [];
            foreach ($cs->fetchAll() as $c) $crow[] = [$c['kategori'], intCell($c['n']), rpCell($c['total'])];
            $data['tables'][] = ['title' => 'Rekap Pengeluaran per Kategori', 'columns' => [['Kategori', 'l', 4], ['Jumlah Catatan', 'r', 2], ['Total', 'r', 3]], 'rows' => $crow];
        }
    } elseif ($jenis === 'pengeluaran') {
        $st = $pdo->prepare('SELECT tanggal, kategori, keterangan, jumlah FROM expenses WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal, id');
        $st->execute([$from, $to]);
        $rows = []; $tot = 0.0; $n = 0;
        foreach ($st->fetchAll() as $r) { $n++; $tot += (float)$r['jumlah']; $rows[] = [date('d M Y', strtotime($r['tanggal'])), $r['kategori'], $r['keterangan'], rpCell($r['jumlah'])]; }
        $data['summary'] = [['Jumlah catatan', intCell($n)], ['Total pengeluaran', rpCell($tot)]];
        $data['tables'][] = ['title' => 'Daftar Pengeluaran', 'columns' => [['Tanggal', 'l', 2.2], ['Kategori', 'l', 2.4], ['Keterangan', 'l', 5], ['Jumlah', 'r', 2.4]], 'rows' => $rows];
    } else { // pembayaran
        $st = $pdo->prepare('SELECT kode_pesanan, nama_pembayar, metode, jumlah, status, created_at FROM payments WHERE created_at BETWEEN ? AND ? ORDER BY created_at, id LIMIT 50000');
        $st->execute($range);
        $rows = []; $lunas = 0.0; $n = 0;
        foreach ($st->fetchAll() as $r) { $n++; if ($r['status'] === 'Lunas') $lunas += (float)$r['jumlah']; $rows[] = [$r['kode_pesanan'], $r['nama_pembayar'], $r['metode'], date('d M Y', strtotime($r['created_at'])), $r['status'], rpCell($r['jumlah'])]; }
        $data['summary'] = [['Jumlah data pembayaran', intCell($n)], ['Total pembayaran lunas', rpCell($lunas)]];
        $data['tables'][] = ['title' => 'Daftar Pembayaran', 'columns' => [['No Invoice', 'l', 3], ['Pembayar', 'l', 3], ['Metode', 'l', 2.4], ['Tanggal', 'l', 2.2], ['Status', 'l', 1.6], ['Jumlah', 'r', 2.4]], 'rows' => $rows];
    }
    return $data;
}

/* ============================ ZIP (untuk XLSX) ============================ */

function reportZip(array $files): string
{
    $out = ''; $central = ''; $count = 0;
    $dosTime = 0; $dosDate = ((2026 - 1980) << 9) | (1 << 5) | 1;
    foreach ($files as $name => $content) {
        $crc = crc32($content) & 0xffffffff;
        $raw = strlen($content);
        $method = 0; $data = $content;
        if (function_exists('gzdeflate')) { $d = gzdeflate($content, 6); if ($d !== false && strlen($d) < $raw) { $method = 8; $data = $d; } }
        $size = strlen($data);
        $offset = strlen($out);
        $hdr = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $size, $raw, strlen($name), 0);
        $out .= $hdr . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $size, $raw, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($out), 0);
}

/* ================================== XLSX ================================== */

function xlsxEsc(string $s): string
{
    $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsxColName(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

/** Style index: 0 normal, 1 judul, 2 header tabel, 3 rupiah, 4 angka, 5 label tebal, 6 muted, 7 sub-judul tabel */
function reportXlsx(array $d): string
{
    $rows = []; $widths = [];
    $add = function (array $cells) use (&$rows, &$widths) {
        $rows[] = $cells;
        foreach ($cells as $i => $c) { $len = mb_strlen(reportCellText($c[0])) + 2; if (!isset($widths[$i]) || $len > $widths[$i]) $widths[$i] = $len; }
    };
    // judul tidak ikut menentukan lebar kolom
    $rows[] = [[REPORT_BRAND . ' - ' . $d['title'], 1]];
    $rows[] = [[REPORT_TAGLINE, 6]];
    $rows[] = [[$d['subtitle'], 6]];
    $rows[] = [['Dibuat: ' . date('d M Y H:i'), 6]];
    $rows[] = [];
    foreach ($d['summary'] as [$label, $val]) $add([[$label, 5], [$val, is_array($val) ? ($val['t'] === 'rp' ? 3 : 4) : 0]]);
    if ($d['summary']) $rows[] = [];
    foreach ($d['tables'] as $t) {
        $rows[] = [[$t['title'], 7]];
        $add(array_map(fn($c) => [$c[0], 2], $t['columns']));
        foreach ($t['rows'] as $r) $add(array_map(fn($c) => [$c, is_array($c) ? ($c['t'] === 'rp' ? 3 : 4) : 0], $r));
        $rows[] = [];
    }

    $xml = '';
    foreach ($rows as $ri => $cells) {
        $xml .= '<row r="' . ($ri + 1) . '">';
        foreach ($cells as $ci => [$val, $style]) {
            $ref = xlsxColName($ci) . ($ri + 1);
            if (is_array($val)) $xml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (0 + $val['n']) . '</v></c>';
            else $xml .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . xlsxEsc((string)$val) . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    $cols = '';
    foreach ($widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . max(10, min(46, $w)) . '" customWidth="1"/>';

    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet ' . $ns . '><sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="16"/><cols>' . $cols . '</cols><sheetData>' . $xml . '</sheetData><pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToHeight="0"/></worksheet>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet ' . $ns . '>'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp&quot;\ #,##0"/></numFmts>'
        . '<fonts count="6"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="15"/><color rgb="FF6B422F"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="10"/><name val="Calibri"/></font><font><sz val="9"/><color rgb="FF7A7A7A"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF6B422F"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF6B422F"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFE6E0DA"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="8">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook ' . $ns . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . xlsxEsc(mb_substr($d['title'], 0, 30)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $sheet,
    ];
    return reportZip($files);
}

/* =================================== PDF =================================== */

class ReportPdf
{
    private array $pages = [];
    private string $cur = '';
    private float $w, $h;
    private float $m = 36;
    private float $y = 0;
    private string $title;
    private ?array $logo = null;
    private const CW = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];

    public function __construct(string $title, bool $landscape, ?string $logoJpegPath)
    {
        $this->title = $title;
        $this->w = $landscape ? 841.89 : 595.28; $this->h = $landscape ? 595.28 : 841.89;
        if ($logoJpegPath && is_file($logoJpegPath) && ($i = @getimagesize($logoJpegPath)) && $i[2] === IMAGETYPE_JPEG) $this->logo = ['data' => file_get_contents($logoJpegPath), 'w' => $i[0], 'h' => $i[1]];
        $this->newPage();
    }

    private function enc(string $s): string
    {
        $s = function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : utf8_decode($s);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
    }

    public function width(string $s, float $size, bool $bold = false): float
    {
        $t = 0; $s = function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : utf8_decode($s);
        for ($i = 0, $n = strlen($s); $i < $n; $i++) { $o = ord($s[$i]); $t += ($o >= 32 && $o <= 126) ? self::CW[$o - 32] : 556; }
        return $t * $size / 1000 * ($bold ? 1.06 : 1);
    }

    public function fit(string $s, float $maxW, float $size, bool $bold = false): string
    {
        if ($this->width($s, $size, $bold) <= $maxW) return $s;
        while ($s !== '' && $this->width($s . '..', $size, $bold) > $maxW) $s = mb_substr($s, 0, mb_strlen($s) - 1);
        return $s . '..';
    }

    public function newPage(): void
    {
        if ($this->cur !== '') $this->pages[] = $this->cur;
        $this->cur = ''; $this->y = $this->m;
    }

    private function col(array $c, bool $stroke = false): string { return sprintf('%.3F %.3F %.3F %s', $c[0], $c[1], $c[2], $stroke ? 'RG' : 'rg'); }

    public function rect(float $x, float $y, float $w, float $h, array $fill): void
    {
        $this->cur .= sprintf("%s %.2F %.2F %.2F %.2F re f\n", $this->col($fill), $x, $this->h - $y - $h, $w, $h);
    }

    public function text(float $x, float $y, string $s, float $size = 9, bool $bold = false, array $color = [0.15, 0.15, 0.15], string $align = 'l', float $boxW = 0): void
    {
        if ($align === 'r') $x = $x + $boxW - $this->width($s, $size, $bold);
        elseif ($align === 'c') $x = $x + ($boxW - $this->width($s, $size, $bold)) / 2;
        $this->cur .= sprintf("BT %s /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $this->col($color), $bold ? 'F2' : 'F1', $size, $x, $this->h - $y - $size * 0.8, $this->enc($s));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [0.85, 0.82, 0.78]): void
    {
        $this->cur .= sprintf("%s 0.6 w %.2F %.2F m %.2F %.2F l S\n", $this->col($color, true), $x1, $this->h - $y1, $x2, $this->h - $y2);
    }

    public function header(string $subtitle, bool $first): void
    {
        $brown = [0.42, 0.26, 0.18]; $gold = [0.76, 0.54, 0.35];
        if ($first) {
            $x = $this->m;
            if ($this->logo) { $s = 46; $this->cur .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $s, $s, $x, $this->h - $this->y - $s); $x += $s + 12; }
            $this->text($x, $this->y + 2, REPORT_BRAND, 18, true, $brown);
            $this->text($x, $this->y + 24, REPORT_TAGLINE, 9, false, [0.5, 0.5, 0.5]);
            $this->text($this->m, $this->y + 6, $this->title, 14, true, [0.15, 0.15, 0.15], 'r', $this->w - 2 * $this->m);
            $this->text($this->m, $this->y + 26, $subtitle, 9, false, [0.4, 0.4, 0.4], 'r', $this->w - 2 * $this->m);
            $this->y += 54;
            $this->rect($this->m, $this->y, $this->w - 2 * $this->m, 2, $gold);
            $this->y += 14;
        } else {
            $this->text($this->m, $this->y, REPORT_BRAND . ' - ' . $this->title, 9, true, $brown);
            $this->text($this->m, $this->y, $subtitle, 8, false, [0.5, 0.5, 0.5], 'r', $this->w - 2 * $this->m);
            $this->y += 14; $this->line($this->m, $this->y, $this->w - $this->m, $this->y); $this->y += 10;
        }
    }

    public function ensure(float $need, string $subtitle): bool
    {
        if ($this->y + $need <= $this->h - 44) return false;
        $this->newPage(); $this->header($subtitle, false); return true;
    }

    public function y(): float { return $this->y; }
    public function advance(float $d): void { $this->y += $d; }
    public function innerWidth(): float { return $this->w - 2 * $this->m; }
    public function margin(): float { return $this->m; }

    public function render(): string
    {
        if ($this->cur !== '') { $this->pages[] = $this->cur; $this->cur = ''; }
        $total = count($this->pages);
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $n = 5; $imRef = '';
        if ($this->logo) {
            $objs[5] = ['dict' => sprintf('<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>', $this->logo['w'], $this->logo['h'], strlen($this->logo['data'])), 'stream' => $this->logo['data']];
            $imRef = '/XObject << /Im1 5 0 R >>'; $n = 6;
        }
        foreach ($this->pages as $i => $content) {
            $content .= sprintf("BT %s /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", $this->col([0.55, 0.55, 0.55]), $this->m, 22, $this->enc(REPORT_BRAND . ' - ' . $this->title));
            $label = 'Halaman ' . ($i + 1) . ' dari ' . $total;
            $content .= sprintf("BT %s /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", $this->col([0.55, 0.55, 0.55]), $this->w - $this->m - $this->width($label, 8), 22, $this->enc($label));
            $pageId = $n++; $contentId = $n++;
            $objs[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Contents %d 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> %s >> >>', $this->w, $this->h, $contentId, $imRef);
            $objs[$contentId] = ['dict' => '<< /Length ' . strlen($content) . ' >>', 'stream' => $content];
            $kids[] = $pageId . ' 0 R';
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [];
        foreach ($objs as $id => $o) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . (is_array($o) ? $o['dict'] . "\nstream\n" . $o['stream'] . "\nendstream" : $o) . "\nendobj\n";
        }
        $xref = strlen($out); $max = max(array_keys($objs));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    }
}

function reportPdf(array $d, ?string $logoJpeg): string
{
    $maxCols = 0; foreach ($d['tables'] as $t) $maxCols = max($maxCols, count($t['columns']));
    $pdf = new ReportPdf($d['title'], $maxCols >= 7, $logoJpeg);
    $sub = $d['subtitle'];
    $pdf->header($sub . '  |  Dibuat ' . date('d M Y H:i'), true);
    $brown = [0.42, 0.26, 0.18]; $m = $pdf->margin(); $W = $pdf->innerWidth();

    if ($d['summary']) {
        $h = 16 * count($d['summary']) + 14;
        $pdf->ensure($h, $sub);
        $y = $pdf->y();
        $pdf->rect($m, $y, $W, $h, [0.98, 0.96, 0.93]);
        foreach ($d['summary'] as $i => [$label, $val]) {
            $ry = $y + 8 + $i * 16;
            $pdf->text($m + 12, $ry, $label, 9, false, [0.35, 0.35, 0.35]);
            $pdf->text($m + 12, $ry, reportCellText($val), 9.5, true, [0.15, 0.15, 0.15], 'r', $W - 24);
        }
        $pdf->advance($h + 16);
    }

    foreach ($d['tables'] as $t) {
        $cols = $t['columns']; $sumW = array_sum(array_map(fn($c) => $c[2], $cols));
        $widths = array_map(fn($c) => $W * $c[2] / $sumW, $cols);
        $drawHead = function () use ($pdf, $cols, $widths, $m, $W, $brown) {
            $y = $pdf->y(); $pdf->rect($m, $y, $W, 20, $brown); $x = $m;
            foreach ($cols as $i => $c) { $pdf->text($x + 6, $y + 6, $pdf->fit($c[0], $widths[$i] - 12, 8.5, true), 8.5, true, [1, 1, 1], $c[1] === 'r' ? 'r' : ($c[1] === 'c' ? 'c' : 'l'), $widths[$i] - 12); $x += $widths[$i]; }
            $pdf->advance(20);
        };
        $pdf->ensure(60, $sub);
        $pdf->text($m, $pdf->y(), $t['title'], 11, true, $brown); $pdf->advance(18);
        $drawHead();
        if (!$t['rows']) { $pdf->text($m + 6, $pdf->y() + 6, 'Tidak ada data pada periode ini.', 9, false, [0.5, 0.5, 0.5]); $pdf->advance(26); continue; }
        foreach ($t['rows'] as $ri => $row) {
            if ($pdf->ensure(18, $sub)) $drawHead();
            $y = $pdf->y();
            if ($ri % 2 === 1) $pdf->rect($m, $y, $W, 18, [0.975, 0.965, 0.95]);
            $x = $m;
            foreach ($cols as $i => $c) {
                $txt = $pdf->fit(reportCellText($row[$i] ?? ''), $widths[$i] - 12, 8.5);
                $pdf->text($x + 6, $y + 5, $txt, 8.5, false, [0.15, 0.15, 0.15], $c[1] === 'r' ? 'r' : ($c[1] === 'c' ? 'c' : 'l'), $widths[$i] - 12);
                $x += $widths[$i];
            }
            $pdf->advance(18);
        }
        $pdf->line($m, $pdf->y(), $m + $W, $pdf->y()); $pdf->advance(22);
    }
    return $pdf->render();
}
