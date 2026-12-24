<?php
/** Ikon SVG konsisten (gaya stroke 24x24) untuk seluruh halaman admin. */
function adminIconPaths(): array
{
    static $icons = null;
    if ($icons !== null) return $icons;
    return $icons = [
        'arrow-right'=>'<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'box'=>'<path d="m4 8 8-4 8 4-8 4-8-4Z"/><path d="M4 8v8l8 4 8-4V8"/><path d="M12 12v8"/>',
        'category'=>'<path d="M4 6h16v4H4z"/><path d="M6 14h12v4H6z"/>',
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20c.4-3.6 2.4-5 6-5s5.6 1.4 6 5"/><path d="M16 5.5a3 3 0 0 1 0 5.8M18 15c1.9.7 2.9 2 3 4"/>',
        'cart'=>'<circle cx="9" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/><path d="M3 4h2l2 10h11l2-7H6"/>',
        'wallet'=>'<path d="M4 6h14a2 2 0 0 1 2 2v9H5a2 2 0 0 1-2-2V7a1 1 0 0 1 1-1Z"/><path d="M3 9h17M15 14h3"/>',
        'tag'=>'<path d="M20 13 13 20l-9-9V4h7l9 9Z"/><circle cx="8" cy="8" r="1"/>',
        'star'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-2.9-5.6 2.9 1.1-6.2L3 9.6l6.2-.9L12 3Z"/>',
        'trend-up'=>'<path d="M4 16 10 10l4 4 6-7"/><path d="M15 7h5v5"/>',
        'trend-down'=>'<path d="m4 8 6 6 4-4 6 7"/><path d="M15 17h5v-5"/>',
        'chart'=>'<path d="M5 20V10M12 20V4M19 20v-7"/><path d="M3 20h18"/>',
        'file-chart'=>'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h4"/><path d="M9 17v-3M12 17v-5M15 17v-7"/>',
        'file-text'=>'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h4M9 11h6M9 15h6M9 19h4"/>',
        'user'=>'<circle cx="12" cy="8" r="3"/><path d="M5 21c.5-4.2 2.8-6 7-6s6.5 1.8 7 6"/>',
        'lock'=>'<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'logout'=>'<path d="M10 6H5v12h5"/><path d="M14 8l4 4-4 4M9 12h9"/>',
        'cup'=>'<path d="M5 9h11v5a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5V9Z"/><path d="M16 10h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3v3M11.5 3v3"/>',
        'search'=>'<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'chevron-down'=>'<path d="m6 9 6 6 6-6"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        'edit'=>'<path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17v3Z"/><path d="m14.5 7.5 3 3"/>',
        'trash'=>'<path d="M4 7h16M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'check'=>'<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'check-circle'=>'<circle cx="12" cy="12" r="9"/><path d="m8.5 12.3 2.4 2.4 4.6-5"/>',
        'x'=>'<path d="M6 6l12 12M18 6 6 18"/>',
        'x-circle'=>'<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'alert'=>'<path d="M12 4 3 20h18L12 4Z"/><path d="M12 10v4M12 17.2v.1"/>',
        'eye'=>'<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'percent'=>'<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.2"/><circle cx="17" cy="17" r="2.2"/>',
        'tag-off'=>'<path d="M20 13 13 20l-9-9V4h7l9 9Z"/><path d="m4 4 16 16"/>',
        'clock'=>'<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'truck'=>'<path d="M3 6h11v10H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.7"/><circle cx="17" cy="18" r="1.7"/>',
        'award'=>'<circle cx="12" cy="8" r="5"/><path d="m9 12-1 9 4-2 4 2-1-9"/>',
        'image'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m4 18 5-5 4 4 3-3 4 4"/>',
        'arrow-left'=>'<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'calendar'=>'<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 9h18"/>',
        'receipt'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'inbox'=>'<path d="M3 13l3-8h12l3 8v6H3v-6Z"/><path d="M3 13h5l1 2h6l1-2h5"/>',
        'printer'=>'<path d="M7 9V3h10v6"/><rect x="4" y="9" width="16" height="8" rx="2"/><path d="M7 14h10v7H7z"/><path d="M16 12h.01"/>',
        'download'=>'<path d="M12 4v11"/><path d="m7.5 11 4.5 4.5 4.5-4.5"/><path d="M5 20h14"/>',
        'sheet'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 9h16M4 15h16M10 3v18"/>',
        'pdf'=>'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h4"/><path d="M8.5 17v-4h1.6a1.2 1.2 0 0 1 0 2.4H8.5M13 17v-4h1a2 2 0 0 1 0 4h-1"/>',
        'refresh'=>'<path d="M20 11a8 8 0 0 0-14.9-3"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.9 3"/><path d="M20 20v-4h-4"/>',
    ];
}

function adminIcon(string $name, string $class = ''): string
{
    $paths = adminIconPaths();
    $p = $paths[$name] ?? $paths['grid'];
    return '<svg class="' . htmlspecialchars($class, ENT_QUOTES) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
