<?php
// Shared code for the dashboard: database, sign-in, roles and input checks.
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'lib.php') { http_response_code(404); exit; }

date_default_timezone_set('Africa/Kigali');
ini_set('display_errors', '0');

// What each role may do. r = look only, w = look and change. Anything not listed is hidden and refused.
// Change a role here and both the menu and the server follow it.
const ROLES = [
    'super_admin' => ['label' => 'Administrator', 'about' => 'Full access, including the team, roles, settings and activity log.',
        'can' => ['overview' => 'w', 'enquiries' => 'w', 'messages' => 'w', 'products' => 'w', 'articles' => 'w', 'comments' => 'w', 'testimonials' => 'w', 'partners' => 'w', 'website' => 'w', 'team' => 'w', 'settings' => 'w', 'activity' => 'r']],
    'editor' => ['label' => 'Content editor', 'about' => 'Products, articles, comments, testimonials, partner logos and website text. Cannot see enquiries or messages.',
        'can' => ['overview' => 'r', 'products' => 'w', 'articles' => 'w', 'comments' => 'w', 'testimonials' => 'w', 'partners' => 'w', 'website' => 'w']],
    'marketplace_manager' => ['label' => 'Marketplace manager', 'about' => 'Products and the enquiries about them.',
        'can' => ['overview' => 'r', 'products' => 'w', 'enquiries' => 'w']],
    'enquiries_manager' => ['label' => 'Enquiries manager', 'about' => 'Product enquiries and contact messages only.',
        'can' => ['overview' => 'r', 'enquiries' => 'w', 'messages' => 'w']],
    'viewer' => ['label' => 'Viewer', 'about' => 'Can look at visits, products, articles and testimonials, but cannot change anything or see customer details.',
        'can' => ['overview' => 'r', 'products' => 'r', 'articles' => 'r', 'testimonials' => 'r']],
];
const PRODUCT_CATEGORIES = ['agricultural-produce', 'seeds-seedlings', 'fertilizers-crop-inputs', 'farming-tools-equipment'];
const ARTICLE_CATEGORIES = ['farming-tips', 'market-insights', 'crop-production-guides', 'agricultural-news', 'agribusiness-opportunities', 'climate-smart-agriculture'];

class Fail extends Exception {}
function fail(string $message, int $status = 400): never { throw new Fail($message, $status); }

// Private settings. On Hostinger they live next to public_html, where no browser can reach them. On a computer: config/config.local.php.
function config(): array {
    static $c = null;
    if ($c === null) {
        $site = dirname(__DIR__);
        $file = dirname($site) . '/isoko-private/config.php';
        if (!is_file($file)) $file = $site . '/config/config.local.php';
        if (!is_file($file)) fail('The website is not connected to its database yet. Add the private settings file first: see config/config.example.php.', 503);
        $c = (require $file) + ['upload_dir' => $site . '/uploads', 'upload_url' => 'uploads'];
    }
    return $c;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        try {
            $pdo = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone='+02:00'");
        } catch (PDOException $e) {
            error_log('Dashboard database: ' . $e->getMessage());
            fail('The database could not be reached. Check the database details in the private settings file.', 503);
        }
    }
    return $pdo;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function one(string $sql, array $args = []): mixed { return q($sql, $args)->fetchColumn(); }

// Creates the tables the first time the website runs on an empty database. Safe to repeat: it never changes existing data.
function ready(): void {
    // The last step below writes this mark, so nobody uses a half-made database.
    $done = fn() => one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings'") && setting('database_version') === '5';
    if ($done()) return;
    $sql = @file_get_contents(dirname(__DIR__) . '/database/isokoagriconnect.sql');
    if (!$sql) fail('The file database/isokoagriconnect.sql is missing. Upload the website package again.', 503);
    // One visitor sets up the tables; anyone arriving at the same moment waits for that to finish.
    if (!one("SELECT GET_LOCK(CONCAT('isoko-', LEFT(DATABASE(), 50)), 20)")) fail('The website is being set up. Please try again in a moment.', 503);
    try {
        if ($done()) return;
        foreach (preg_split('~;\s*$~m', preg_replace('~^--.*$~m', '', $sql)) as $part) if (trim($part) !== '') db()->exec($part);
        if (!one("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='articles' AND COLUMN_NAME='image_caption'")) db()->exec('ALTER TABLE articles ADD image_caption VARCHAR(200) NULL AFTER featured_image'); // databases made by an earlier version
        q("INSERT INTO settings(setting_key,setting_value) VALUES('database_version','5') ON DUPLICATE KEY UPDATE setting_value='5'");
    } finally { one("SELECT RELEASE_LOCK(CONCAT('isoko-', LEFT(DATABASE(), 50)))"); }
}
function setting(string $key): string { return (string) (one('SELECT setting_value FROM settings WHERE setting_key=?', [$key]) ?: ''); }
// Sends the answer to the browser, then does the slow work, such as email.
function answer_then(string $json, callable $later): void {
    ignore_user_abort(true); if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header('Content-Length: ' . strlen($json)); header('Content-Encoding: none'); header('Connection: close');
    echo $json; while (ob_get_level()) ob_end_flush(); flush();
    if (function_exists('litespeed_finish_request')) litespeed_finish_request(); elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try { $later(); } catch (Throwable $e) { error_log('Website: ' . $e); }
}

function start_session(): void {
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '14400');
    session_name('ISOKO_DASH');
    session_set_cookie_params(['path' => dirname($_SERVER['SCRIPT_NAME']) . '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (time() - ($_SESSION['dash_seen'] ?? time()) > 14400) $_SESSION = [];
    $_SESSION['dash_seen'] = time();
    $_SESSION['dash_csrf'] ??= bin2hex(random_bytes(32));
}

function fingerprint(string $hash): string { return hash('sha256', $hash); }

function sign_in(array $user): void {
    session_regenerate_id(true);
    $_SESSION['dash_user'] = (int) $user['id'];
    $_SESSION['dash_print'] = fingerprint($user['password_hash']);
    $_SESSION['dash_csrf'] = bin2hex(random_bytes(32));
}

// Read fresh from the database every time, so a paused account or a new role applies at once.
function current_user(): ?array {
    if (empty($_SESSION['dash_user'])) return null;
    $u = q('SELECT id,name,email,role,is_active,password_hash FROM admins WHERE id=?', [$_SESSION['dash_user']])->fetch();
    if (!$u || !$u['is_active'] || !isset(ROLES[$u['role']]) || !hash_equals($_SESSION['dash_print'] ?? '', fingerprint($u['password_hash']))) {
        unset($_SESSION['dash_user'], $_SESSION['dash_print']);
        return null;
    }
    return $u;
}
function user_info(array $u): array {
    return ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'role_label' => ROLES[$u['role']]['label'], 'can' => ROLES[$u['role']]['can']];
}
function need(array $user, string $area, string $level = 'r'): void {
    $has = ROLES[$user['role']]['can'][$area] ?? '';
    if ($has === '' || ($level === 'w' && $has !== 'w')) fail('Your role does not allow this.', 403);
}
function log_it(?int $admin, string $action, ?string $type = null, ?int $id = null, ?string $details = null): void {
    q('INSERT INTO activity_logs(admin_id,action,entity_type,entity_id,details,ip_address) VALUES(?,?,?,?,?,?)',
        [$admin, $action, $type, $id, $details === null ? null : mb_substr($details, 0, 500), $_SERVER['REMOTE_ADDR'] ?? null]);
}

function text(array $in, string $key, string $label, int $max, bool $required = false): string {
    $v = $in[$key] ?? '';
    if (!is_scalar($v)) fail("$label is not valid.");
    $v = trim(str_replace("\r\n", "\n", (string) $v));
    if ($required && $v === '') fail("Please fill in: $label.");
    if (mb_strlen($v) > $max) fail("$label is too long. The limit is $max characters.");
    return $v;
}
function choice(array $in, string $key, string $label, array $allowed): string {
    $v = $in[$key] ?? '';
    if (!is_string($v) || !in_array($v, $allowed, true)) fail("Please choose: $label.");
    return $v;
}
function photo(array $in, string $key): ?string {
    $v = text($in, $key, 'Photo', 255);
    if ($v === '') return null;
    if (preg_match('~^(uploads|assets)/[\w./-]+$~', $v) && !str_contains($v, '..')) return $v;
    if (preg_match('~^https://[^\s"\'<>]+$~', $v)) return $v;
    fail('That photo address is not valid.');
}
// A partner's website. People often leave out https://, so it is added for them.
function web_link(array $in, string $key): ?string {
    $v = text($in, $key, 'Website', 255);
    if ($v === '') return null;
    if (!preg_match('~^https?://~i', $v)) $v = 'https://' . $v;
    if (strlen($v) > 255 || !filter_var($v, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^\s"\'<>@/]+\.[^\s"\'<>]+$~i', $v)) fail('That website address does not look right. For example: www.example.com');
    return $v;
}
function password(array $in, string $key = 'password'): string {
    $v = $in[$key] ?? '';
    if (!is_string($v) || mb_strlen($v) < 12) fail('The password needs at least 12 characters.');
    if (strlen($v) > 72) fail('The password is too long. The limit is 72 characters.');
    return $v;
}
function email(array $in): string {
    $v = mb_strtolower(text($in, 'email', 'Email', 190, true));
    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) fail('That email address does not look right.');
    return $v;
}

// Keep only simple article formatting. Scripts, styles and event handlers never reach the website.
function clean_html(string $html): string {
    if (trim($html) === '') return '';
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><body><div id="root">' . $html . '</div></body>', LIBXML_NONET);
    libxml_clear_errors();
    $root = $doc->getElementById('root');
    if (!$root) return '';
    clean_node($root, $doc);
    $out = '';
    foreach ($root->childNodes as $n) $out .= $doc->saveHTML($n);
    return trim($out);
}
function clean_node(DOMNode $node, DOMDocument $doc): void {
    $keep = ['p', 'br', 'h2', 'h3', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'a', 'img', 'figure', 'figcaption', 'blockquote'];
    $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'title', 'head'];
    foreach (iterator_to_array($node->childNodes) as $c) {
        if ($c instanceof DOMText) continue;
        if (!$c instanceof DOMElement || in_array(strtolower($c->tagName), $drop, true)) { $node->removeChild($c); continue; }
        $tag = strtolower($c->tagName);
        clean_node($c, $doc);
        if (!in_array($tag, $keep, true)) {
            $block = in_array($tag, ['div', 'section', 'article', 'h1', 'h4', 'h5', 'h6'], true);
            $to = $block && !$c->getElementsByTagName('p')->length ? $doc->createElement($tag[0] === 'h' ? 'h2' : 'p') : null;
            while ($c->firstChild) $to ? $to->appendChild($c->firstChild) : $node->insertBefore($c->firstChild, $c);
            $to ? $node->replaceChild($to, $c) : $node->removeChild($c);
            continue;
        }
        $href = trim($c->getAttribute('href')); $src = trim($c->getAttribute('src')); $alt = $c->getAttribute('alt');
        $align = preg_match('~text-align:\s*(center|right)~i', $c->getAttribute('style'), $m) ? strtolower($m[1]) : '';
        foreach (iterator_to_array($c->attributes) as $a) $c->removeAttributeNode($a);
        if ($align && in_array($tag, ['p', 'h2', 'h3'], true)) $c->setAttribute('style', "text-align:$align");
        if ($tag === 'a') {
            if (preg_match('~^(https?://|mailto:|tel:|[\w-]+\.html)~i', $href)) { $c->setAttribute('href', $href); $c->setAttribute('rel', 'noopener'); }
        } elseif ($tag === 'img') {
            $src = preg_replace('~^(\.\./)+~', '', $src);
            if ((preg_match('~^(uploads|assets)/[\w./-]+$~', $src) && !str_contains($src, '..')) || preg_match('~^https://~i', $src)) { $c->setAttribute('src', $src); $c->setAttribute('alt', $alt); $c->setAttribute('loading', 'lazy'); }
            else $node->removeChild($c);
        }
    }
}

function slug(string $table, string $title, ?int $id): string {
    $base = strtolower(trim(preg_replace('~[^A-Za-z0-9]+~', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: ''), '-'));
    $base = substr($base ?: 'item', 0, 170);
    for ($i = 1, $s = $base; one("SELECT COUNT(*) FROM $table WHERE slug=? AND id<>?", [$s, $id ?? 0]); $s = $base . '-' . ++$i);
    return $s;
}
