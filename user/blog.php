<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// =====================================================
// KONFIGURASI
// =====================================================
$base = '../';
$activeNav = 'blog';

function blogEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function blogUrl($params = [])
{
    $query = array_merge($_GET, $params);

    // Saat mengganti kategori atau pencarian, kembali ke halaman pertama.
    if (isset($params['category']) || isset($params['q'])) {
        $query['page'] = 1;
    }

    $query = array_filter($query, function ($value) {
        return $value !== '' && $value !== null;
    });

    return 'blog.php' . ($query ? '?' . http_build_query($query) : '');
}

// =====================================================
// DATA ARTIKEL — dari database (dikelola di Admin > Konten Website > Blog & Berita)
// Hanya artikel berstatus "published" dan sudah jatuh tempo terbit yang pernah dibaca di sini.
// Draft / diarsipkan / terjadwal tidak dapat dibuka walau slug-nya ditebak.
// =====================================================
require_once '../includes/blog_content.php';

$blogReady = shopHasTable($pdo, 'blog_posts');
$blogNow = shopNowString();
$blogCols = 'id, judul, slug, kategori, ringkasan, gambar, penulis, waktu_baca, published_at';

function blogMap(array $r): array
{
    $img = blogImageUrl($r['gambar'] ?? '', '../');
    return [
        'slug' => $r['slug'],
        'title' => $r['judul'],
        'category' => $r['kategori'],
        'date' => $r['published_at'],
        'read_time' => (int) $r['waktu_baca'],
        'image' => $img !== '' ? $img : '../assets/logo-round.png',
        'excerpt' => $r['ringkasan'],
        'body' => $r['isi'] ?? '',
        'author' => $r['penulis'] ?? '',
    ];
}

// =====================================================
// FILTER DAN PENCARIAN
// =====================================================
$categories = ['Semua'];
if ($blogReady) {
    foreach ($pdo->query('SELECT nama FROM blog_categories WHERE aktif = 1 ORDER BY urutan, nama')->fetchAll(PDO::FETCH_COLUMN) as $c) {
        $categories[] = $c;
    }
}

$selectedCategory = trim((string) ($_GET['category'] ?? ''));
$keyword = trim((string) ($_GET['q'] ?? ''));
$keyword = mb_substr($keyword, 0, 80);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 6;

$displayArticles = [];
$totalArticles = 0;
$featuredArticle = null;
$currentArticle = null;
$slug = trim((string) ($_GET['artikel'] ?? ''));

if ($blogReady) {
    $where = blogPublicWhere();
    $params = [$blogNow];
    if ($selectedCategory !== '' && $selectedCategory !== 'Semua') {
        $where .= ' AND kategori = ?';
        $params[] = $selectedCategory;
    }
    if ($keyword !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword) . '%';
        $where .= ' AND (judul LIKE ? OR ringkasan LIKE ? OR kategori LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM blog_posts WHERE $where");
    $cnt->execute($params);
    $totalArticles = (int) $cnt->fetchColumn();
}

$totalPages = max(1, (int) ceil($totalArticles / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

if ($blogReady && $totalArticles > 0) {
    $st = $pdo->prepare("SELECT $blogCols FROM blog_posts WHERE $where ORDER BY published_at DESC, id DESC LIMIT $perPage OFFSET $offset");
    $st->execute($params);
    $displayArticles = array_map('blogMap', $st->fetchAll());
}

// =====================================================
// ARTIKEL DETAIL (berdasarkan slug)
// =====================================================
if ($blogReady && $slug !== '') {
    $st = $pdo->prepare('SELECT ' . $blogCols . ', isi FROM blog_posts WHERE slug = ? AND ' . blogPublicWhere() . ' LIMIT 1');
    $st->execute([$slug, $blogNow]);
    $row = $st->fetch();
    if ($row) {
        $currentArticle = blogMap($row);
    } else {
        http_response_code(404);
    }
}

// Artikel unggulan: yang ditandai unggulan, jika tidak ada maka yang terbaru.
if ($blogReady) {
    $st = $pdo->prepare('SELECT ' . $blogCols . ' FROM blog_posts WHERE ' . blogPublicWhere() . ' ORDER BY unggulan DESC, published_at DESC, id DESC LIMIT 1');
    $st->execute([$blogNow]);
    $row = $st->fetch();
    $featuredArticle = $row ? blogMap($row) : null;
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= $currentArticle
            ? blogEscape($currentArticle['title']) . ' — Djakarta Parfum'
            : 'Blog & Berita — Djakarta Parfum'
        ?>
    </title>

    <link
        href="../assets/vendor/bootstrap/bootstrap.min.css"
        rel="stylesheet">

    <link
        rel="stylesheet"
        href="../assets/vendor/bootstrap-icons/bootstrap-icons.css">

    <style>
        :root {
            --blog-brown: #1b1917;
            --blog-dark: #211e1a;
            --blog-deep: #1d1c19;
            --blog-light: #faf9f7;
            --blog-cream: #eae6df;
            --blog-border: #dfd9cc;
            --blog-muted: #6f665a;
            --blog-gold: #c6aa79;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f8f7f5;
            color: var(--blog-dark);
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        a {
            text-decoration: none;
        }

        .blog-container {
            width: 100%;
            max-width: 1380px;
            margin: 0 auto;
            padding: 35px 35px 70px;
        }

        /* HERO */
        .blog-hero {
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            min-height: 290px;
            padding: 45px 50px;
            margin-bottom: 35px;
            border-radius: 24px;
            background:
                radial-gradient(circle at 85% 15%,
                    rgba(213, 164, 106, 0.30),
                    transparent 35%),
                linear-gradient(120deg,
                    #f5f3ef 0%,
                    #e3ded4 55%,
                    #d2c9b8 100%);
            border: 1px solid #ddd7ca;
            box-shadow: 0 12px 35px rgba(76, 43, 23, 0.07);
        }

        .blog-hero::before {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            right: -80px;
            top: -100px;
            border: 1px solid rgba(27, 25, 23, 0.13);
            border-radius: 50%;
        }

        .blog-hero::after {
            content: "";
            position: absolute;
            width: 210px;
            height: 210px;
            right: 80px;
            bottom: -150px;
            border-radius: 50%;
            background: rgba(27, 25, 23, 0.08);
        }

        .blog-hero-content {
            position: relative;
            z-index: 2;
            max-width: 700px;
        }

        .blog-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            margin-bottom: 16px;
            border: 1px solid rgba(27, 25, 23, 0.18);
            border-radius: 999px;
            background: rgba(255, 250, 242, 0.75);
            color: var(--blog-brown);
            font-size: 12px;
            font-weight: 700;
        }

        .blog-hero h1 {
            margin: 0;
            color: var(--blog-deep);
            font-size: clamp(32px, 4vw, 48px);
            font-weight: 850;
            letter-spacing: -1.4px;
            line-height: 1.12;
        }

        .blog-hero p {
            max-width: 570px;
            margin: 15px 0 0;
            color: #bd9652;
            font-size: 15px;
            line-height: 1.7;
        }

        .blog-hero-decoration {
            position: absolute;
            right: 70px;
            bottom: 30px;
            z-index: 1;
            color: rgba(17, 16, 15, 0.15);
            font-size: 125px;
            transform: rotate(-12deg);
        }

        /* FEATURED */
        .featured-card {
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            overflow: hidden;
            margin-bottom: 45px;
            border: 1px solid var(--blog-border);
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 8px 28px rgba(76, 43, 23, 0.06);
        }

        .featured-image {
            position: relative;
            min-height: 330px;
            overflow: hidden;
            background: var(--blog-cream);
        }

        .featured-image img {
            width: 100%;
            height: 100%;
            min-height: 330px;
            object-fit: cover;
            display: block;
            transition: transform 0.5s ease;
        }

        .featured-card:hover .featured-image img {
            transform: scale(1.04);
        }

        .featured-label {
            position: absolute;
            top: 18px;
            left: 18px;
            padding: 7px 12px;
            border-radius: 999px;
            background: var(--blog-deep);
            color: #f5f3ef;
            font-size: 11px;
            font-weight: 700;
        }

        .featured-content {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 38px 42px;
        }

        .article-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            color: var(--blog-muted);
            font-size: 12px;
        }

        .article-meta i {
            color: var(--blog-brown);
        }

        .featured-content h2 {
            margin: 15px 0 12px;
            color: var(--blog-deep);
            font-size: clamp(23px, 2.5vw, 31px);
            font-weight: 800;
            line-height: 1.3;
        }

        .featured-content p {
            margin: 0 0 23px;
            color: #817064;
            font-size: 14px;
            line-height: 1.75;
        }

        .blog-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            width: fit-content;
            padding: 11px 19px;
            border: 0;
            border-radius: 9px;
            background: var(--blog-brown);
            color: white;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .blog-button:hover {
            background: var(--blog-deep);
            color: white;
            transform: translateY(-2px);
        }

        /* SECTION HEADER */
        .blog-section-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
        }

        .blog-section-heading h2 {
            margin: 0;
            color: var(--blog-deep);
            font-size: 25px;
            font-weight: 800;
        }

        .blog-section-heading p {
            margin: 5px 0 0;
            color: var(--blog-muted);
            font-size: 13px;
        }

        /* FILTER */
        .blog-filter {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .blog-category {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 15px;
            border: 1px solid var(--blog-border);
            border-radius: 999px;
            background: #fff;
            color: var(--blog-brown);
            font-size: 12px;
            font-weight: 650;
            transition: 0.2s ease;
        }

        .blog-category:hover {
            background: var(--blog-cream);
            border-color: #cac0ac;
            color: var(--blog-deep);
        }

        .blog-category.active {
            background: var(--blog-brown);
            border-color: var(--blog-brown);
            color: #fff;
        }

        /* SEARCH */
        .blog-search {
            display: flex;
            gap: 8px;
            width: 100%;
            max-width: 420px;
            margin-bottom: 25px;
        }

        .blog-search input {
            flex: 1;
            min-width: 0;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--blog-border);
            border-radius: 9px;
            outline: none;
            background: white;
            color: var(--blog-dark);
            font-size: 13px;
        }

        .blog-search input:focus {
            border-color: var(--blog-brown);
            box-shadow: 0 0 0 3px rgba(27, 25, 23, 0.08);
        }

        .blog-search button {
            width: 45px;
            height: 42px;
            border: 0;
            border-radius: 9px;
            background: var(--blog-brown);
            color: white;
        }

        /* ARTICLE GRID */
        .blog-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .blog-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
            overflow: hidden;
            border: 1px solid var(--blog-border);
            border-radius: 15px;
            background: #fff;
            transition:
                transform 0.25s ease,
                box-shadow 0.25s ease,
                border-color 0.25s ease;
        }

        .blog-card:hover {
            transform: translateY(-5px);
            border-color: #d2c9b8;
            box-shadow: 0 12px 28px rgba(76, 43, 23, 0.10);
        }

        .blog-card-image {
            position: relative;
            height: 220px;
            overflow: hidden;
            background: var(--blog-cream);
        }

        .blog-card-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.4s ease;
        }

        .blog-card:hover .blog-card-image img {
            transform: scale(1.05);
        }

        .blog-card-category {
            position: absolute;
            left: 13px;
            top: 13px;
            padding: 6px 10px;
            border: 1px solid rgba(255, 255, 255, 0.4);
            border-radius: 999px;
            background: rgba(255, 250, 242, 0.94);
            color: var(--blog-brown);
            font-size: 10px;
            font-weight: 750;
        }

        .blog-card-body {
            display: flex;
            flex-direction: column;
            flex: 1;
            padding: 20px;
        }

        .blog-card-body h3 {
            margin: 11px 0 9px;
            color: var(--blog-deep);
            font-size: 17px;
            font-weight: 800;
            line-height: 1.45;
        }

        .blog-card-body h3 a {
            color: inherit;
        }

        .blog-card-body h3 a:hover {
            color: var(--blog-brown);
        }

        .blog-card-body p {
            margin: 0 0 17px;
            color: #847467;
            font-size: 13px;
            line-height: 1.7;
        }

        .blog-card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: auto;
            padding-top: 13px;
            border-top: 1px solid #ece8e0;
        }

        .blog-card-footer span {
            color: var(--blog-muted);
            font-size: 11px;
        }

        .blog-read-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--blog-brown);
            font-size: 12px;
            font-weight: 750;
        }

        .blog-read-link:hover {
            color: var(--blog-deep);
        }

        /* EMPTY */
        .blog-empty {
            padding: 55px 20px;
            border: 1px dashed var(--blog-border);
            border-radius: 15px;
            background: var(--blog-light);
            text-align: center;
        }

        .blog-empty i {
            display: block;
            margin-bottom: 12px;
            color: #c2a572;
            font-size: 42px;
        }

        .blog-empty h3 {
            color: var(--blog-deep);
            font-size: 20px;
            font-weight: 800;
        }

        .blog-empty p {
            color: var(--blog-muted);
            font-size: 13px;
        }

        /* PAGINATION */
        .blog-pagination {
            display: flex;
            justify-content: center;
            margin-top: 35px;
        }

        .blog-pagination .pagination {
            gap: 6px;
        }

        .blog-pagination .page-link {
            min-width: 37px;
            border: 1px solid var(--blog-border);
            border-radius: 8px !important;
            background: white;
            color: var(--blog-brown);
            text-align: center;
            font-size: 12px;
        }

        .blog-pagination .page-link:hover {
            background: var(--blog-cream);
        }

        .blog-pagination .page-item.active .page-link {
            border-color: var(--blog-brown);
            background: var(--blog-brown);
            color: white;
        }

        /* DETAIL ARTICLE */
        .article-detail {
            max-width: 900px;
            margin: 0 auto;
        }

        .article-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 25px;
            color: var(--blog-brown);
            font-size: 13px;
            font-weight: 700;
        }

        .article-detail-header {
            margin-bottom: 25px;
        }

        .article-detail-header h1 {
            margin: 15px 0;
            color: var(--blog-deep);
            font-size: clamp(30px, 4vw, 43px);
            font-weight: 850;
            line-height: 1.25;
            letter-spacing: -0.8px;
        }

        .article-detail-image {
            width: 100%;
            max-height: 480px;
            margin-bottom: 30px;
            border-radius: 18px;
            object-fit: cover;
        }

        .article-content {
            color: #3e3a34;
            font-size: 16px;
            line-height: 1.9;
        }

        .article-content p {
            margin-bottom: 20px;
        }

        .article-detail-category {
            display: inline-flex;
            padding: 7px 12px;
            border-radius: 999px;
            background: var(--blog-cream);
            color: var(--blog-brown);
            font-size: 11px;
            font-weight: 750;
        }

        /* RESPONSIVE */
        @media (max-width: 1000px) {
            .blog-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .featured-content {
                padding: 28px;
            }

            .blog-hero-decoration {
                right: 20px;
                font-size: 100px;
            }
        }

        @media (max-width: 700px) {
            .blog-container {
                padding: 22px 17px 45px;
            }

            .blog-hero {
                min-height: 240px;
                padding: 30px 25px;
                border-radius: 18px;
            }

            .blog-hero h1 {
                font-size: 33px;
            }

            .blog-hero p {
                max-width: 85%;
                font-size: 13px;
            }

            .blog-hero-decoration {
                right: 10px;
                bottom: 10px;
                font-size: 75px;
            }

            .featured-card {
                grid-template-columns: 1fr;
            }

            .featured-image,
            .featured-image img {
                min-height: 230px;
                height: 230px;
            }

            .featured-content {
                padding: 25px;
            }

            .blog-section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .blog-grid {
                grid-template-columns: 1fr;
                gap: 17px;
            }

            .blog-card-image {
                height: 230px;
            }

            .blog-search {
                max-width: 100%;
            }

            .article-detail-header h1 {
                font-size: 30px;
            }

            .article-content {
                font-size: 14px;
            }
        }

        /* TOMBOL KEMBALI */
        .blog-back {
            display: inline-flex;
            align-items: center;
            gap: 9px;

            padding: 10px 17px;
            margin-bottom: 22px;

            border: 1px solid var(--blog-border);
            border-radius: 10px;

            background: #fff;
            color: var(--blog-brown);

            font-size: 13px;
            font-weight: 700;

            transition: all 0.25s ease;
        }

        .blog-back:hover {
            background: var(--blog-brown);
            border-color: var(--blog-brown);
            color: #fff;

            transform: translateX(-3px);
        }
    </style>
</head>

<body>



    <main>
        <div class="blog-container">

            <?php if ($currentArticle): ?>

                <!-- =================================================
                     DETAIL ARTIKEL
                ================================================== -->

                <article class="article-detail">

                    <a href="blog.php" class="article-back">
                        <i class="bi bi-arrow-left"></i>
                        Kembali ke Blog
                    </a>

                    <div class="article-detail-header">

                        <span class="article-detail-category">
                            <?= blogEscape($currentArticle['category']) ?>
                        </span>

                        <h1>
                            <?= blogEscape($currentArticle['title']) ?>
                        </h1>

                        <div class="article-meta">
                            <span>
                                <i class="bi bi-calendar3 me-1"></i>
                                <?= date(
                                    'd M Y',
                                    strtotime($currentArticle['date'])
                                ) ?>
                            </span>

                            <span>
                                <i class="bi bi-clock me-1"></i>
                                <?= (int) $currentArticle['read_time'] ?> menit baca
                            </span>
                        </div>

                    </div>

                    <img
                        src="<?= blogEscape($currentArticle['image']) ?>"
                        alt="<?= blogEscape($currentArticle['title']) ?>"
                        class="article-detail-image">

                    <div class="article-content">

                        <?= blogRender($currentArticle['body']) ?>

                    </div>

                    <div class="mt-5 pt-4 border-top">

                        <a href="blog.php" class="blog-button">
                            <i class="bi bi-journal-text"></i>
                            Jelajahi Artikel Lainnya
                        </a>

                    </div>

                </article>

            <?php else: ?>

                <!-- =================================================
                     HERO BLOG
                ================================================== -->

                <a href="indexUser.php" class="blog-back">
                    <i class="bi bi-arrow-left"></i>
                    Kembali ke Beranda
                </a>

                <section class="blog-hero">

                    <div class="blog-hero-content">

                        <div class="blog-eyebrow">
                            <i class="bi bi-journal-richtext"></i>
                            DJAKARTA PARFUM JOURNAL
                        </div>

                        <h1>
                            Cerita, Rasa,<br>
                            dan Inspirasi.
                        </h1>

                        <p>
                            Temukan panduan aroma, tips merawat parfum,
                            dan kabar terbaru dari Djakarta Parfum.
                        </p>

                    </div>

                    <i class="bi bi-book blog-hero-decoration"></i>

                </section>

                <!-- =================================================
                     FEATURED ARTICLE
                ================================================== -->

                <?php if ($featuredArticle): ?>
                <section class="featured-card">

                    <a
                        href="blog.php?artikel=<?= urlencode($featuredArticle['slug']) ?>"
                        class="featured-image">

                        <img
                            src="<?= blogEscape($featuredArticle['image']) ?>"
                            alt="<?= blogEscape($featuredArticle['title']) ?>">

                        <span class="featured-label">
                            <i class="bi bi-stars me-1"></i>
                            Artikel Pilihan
                        </span>

                    </a>

                    <div class="featured-content">

                        <div class="article-meta">

                            <span>
                                <i class="bi bi-tag me-1"></i>
                                <?= blogEscape($featuredArticle['category']) ?>
                            </span>

                            <span>
                                <i class="bi bi-calendar3 me-1"></i>
                                <?= date(
                                    'd M Y',
                                    strtotime($featuredArticle['date'])
                                ) ?>
                            </span>

                        </div>

                        <h2>
                            <?= blogEscape($featuredArticle['title']) ?>
                        </h2>

                        <p>
                            <?= blogEscape($featuredArticle['excerpt']) ?>
                        </p>

                        <a
                            href="blog.php?artikel=<?= urlencode($featuredArticle['slug']) ?>"
                            class="blog-button">

                            Baca Artikel
                            <i class="bi bi-arrow-right"></i>

                        </a>

                    </div>

                </section>
                <?php endif; ?>

                <!-- =================================================
                     DAFTAR ARTIKEL
                ================================================== -->

                <section>

                    <div class="blog-section-heading">

                        <div>
                            <h2>Jelajahi Artikel</h2>

                            <p>
                                Cerita dan informasi untuk menemani waktu santaimu.
                            </p>
                        </div>

                    </div>

                    <!-- KATEGORI -->

                    <div class="blog-filter">

                        <?php foreach ($categories as $category): ?>

                            <a
                                href="<?= blogEscape(blogUrl([
                                            'category' => $category === 'Semua' ? '' : $category,
                                            'page' => 1
                                        ])) ?>"
                                class="blog-category
                                <?= (
                                    ($selectedCategory === '' && $category === 'Semua') ||
                                    $selectedCategory === $category
                                ) ? 'active' : '' ?>">

                                <?= blogEscape($category) ?>

                            </a>

                        <?php endforeach; ?>

                    </div>

                    <!-- PENCARIAN -->

                    <form
                        method="GET"
                        action="blog.php"
                        class="blog-search">

                        <?php if ($selectedCategory !== ''): ?>

                            <input
                                type="hidden"
                                name="category"
                                value="<?= blogEscape($selectedCategory) ?>">

                        <?php endif; ?>

                        <input
                            type="text"
                            name="q"
                            value="<?= blogEscape($keyword) ?>"
                            placeholder="Cari artikel atau berita..."
                            autocomplete="off">

                        <button type="submit" aria-label="Cari artikel">
                            <i class="bi bi-search"></i>
                        </button>

                    </form>

                    <!-- GRID ARTIKEL -->

                    <?php if (count($displayArticles) > 0): ?>

                        <div class="blog-grid">

                            <?php foreach ($displayArticles as $article): ?>

                                <article class="blog-card">

                                    <a
                                        href="blog.php?artikel=<?= urlencode($article['slug']) ?>"
                                        class="blog-card-image">

                                        <img
                                            src="<?= blogEscape($article['image']) ?>"
                                            alt="<?= blogEscape($article['title']) ?>"
                                            loading="lazy">

                                        <span class="blog-card-category">
                                            <?= blogEscape($article['category']) ?>
                                        </span>

                                    </a>

                                    <div class="blog-card-body">

                                        <div class="article-meta">

                                            <span>
                                                <i class="bi bi-calendar3 me-1"></i>
                                                <?= date(
                                                    'd M Y',
                                                    strtotime($article['date'])
                                                ) ?>
                                            </span>

                                            <span>
                                                <i class="bi bi-clock me-1"></i>
                                                <?= (int) $article['read_time'] ?> menit
                                            </span>

                                        </div>

                                        <h3>

                                            <a
                                                href="blog.php?artikel=<?= urlencode($article['slug']) ?>">

                                                <?= blogEscape($article['title']) ?>

                                            </a>

                                        </h3>

                                        <p>
                                            <?= blogEscape($article['excerpt']) ?>
                                        </p>

                                        <div class="blog-card-footer">

                                            <span>
                                                Djakarta Parfum Journal
                                            </span>

                                            <a
                                                href="blog.php?artikel=<?= urlencode($article['slug']) ?>"
                                                class="blog-read-link">

                                                Baca Artikel
                                                <i class="bi bi-arrow-right"></i>

                                            </a>

                                        </div>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div class="blog-empty">

                            <i class="bi bi-search"></i>

                            <h3>Artikel tidak ditemukan</h3>

                            <p>
                                Coba gunakan kata kunci atau kategori lainnya.
                            </p>

                            <a href="blog.php" class="blog-button">
                                Tampilkan Semua Artikel
                            </a>

                        </div>

                    <?php endif; ?>

                    <!-- PAGINATION -->

                    <?php if ($totalPages > 1): ?>

                        <div class="blog-pagination">

                            <nav aria-label="Navigasi artikel">

                                <ul class="pagination">

                                    <?php if ($page > 1): ?>

                                        <li class="page-item">

                                            <a
                                                class="page-link"
                                                href="<?= blogEscape(blogUrl([
                                                            'page' => $page - 1
                                                        ])) ?>">

                                                <i class="bi bi-chevron-left"></i>

                                            </a>

                                        </li>

                                    <?php endif; ?>

                                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                            <a
                                                class="page-link"
                                                href="<?= blogEscape(blogUrl([
                                                            'page' => $i
                                                        ])) ?>">

                                                <?= $i ?>

                                            </a>

                                        </li>

                                    <?php endfor; ?>

                                    <?php if ($page < $totalPages): ?>

                                        <li class="page-item">

                                            <a
                                                class="page-link"
                                                href="<?= blogEscape(blogUrl([
                                                            'page' => $page + 1
                                                        ])) ?>">

                                                <i class="bi bi-chevron-right"></i>

                                            </a>

                                        </li>

                                    <?php endif; ?>

                                </ul>

                            </nav>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

        </div>
    </main>

    

    <script src="../assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>

</body>

</html>