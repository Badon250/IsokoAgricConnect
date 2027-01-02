<?php
// Every dashboard request comes through here. Each action checks the person's role before doing anything.
declare(strict_types=1);
require __DIR__ . '/lib.php';
require __DIR__ . '/mail.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Which role area each list belongs to, and how it is read.
const LISTS = [
    'enquiries' => ['area' => 'enquiries', 'statuses' => ['new', 'in_progress', 'completed', 'cancelled'], 'search' => ['reference_no', 'name', 'email', 'phone', 'product_name', 'message'],
        'sql' => 'SELECT id,reference_no,product_name,category,name,email,phone,quantity,address,message,status,admin_notes,created_at,'
            . "(SELECT COUNT(*) FROM replies WHERE kind='enquiries' AND item_id=t.id) AS replies FROM enquiries t", 'order' => 'created_at DESC,id DESC', 'title' => 'reference_no'],
    'messages' => ['area' => 'messages', 'statuses' => ['unread', 'read', 'archived'], 'search' => ['name', 'email', 'phone', 'subject', 'message'],
        'sql' => 'SELECT id,name,email,phone,subject,message,status,created_at,'
            . "(SELECT COUNT(*) FROM replies WHERE kind='messages' AND item_id=t.id) AS replies FROM messages t", 'order' => 'created_at DESC,id DESC', 'title' => 'name'],
    'products' => ['area' => 'products', 'statuses' => ['published', 'draft', 'archived'], 'search' => ['title', 'description'],
        'sql' => 'SELECT id,category,title,description,image,status,updated_at FROM products t', 'order' => 'updated_at DESC,id DESC', 'title' => 'title'],
    'articles' => ['area' => 'articles', 'statuses' => ['published', 'draft', 'archived'], 'search' => ['title', 'excerpt', 'content'],
        'sql' => 'SELECT id,category,slug,title,excerpt,featured_image AS image,image_caption,status,publish_at,views,updated_at FROM articles t', 'order' => 'updated_at DESC,id DESC', 'title' => 'title'],
    'comments' => ['area' => 'comments', 'statuses' => ['pending', 'approved', 'rejected'], 'search' => ['name', 'email', 'comment'],
        'sql' => 'SELECT t.id,t.name,t.email,t.comment,t.status,t.created_at,a.title AS article_title,a.slug AS article_slug FROM article_comments t JOIN articles a ON a.id=t.article_id', 'order' => 'created_at DESC,id DESC', 'title' => 'name'],
    'testimonials' => ['area' => 'testimonials', 'statuses' => ['pending', 'published', 'rejected'], 'search' => ['name', 'role', 'quote'],
        'sql' => 'SELECT id,name,role,quote,photo AS image,status,created_at FROM testimonials t', 'order' => 'created_at DESC,id DESC', 'title' => 'name'],
    'partners' => ['area' => 'partners', 'statuses' => ['published', 'draft'], 'search' => ['name', 'website'],
        'sql' => 'SELECT id,name,logo AS image,website,status,sort_order,created_at FROM partners t', 'order' => 'sort_order,id', 'title' => 'name'],
];
const TABLES = ['comments' => 'article_comments'];
const PER_PAGE = 25;
function table(string $r): string { return TABLES[$r] ?? $r; }

function resource(): string {
    $r = $_GET['r'] ?? '';
    if (!is_string($r) || !isset(LISTS[$r])) fail('Unknown list.', 404);
    return $r;
}
function filters(string $r): array {
    $l = LISTS[$r]; $where = []; $args = [];
    $status = $_GET['status'] ?? '';
    if (is_string($status) && in_array($status, $l['statuses'], true)) { $where[] = 't.status=?'; $args[] = $status; }
    $find = is_string($_GET['q'] ?? '') ? mb_substr(trim($_GET['q'] ?? ''), 0, 100) : '';
    if ($find !== '') {
        $where[] = '(' . implode(' OR ', array_map(fn($c) => "t.$c LIKE ?", $l['search'])) . ')';
        foreach ($l['search'] as $_) $args[] = '%' . addcslashes($find, '%_\\') . '%';
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $args];
}
function existing(string $r, mixed $id): array {
    $row = q('SELECT * FROM ' . table($r) . ' WHERE id=?', [(int) $id])->fetch();
    if (!$row) fail('That item no longer exists. Refresh the list.', 404);
    return $row;
}
function active_admins(): int { return (int) one("SELECT COUNT(*) FROM admins WHERE role='super_admin' AND is_active=1 FOR UPDATE"); }

function save_item(string $r, array $in, array $me): int {
    $id = (int) ($in['id'] ?? 0) ?: null;
    if ($id) existing($r, $id);
    $status = LISTS[$r]['statuses'];
    if ($r === 'products') {
        $f = ['title' => text($in, 'title', 'Product name', 190, true), 'category' => choice($in, 'category', 'Category', PRODUCT_CATEGORIES),
            'description' => text($in, 'description', 'Description', 5000, true), 'image' => photo($in, 'image'), 'status' => choice($in, 'status', 'Status', $status)];
    } elseif ($r === 'articles') {
        $f = ['title' => text($in, 'title', 'Title', 190, true), 'category' => choice($in, 'category', 'Topic', ARTICLE_CATEGORIES),
            'excerpt' => text($in, 'excerpt', 'Short summary', 1000), 'content' => clean_html(text($in, 'content', 'Article text', 500000, true)),
            'featured_image' => photo($in, 'image'), 'image_caption' => text($in, 'image_caption', 'Photo caption', 200) ?: null, 'status' => choice($in, 'status', 'Status', $status)];
        if ($f['content'] === '') fail('Please fill in: Article text.');
    } elseif ($r === 'testimonials') {
        $f = ['name' => text($in, 'name', 'Name', 150, true), 'role' => text($in, 'role', 'Occupation', 150), 'quote' => text($in, 'quote', 'Testimonial', 2000, true),
            'photo' => photo($in, 'image'), 'status' => choice($in, 'status', 'Status', $status)];
    } elseif ($r === 'partners') {
        $order = text($in, 'sort_order', 'Order', 3);
        if (!preg_match('/^\d{0,3}$/', $order)) fail('The order must be a number from 0 to 999.');
        $f = ['name' => text($in, 'name', 'Partner name', 150, true), 'logo' => photo($in, 'image') ?? fail('Please choose a logo.'),
            'website' => web_link($in, 'website'), 'sort_order' => (int) $order, 'status' => choice($in, 'status', 'Status', $status)];
    } elseif ($r === 'enquiries' && $id) {
        $f = ['status' => choice($in, 'status', 'Status', $status), 'admin_notes' => text($in, 'admin_notes', 'Notes', 5000)];
    } else fail('This cannot be edited.');
    $t = table($r);
    if (!$id && isset($f['category'])) $f['slug'] = slug($t, $f['title'], null); // links stay the same when a title changes later
    if ($id) q("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($f))) . ' WHERE id=?', [...array_values($f), $id]);
    else {
        q("INSERT INTO $t(" . implode(',', array_keys($f)) . ') VALUES(' . implode(',', array_fill(0, count($f), '?')) . ')', array_values($f));
        $id = (int) db()->lastInsertId();
        log_it((int) $me['id'], 'created', $r, $id, $f['title'] ?? $f['name']);
        return $id;
    }
    log_it((int) $me['id'], 'updated', $r, $id, $f['title'] ?? $f['name'] ?? (string) one("SELECT reference_no FROM enquiries WHERE id=?", [$id]));
    return $id;
}

// Emails an answer to the customer and keeps a copy. Nothing is kept unless the email was accepted, so the list never claims more than happened.
function reply(string $r, array $in, array $me): array {
    if (!in_array($r, ['enquiries', 'messages'], true)) fail('This cannot be answered by email.');
    $x = existing($r, $in['id'] ?? 0); $words = text($in, 'body', 'Reply', 5000, true); $e = $r === 'enquiries';
    // No "Re:" here. The customer wrote on the website, not by email, and spam filters punish a "Re:" that answers no email.
    $about = $e ? 'Your enquiry' . ($x['product_name'] ? " about {$x['product_name']}" : '') . " ({$x['reference_no']})" : 'Your message to Isoko Agriconnect' . ($x['subject'] ? ": {$x['subject']}" : '');
    $facts = $e ? ['Reference' => $x['reference_no'], 'Product' => $x['product_name'], 'Quantity' => $x['quantity']] : ['Subject' => $x['subject']];
    try {
        send_mail($x['email'], $about, mail_design(['title' => 'Our reply to your enquiry', 'hello' => $x['name'], 'text' => $words, 'sign' => true, 'facts' => $facts, 'quote' => ['You wrote', $x['message']],
            'note' => 'You can answer by replying to this email.']), setting('notification_email'), false);
    } catch (RuntimeException $err) { log_it((int) $me['id'], 'reply could not be sent', $r, (int) $x['id'], $err->getMessage()); fail('The reply was not sent. ' . $err->getMessage() . ' Your words are still here, so you can try again.', 502); }
    q('INSERT INTO replies(kind,item_id,admin_name,body) VALUES(?,?,?,?)', [$r, $x['id'], $me['name'], $words]);
    $from = $e ? 'new' : 'unread'; $to = $e ? 'in_progress' : 'read';
    if ($x['status'] === $from) q('UPDATE ' . table($r) . ' SET status=? WHERE id=?', [$to, $x['id']]);
    log_it((int) $me['id'], 'replied to', $r, (int) $x['id'], $x[LISTS[$r]['title']]);
    return ['status' => $x['status'] === $from ? $to : $x['status'], 'replies' => replies($r, (int) $x['id'])];
}
function replies(string $r, int $id): array { return q('SELECT admin_name,body,created_at FROM replies WHERE kind=? AND item_id=? ORDER BY id', [$r, $id])->fetchAll(); }

function overview(array $me): array {
    $can = ROLES[$me['role']]['can']; $out = ['waiting' => []];
    $count = fn($sql) => (int) one($sql);
    if (isset($can['enquiries'])) $out['waiting']['enquiries'] = $count("SELECT COUNT(*) FROM enquiries WHERE status='new'");
    if (isset($can['messages'])) $out['waiting']['messages'] = $count("SELECT COUNT(*) FROM messages WHERE status='unread'");
    if (isset($can['comments'])) $out['waiting']['comments'] = $count("SELECT COUNT(*) FROM article_comments WHERE status='pending'");
    if (($can['testimonials'] ?? '') === 'w') $out['waiting']['testimonials'] = $count("SELECT COUNT(*) FROM testimonials WHERE status='pending'");
    if (isset($can['products'])) $out['live']['products'] = $count("SELECT COUNT(*) FROM products WHERE status='published'");
    if (isset($can['articles'])) $out['live']['articles'] = $count("SELECT COUNT(*) FROM articles WHERE status='published'");
    if (isset($can['enquiries'])) $out['latest'] = q('SELECT id,reference_no,name,product_name,category,status,created_at FROM enquiries ORDER BY created_at DESC,id DESC LIMIT 5')->fetchAll();
    $days = (int) ($_GET["days"] ?? 30); if (!in_array($days, [7, 30, 90], true)) $days = 30;
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $got = q('SELECT DATE(created_at) d,COUNT(DISTINCT visitor_id) v FROM page_views WHERE created_at>=? GROUP BY d', [$from])->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($i = 0; $i < $days; $i++) { $d = date('Y-m-d', strtotime("$from +$i days")); $out['visits'][] = ['day' => $d, 'visitors' => (int) ($got[$d] ?? 0)]; }
    $out['visitors'] = (int) one('SELECT COUNT(DISTINCT visitor_id) FROM page_views WHERE created_at>=?', [$from]);
    $out['pages'] = q("SELECT page_path path,COUNT(*) views FROM page_views WHERE created_at>=? GROUP BY page_path ORDER BY views DESC LIMIT 6", [$from])->fetchAll();
    return $out;
}

// Only offer website text that the homepage really shows.
function website_fields(): array {
    $home = (string) @file_get_contents(dirname(__DIR__) . '/index.html');
    $rows = q("SELECT id,page_key,section_key,field_key,field_label,field_type,field_value FROM site_content ORDER BY FIELD(section_key,'hero','marketplace','services','how','knowledge'),sort_order")->fetchAll();
    return array_values(array_filter($rows, fn($x) => str_contains($home, 'data-cms-key="' . $x['page_key'] . '.' . $x['section_key'] . '.' . $x['field_key'] . '"')));
}

function upload(array $me): array {
    $can = ROLES[$me['role']]['can'];
    if (!array_filter(['products', 'articles', 'testimonials', 'partners', 'website'], fn($a) => ($can[$a] ?? '') === 'w')) fail('Your role does not allow this.', 403);
    $f = $_FILES['photo'] ?? null;
    if (!$f || !is_string($f['tmp_name'] ?? null)) fail('No photo was received.');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) fail('The photo could not be uploaded. Try a smaller one.');
    if ($f['size'] > 5 * 1024 * 1024) fail('The photo is too large. The limit is 5 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) fail('Please choose a JPG, PNG or WebP photo.');
    $c = config(); $dir = rtrim($c['upload_dir'], '/');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fail('The uploads folder is missing. Create a folder named "uploads" next to "config".', 500);
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], "$dir/$name")) fail('The photo could not be saved. Check that the uploads folder can be written to.', 500);
    @chmod("$dir/$name", 0644);
    $path = rtrim($c['upload_url'], '/') . '/' . $name;
    q('INSERT INTO media_assets(file_path,original_name,mime_type,file_size,uploaded_by) VALUES(?,?,?,?,?)', [$path, mb_substr(basename((string) $f['name']), 0, 255), $mime, $f['size'], $me['id']]);
    return ['path' => $path];
}

function save_user(array $in, array $me): int {
    $id = (int) ($in['id'] ?? 0) ?: null;
    $name = text($in, 'name', 'Name', 120, true); $email = email($in);
    $role = choice($in, 'role', 'Role', array_keys(ROLES)); $active = !empty($in['is_active']);
    $pass = ($in['password'] ?? '') !== '' || !$id ? password($in) : null;
    db()->beginTransaction();
    if (one('SELECT COUNT(*) FROM admins WHERE email=? AND id<>?', [$email, $id ?? 0])) fail('Someone on the team already uses that email.');
    if ($id) {
        $old = q('SELECT * FROM admins WHERE id=? FOR UPDATE', [$id])->fetch();
        if (!$old) fail('That person no longer exists. Refresh the list.', 404);
        if ($id === (int) $me['id'] && ($role !== $old['role'] || !$active)) fail('You cannot change your own role or pause your own account. Ask another administrator.');
        if ($old['role'] === 'super_admin' && $old['is_active'] && ($role !== 'super_admin' || !$active) && active_admins() < 2) fail('There must always be at least one active administrator.');
        $hash = $pass !== null ? password_hash($pass, PASSWORD_DEFAULT) : $old['password_hash'];
        q('UPDATE admins SET name=?,email=?,role=?,is_active=?,password_hash=? WHERE id=?', [$name, $email, $role, (int) $active, $hash, $id]);
        $what = array_filter([$role !== $old['role'] ? 'role: ' . ROLES[$role]['label'] : '', $active != $old['is_active'] ? ($active ? 'account switched on' : 'account paused') : '', $pass !== null ? 'new password set' : '']);
        log_it((int) $me['id'], 'updated', 'team', $id, $name . ($what ? ' (' . implode(', ', $what) . ')' : ''));
        if ($id === (int) $me['id'] && $pass !== null) $_SESSION['dash_print'] = fingerprint($hash);
    } else {
        q('INSERT INTO admins(name,email,password_hash,role,is_active) VALUES(?,?,?,?,?)', [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, (int) $active]);
        $id = (int) db()->lastInsertId();
        log_it((int) $me['id'], 'created', 'team', $id, $name . ' (' . ROLES[$role]['label'] . ')');
    }
    db()->commit();
    return $id;
}

function login(array $in): array {
    $email = mb_strtolower(text($in, 'email', 'Email', 190, true)); $pass = is_string($in['password'] ?? null) ? $in['password'] : '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $recent = "SELECT COUNT(*) FROM activity_logs WHERE action='sign-in failed' AND created_at>NOW()-INTERVAL 15 MINUTE";
    if (one("$recent AND ip_address=? AND details=?", [$ip, $email]) >= 5 || one("$recent AND ip_address=?", [$ip]) >= 30 || one("$recent AND details=?", [$email]) >= 50)
        fail('Too many tries. Please wait 15 minutes, then try again.', 429);
    $u = q('SELECT * FROM admins WHERE email=?', [$email])->fetch();
    $ok = password_verify($pass, $u ? $u['password_hash'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
    if (!$u || !$ok || !$u['is_active'] || !isset(ROLES[$u['role']])) { log_it(null, 'sign-in failed', null, null, $email); fail('That email and password do not match an active account.', 401); }
    sign_in($u);
    q('UPDATE admins SET last_login=NOW() WHERE id=?', [$u['id']]);
    log_it((int) $u['id'], 'signed in');
    return $u;
}

// Forgotten passwords. The link is emailed, works once, and lasts one hour. Only a scrambled copy is stored.
// Changes whenever the password or email does, so older links stop working.
function account_print(array $u): string { return hash('sha256', $u['email'] . '|' . $u['password_hash']); }
function forgot(array $in): void {
    global $later;
    $email = email($in); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (one("SELECT COUNT(*) FROM activity_logs WHERE action='asked for a password link' AND ip_address=? AND created_at>NOW()-INTERVAL 15 MINUTE", [$ip]) >= 5) fail('Too many tries. Please wait 15 minutes, then try again.', 429);
    log_it(null, 'asked for a password link', null, null, $email);
    // Everything below happens after the answer is sent, so nobody can tell from it whether an account exists.
    $later = function () use ($email) {
        q('DELETE FROM password_resets WHERE created_at<NOW()-INTERVAL 1 DAY');
        $u = q('SELECT * FROM admins WHERE email=? AND is_active=1', [$email])->fetch();
        if (!$u || !isset(ROLES[$u['role']]) || one('SELECT COUNT(*) FROM password_resets WHERE admin_id=? AND created_at>NOW()-INTERVAL 1 HOUR', [$u['id']]) >= 3) return;
        $token = bin2hex(random_bytes(32));
        q('INSERT INTO password_resets(admin_id,token_hash,account_print) VALUES(?,?,?)', [$u['id'], hash('sha256', $token), account_print($u)]);
        try { send_mail($u['email'], 'Choose a new dashboard password', "Hello {$u['name']},\n\nSomeone asked to reset your Isoko Agriconnect dashboard password. To choose a new one, open this link:\n\n" . site_url() . "/dashboard/#reset/$token\n\nThe link works once and lasts one hour.\n\nIf this was not you, ignore this email. Your password has not changed.\n\nIsoko Agriconnect Ltd"); }
        catch (RuntimeException $e) { error_log('Dashboard email: ' . $e->getMessage()); log_it(null, 'password email could not be sent', null, null, $e->getMessage()); }
    };
}
function reset_account(array $in, bool $lock = false): array {
    $t = $in['token'] ?? ''; $u = null;
    if (is_string($t) && preg_match('/^[a-f0-9]{64}$/', $t)) {
        if ($lock) db()->beginTransaction();
        $u = q('SELECT a.*,r.account_print FROM password_resets r JOIN admins a ON a.id=r.admin_id WHERE r.token_hash=? AND r.created_at>NOW()-INTERVAL 1 HOUR AND a.is_active=1' . ($lock ? ' FOR UPDATE' : ''), [hash('sha256', $t)])->fetch();
    }
    if (!$u || !isset(ROLES[$u['role']]) || !hash_equals($u['account_print'], account_print($u))) fail('This link has expired or was already used. Ask for a new one.', 410);
    return $u;
}
function reset_password(array $in): array {
    global $later;
    $pass = password($in); $u = reset_account($in, true);
    $u['password_hash'] = password_hash($pass, PASSWORD_DEFAULT);
    q('UPDATE admins SET password_hash=?,last_login=NOW() WHERE id=?', [$u['password_hash'], $u['id']]);
    q('DELETE FROM password_resets WHERE admin_id=?', [$u['id']]);
    log_it((int) $u['id'], 'reset own password by email');
    db()->commit(); sign_in($u);
    $later = function () use ($u) {
        try { send_mail($u['email'], 'Your dashboard password was changed', "Hello {$u['name']},\n\nYour Isoko Agriconnect dashboard password was just changed, and other devices were signed out.\n\nIf this was not you, tell your administrator straight away.\n\nIsoko Agriconnect Ltd"); }
        catch (RuntimeException $e) { error_log('Dashboard email: ' . $e->getMessage()); }
    };
    return $u;
}

// First use only: whoever knows the database password from the private settings file may create the first administrator.
function setup(array $in): array {
    $real = (string) (config()['db_pass'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (one("SELECT COUNT(*) FROM admins")) fail('The dashboard is already set up. Please sign in.', 403);
    if (one("SELECT COUNT(*) FROM activity_logs WHERE action='setup failed' AND created_at>NOW()-INTERVAL 15 MINUTE AND ip_address=?", [$ip]) >= 5) fail('Too many tries. Please wait 15 minutes, then try again.', 429);
    if ($real === '' || !is_string($in['db_pass'] ?? null) || !hash_equals($real, $in['db_pass'])) { log_it(null, 'setup failed'); fail('The database password is not the one in the private settings file.', 403); }
    $name = text($in, 'name', 'Name', 120, true); $email = email($in); $hash = password_hash(password($in), PASSWORD_DEFAULT);
    q("INSERT INTO admins(name,email,password_hash,role,is_active,last_login) VALUES(?,?,?,'super_admin',1,NOW())", [$name, $email, $hash]);
    $u = q('SELECT * FROM admins WHERE email=?', [$email])->fetch();
    sign_in($u); log_it((int) $u['id'], 'created', 'team', (int) $u['id'], $name . ' (first administrator)');
    return $u;
}

function export_enquiries(): never {
    [$where, $args] = filters('enquiries');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enquiries-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Reference', 'Date', 'Name', 'Email', 'Phone', 'Product', 'Quantity', 'Address', 'Message', 'Status', 'Notes'], ',', '"', '');
    foreach (q(LISTS['enquiries']['sql'] . $where . ' ORDER BY created_at DESC', $args) as $x) {
        $row = [$x['reference_no'], $x['created_at'], $x['name'], $x['email'], $x['phone'], $x['product_name'] ?: $x['category'], $x['quantity'], $x['address'], $x['message'], $x['status'], $x['admin_notes']];
        // A leading =, +, - or @ would run as a formula in Excel.
        fputcsv($o, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $row), ',', '"', '');
    }
    exit;
}

// A copy of the whole database as an .sql file that phpMyAdmin can import.
function backup(): never {
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="isokoagriconnect-' . date('Y-m-d') . '.sql"');
    echo "-- IsokoAgriconnect database backup, " . date('Y-m-d H:i') . ". Contains customer details: keep it private.\nSET NAMES utf8mb4;\nSET time_zone='+02:00';\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach (q("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        echo "\nDROP TABLE IF EXISTS `$t`;\n" . q("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1] . ";\n";
        if ($t === 'password_resets') continue;
        $rows = q("SELECT * FROM `$t`");
        while ($r = $rows->fetch()) echo "INSERT INTO `$t`(`" . implode('`,`', array_keys($r)) . '`) VALUES(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string) $v), $r)) . ");\n";
    }
    echo "\nSET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}

function handle(): array {
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $a = ($post ? 'POST ' : 'GET ') . (is_string($_GET['a'] ?? null) ? $_GET['a'] : '');
    config(); start_session(); if ($a === 'GET me') ready();
    $in = [];
    if ($post) {
        if (!hash_equals($_SESSION['dash_csrf'], (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) fail('Your session has ended. Refresh the page and try again.', 403);
        if ($a !== 'POST upload') { $in = json_decode((string) file_get_contents('php://input'), true); if (!is_array($in)) fail('The request was not understood.'); }
    }
    $signed = fn(?array $u) => ['user' => $u ? user_info($u) : null, 'csrf' => $_SESSION['dash_csrf'], 'roles' => $u ? array_map(fn($r) => ['label' => $r['label'], 'about' => $r['about']], ROLES) : null];
    if ($a === 'GET me') { $u = current_user(); return $signed($u) + ['setup' => !$u && !one('SELECT COUNT(*) FROM admins')]; }
    if ($a === 'POST login') return $signed(login($in));
    if ($a === 'POST setup') return $signed(setup($in));
    if ($a === 'POST forgot') { forgot($in); return []; }
    if ($a === 'POST reset_check') { $u = reset_account($in); return ['email' => $u['email']]; }
    if ($a === 'POST reset') return $signed(reset_password($in));
    $me = current_user() ?? fail('Please sign in again.', 401);
    $uid = (int) $me['id'];
    switch ($a) {
        case 'POST logout': log_it($uid, 'signed out'); $_SESSION = []; session_regenerate_id(true); return [];
        case 'GET overview': need($me, 'overview'); return overview($me);
        case 'GET list':
            $r = resource(); $l = LISTS[$r]; need($me, $l['area']);
            [$where, $args] = filters($r); $page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
            $total = (int) one('SELECT COUNT(*) FROM ' . table($r) . ' t' . $where, $args);
            $counts = q('SELECT status,COUNT(*) FROM ' . table($r) . ' GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
            return ['items' => q($l['sql'] . $where . ' ORDER BY t.' . $l['order'] . ' LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), $args)->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / PER_PAGE)), 'counts' => array_map('intval', $counts) ?: new stdClass()];
        case 'GET article': need($me, 'articles'); $x = existing('articles', $_GET['id'] ?? 0); return ['content' => clean_html($x['content'])];
        case 'GET replies': $r = resource(); need($me, LISTS[$r]['area']); return ['replies' => replies($r, (int) ($_GET['id'] ?? 0))];
        case 'POST reply': $r = resource(); need($me, LISTS[$r]['area'], 'w'); return reply($r, $in, $me);
        case 'GET export': need($me, 'enquiries'); log_it($uid, 'downloaded', 'enquiries'); export_enquiries();
        case 'POST save': $r = resource(); need($me, LISTS[$r]['area'], 'w'); return ['id' => save_item($r, $in, $me)];
        case 'POST status':
            $r = resource(); need($me, LISTS[$r]['area'], 'w'); $x = existing($r, $in['id'] ?? 0); $s = choice($in, 'status', 'Status', LISTS[$r]['statuses']);
            if ($x['status'] !== $s) { q('UPDATE ' . table($r) . ' SET status=? WHERE id=?', [$s, $x['id']]); log_it($uid, 'marked ' . str_replace('_', ' ', $s), $r, (int) $x['id'], $x[LISTS[$r]['title']]); }
            return [];
        case 'POST delete':
            $r = resource(); need($me, LISTS[$r]['area'], 'w');
            if (in_array($r, ['enquiries', 'messages'], true) && $me['role'] !== 'super_admin') fail('Only an administrator can delete customer records.', 403);
            $x = existing($r, $in['id'] ?? 0); q('DELETE FROM ' . table($r) . ' WHERE id=?', [$x['id']]); q('DELETE FROM replies WHERE kind=? AND item_id=?', [$r, $x['id']]); log_it($uid, 'deleted', $r, (int) $x['id'], $x[LISTS[$r]['title']]); return [];
        case 'POST upload': return upload($me);
        case 'GET website': need($me, 'website'); return ['fields' => website_fields(), 'categories' => q('SELECT id,content_type,slug,title,caption,image FROM content_categories ORDER BY content_type,sort_order')->fetchAll()];
        case 'POST website':
            need($me, 'website', 'w'); $fields = array_column(website_fields(), null, 'id'); $n = 0;
            if (!is_array($in['fields'] ?? null)) fail('The request was not understood.');
            db()->beginTransaction();
            foreach ($in['fields'] as $id => $v) { $f = $fields[$id] ?? fail('That text no longer exists. Refresh the page.'); $v = text(['v' => $v], 'v', $f['field_label'], 2000, true); if ($v !== $f['field_value']) { q('UPDATE site_content SET field_value=? WHERE id=?', [$v, $id]); $n++; } }
            if ($n) log_it($uid, 'updated', 'website', null, "$n homepage text" . ($n > 1 ? 's' : ''));
            db()->commit(); return ['changed' => $n];
        case 'POST category':
            need($me, 'website', 'w'); $x = q('SELECT * FROM content_categories WHERE id=?', [(int) ($in['id'] ?? 0)])->fetch() ?: fail('That page no longer exists.', 404);
            $t = text($in, 'title', 'Page title', 190, true);
            q('UPDATE content_categories SET title=?,caption=?,image=? WHERE id=?', [$t, text($in, 'caption', 'Introduction', 1000), photo($in, 'image'), $x['id']]); log_it($uid, 'updated', 'website', (int) $x['id'], "$t page"); return [];
        case 'GET team': need($me, 'team'); return ['items' => q('SELECT id,name,email,role,is_active,last_login,created_at FROM admins ORDER BY is_active DESC,name')->fetchAll()];
        case 'POST user': need($me, 'team', 'w'); return ['id' => save_user($in, $me)];
        case 'GET settings': need($me, 'settings'); return ['alerts' => setting('email_notifications_enabled') === '1', 'confirm' => setting('customer_confirmation_enabled') === '1', 'email' => setting('notification_email'), 'ga4' => setting('ga4_measurement_id')];
        case 'POST settings':
            need($me, 'settings', 'w'); $ga = strtoupper(text($in, 'ga4', 'Google Analytics ID', 20));
            if ($ga !== '' && !preg_match('/^G-[A-Z0-9]{4,16}$/', $ga)) fail('The Google Analytics ID looks like G-ABC123XYZ.');
            foreach (['email_notifications_enabled' => empty($in['alerts']) ? '0' : '1', 'customer_confirmation_enabled' => empty($in['confirm']) ? '0' : '1', 'notification_email' => email($in), 'ga4_measurement_id' => $ga] as $k => $v) q('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$k, $v]);
            log_it($uid, 'updated', 'settings'); return [];
        case 'GET backup': need($me, 'settings', 'w'); log_it($uid, 'downloaded a database backup'); backup();
        case 'POST test_email':
            need($me, 'settings', 'w');
            if (one("SELECT COUNT(*) FROM activity_logs WHERE action='sent a test email' AND created_at>NOW()-INTERVAL 15 MINUTE") >= 5) fail('Too many test emails. Please wait 15 minutes.', 429);
            log_it($uid, 'sent a test email');
            try { send_mail($me['email'], 'Test email from your dashboard', mail_design(['title' => 'Your emails are working', 'hello' => $me['name'], 'text' => 'This test arrived, so alerts, customer replies and password emails from your dashboard are working. Your customers see this same design.', 'button' => ['Open the dashboard', site_url() . '/dashboard/']])); }
            catch (RuntimeException $e) { fail('The email was not sent. ' . $e->getMessage(), 502); }
            return ['email' => $me['email']];
        case 'GET activity':
            need($me, 'activity'); $page = max(1, min(100000, (int) ($_GET['page'] ?? 1))); $total = (int) one('SELECT COUNT(*) FROM activity_logs');
            return ['items' => q('SELECT l.id,l.action,l.entity_type,l.details,l.created_at,a.name FROM activity_logs l LEFT JOIN admins a ON a.id=l.admin_id ORDER BY l.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50))->fetchAll(), 'pages' => max(1, (int) ceil($total / 50))];
        case 'POST password':
            if (!is_string($in['current'] ?? null) || !password_verify($in['current'], $me['password_hash'])) fail('Your current password is not right.');
            $h = password_hash(password($in), PASSWORD_DEFAULT); q('UPDATE admins SET password_hash=? WHERE id=?', [$h, $uid]);
            $_SESSION['dash_print'] = fingerprint($h); log_it($uid, 'changed own password'); return [];
    }
    fail('Unknown request.', 404);
}

$later = null;
try { $out = ['ok' => true] + handle(); }
catch (Fail $e) { http_response_code($e->getCode()); $out = ['ok' => false, 'error' => $e->getMessage()]; }
catch (Throwable $e) {
    error_log('Dashboard: ' . $e); http_response_code(500);
    $missing = $e instanceof PDOException && $e->getCode() === '42S02';
    $out = ['ok' => false, 'error' => $missing ? 'The database tables are missing. Refresh the dashboard page to create them.' : 'Something went wrong on the server. Please try again.'];
}
if (isset($out['error']) && db_open()) db()->rollBack();
$json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
if ($later && $out['ok']) {
    answer_then($json, $later);
} else echo $json;
function db_open(): bool { try { return db()->inTransaction(); } catch (Throwable) { return false; } }
