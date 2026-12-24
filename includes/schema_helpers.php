<?php
/** Helper skema kecil (pengganti order_schema.php K1). Dipakai oleh ensure-schema loyalty/operasional. */

if (!function_exists('shopCols')) {
    function shopCols(PDO $pdo, string $table): array
    {
        $st = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$table]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $c) $out[strtolower((string)$c)] = true;
        return $out;
    }
}
if (!function_exists('shopTableExists')) {
    function shopTableExists(PDO $pdo, string $table): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? AND table_type = 'BASE TABLE'");
        $st->execute([$table]);
        return (bool)$st->fetchColumn();
    }
}
if (!function_exists('shopAddColumn')) {
    /** Tambahkan kolom bila belum ada. Aman dijalankan berulang. */
    function shopAddColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!shopTableExists($pdo, $table)) return;
        if (!isset(shopCols($pdo, $table)[strtolower($column)])) {
            $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        }
    }
}
