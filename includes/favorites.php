<?php
/** Favorit pelanggan (tombol love). */
function shopFavIds(PDO $pdo, int $userId): array
{
    if ($userId <= 0) return [];
    try {
        $st = $pdo->prepare('SELECT id_produk FROM wishlist WHERE id_user = ?');
        $st->execute([$userId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { error_log('Favorit: ' . $e->getMessage()); return []; }
}

/** Tombol love kecil di kartu produk. $class tambahan untuk posisi. */
function shopFavButton(int $productId, bool $on, string $class = ''): string
{
    return '<button type="button" class="fav-btn ' . ($on ? 'on ' : '') . htmlspecialchars($class) . '" data-fav-id="' . $productId . '" aria-pressed="' . ($on ? 'true' : 'false')
        . '" aria-label="' . ($on ? 'Hapus dari favorit' : 'Tandai favorit') . '" title="' . ($on ? 'Hapus dari favorit' : 'Tandai favorit')
        . '" onclick="event.stopPropagation();shopToggleFav(' . $productId . ', this)"><i class="bi ' . ($on ? 'bi-heart-fill' : 'bi-heart') . '"></i></button>';
}
