<?php
// Serves article.html with the article's own title, summary and photo in the page head,
// because Facebook, WhatsApp and others read those to build the preview of a shared link.
declare(strict_types=1);
$page = (string) file_get_contents(__DIR__ . '/article.html');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
try {
    require __DIR__ . '/dashboard/lib.php';
    require __DIR__ . '/dashboard/mail.php';
    ready();
    $slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
    $a = q("SELECT title,excerpt,featured_image,slug FROM articles WHERE slug=? AND status='published' AND (publish_at IS NULL OR publish_at<=NOW())", [$slug])->fetch();
    if (!$a) http_response_code(404);
    else {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $photo = $a['featured_image'] ?: 'assets/home/hero.webp';
        if (!preg_match('~^https?://~', $photo)) $photo = site_url() . '/' . ltrim($photo, '/');
        $tags = '<title>' . $e($a['title']) . ' | IsokoAgriconnect</title>';
        foreach (['og:type' => 'article', 'og:site_name' => 'IsokoAgriconnect', 'og:title' => $a['title'], 'og:description' => $a['excerpt'], 'og:url' => site_url() . '/article.html?slug=' . rawurlencode($a['slug']), 'og:image' => $photo] as $k => $v) $tags .= '<meta property="' . $k . '" content="' . $e($v) . '">';
        $tags .= '<meta name="twitter:card" content="summary_large_image"><meta name="description" content="' . $e($a['excerpt']) . '">';
        $page = preg_replace('~<meta[^>]*name="description"[^>]*>~', '', $page);
        $page = preg_replace_callback('~<title>.*?</title>~s', fn() => $tags, $page, 1);
    }
} catch (Throwable $x) { error_log('Article page: ' . $x->getMessage()); } // the page still loads and explains itself
echo $page;
