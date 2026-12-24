<?php
/**
 * "Sering Dibeli": produk langganan pelanggan.
 *  - manual : ditandai sendiri oleh pelanggan (tombol ↻ di kartu produk)
 *  - auto   : otomatis terdeteksi bila produk sudah dibeli di >= 2 pesanan berbeda (selain yang dibatalkan)
 */
function shopFreqMap(PDO $pdo, int $userId): array
{
    $map = [];
    if ($userId <= 0) return $map;
    try {
        $st = $pdo->prepare('SELECT id_produk FROM frequent_items WHERE id_user = ?');
        $st->execute([$userId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) $map[(int)$id] = 'manual';
        $st = $pdo->prepare("SELECT oi.id_produk FROM order_items oi JOIN orders o ON o.id_order = oi.id_order
                             WHERE o.id_user = ? AND o.status <> 'Dibatalkan' AND oi.id_produk IS NOT NULL
                             GROUP BY oi.id_produk HAVING COUNT(DISTINCT oi.id_order) >= 2");
        $st->execute([$userId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) if (!isset($map[(int)$id])) $map[(int)$id] = 'auto';
    } catch (Throwable $e) { error_log('Sering dibeli: ' . $e->getMessage()); }
    return $map;
}

/** Tombol kecil di kartu produk. $kind: 'manual' | 'auto' | null */
function shopFreqButton(int $productId, ?string $kind): string
{
    $on = $kind !== null;
    $label = $kind === 'manual' ? 'Sering dibeli' : ($kind === 'auto' ? 'Sering kamu beli' : '');
    return '<button type="button" class="freq-btn' . ($on ? ' on' : '') . ($kind === 'manual' ? ' manual' : '') . '" data-freq-id="' . $productId . '" aria-pressed="' . ($kind === 'manual' ? 'true' : 'false')
        . '" title="' . ($kind === 'manual' ? 'Hapus dari Sering Dibeli' : 'Jadikan produk Sering Dibeli') . '" onclick="event.stopPropagation();shopToggleFreq(' . $productId . ', this)">'
        . '<i class="bi bi-arrow-repeat"></i><span>' . htmlspecialchars($label) . '</span></button>';
}
