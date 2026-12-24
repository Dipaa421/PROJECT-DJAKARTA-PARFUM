<?php
/** Footer Djakarta Parfum untuk halaman lama yang memakai `include 'footer.php'`. */
require_once __DIR__ . '/includes/dp_layout.php';
$base = $base ?? ((basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'user') ? '../' : '');
dpRenderFooter($pdo, $base);
