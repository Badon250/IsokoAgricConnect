<?php
// The public side of the website: lists products and articles, and receives forms. The dashboard has its own api.php.
declare(strict_types=1);
require dirname(__DIR__) . '/dashboard/lib.php';
require dirname(__DIR__) . '/dashboard/mail.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function body(): array {
    $raw = (string) file_get_contents('php://input', false, null, 0, 60000);
    $in = json_decode($raw, true);
    if (!is_array($in)) fail('The form could not be read. Please try again.');
    return $in;
}
function wanted(string $key): string { $v = $_GET[$key] ?? ''; return is_string($v) ? $v : ''; }
function visitor_log(string $action, ?string $type, ?int $id, string $details, int $limit): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    // Many phones can share one address, so the limit is generous.
    if (one('SELECT COUNT(*) FROM activity_logs WHERE action=? AND ip_address=? AND created_at>NOW()-INTERVAL 15 MINUTE', [$action, $ip]) > $limit) fail('Too many messages from this connection. Please wait 15 minutes or call us.', 429);
    log_it(null, $action, $type, $id, $details);
}
// Protects the enquiry forms from automatic sending. The page asks for a signed pass, and its browser must solve a small sum for it
// (about a second of work, unseen by visitors) before the pass can send one enquiry. assets/public-forms.js does the other half.
const PASS_MIN_AGE = 3; const PASS_MAX_AGE = 7200; const PASS_WORK = 16; // seconds, seconds, leading zero bits
function pass_sign(string $part): string {
    $key = setting('form_secret');
    if ($key === '') { q("INSERT IGNORE INTO settings(setting_key,setting_value) VALUES('form_secret',?)", [bin2hex(random_bytes(32))]); $key = setting('form_secret'); }
    return hash_hmac('sha256', $part, $key);
}
function new_pass(): string { $part = time() . '.' . bin2hex(random_bytes(16)); return $part . '.' . pass_sign($part); }
function use_pass(array $in): void {
    $pass = $in['pass'] ?? ''; $sum = $in['sum'] ?? ''; $again = 'Your enquiry was not sent. Please refresh the page and try again, or call us.';
    // 409 tells the page to fetch a new pass and try once more by itself.
    if (!is_string($pass) || !preg_match('~^((\d{10})\.([a-f0-9]{32}))\.([a-f0-9]{64})$~D', $pass, $m) || !hash_equals(pass_sign($m[1]), $m[4])) fail($again, 409);
    $age = time() - (int) $m[2];
    if ($age < PASS_MIN_AGE || $age > PASS_MAX_AGE) fail($again, 409);
    if (!is_scalar($sum) || !preg_match('~^\d{1,10}$~D', (string) $sum) || hexdec(substr(hash('sha256', "$pass:$sum"), 0, 8)) >> (32 - PASS_WORK) !== 0) fail($again, 409);
    if (random_int(1, 20) === 1) q('DELETE FROM form_passes WHERE created_at<NOW()-INTERVAL 1 DAY');
    if (!q('INSERT IGNORE INTO form_passes(pass) VALUES(?)', [$m[3]])->rowCount()) fail($again, 409);
}
// Limits that still hold when a person, or a robot driving a real browser, gets a pass.
function check_sender(string $mail, string $phone): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $sent = fn($time) => (int) one("SELECT COUNT(*) FROM activity_logs WHERE action IN('sent a message','sent an enquiry') AND ip_address=? AND created_at>NOW()-INTERVAL $time", [$ip]);
    // Many phones can share one address, so these are generous for real people.
    if ($sent('15 MINUTE') >= 8) fail('Too many messages from this connection. Please wait 15 minutes or call us.', 429);
    if ($sent('1 DAY') >= 40) fail('Too many messages from this connection today. Please call us or use WhatsApp.', 429);
    foreach (['email' => $mail, 'phone' => $phone] as $col => $v)
        if (one("SELECT (SELECT COUNT(*) FROM enquiries WHERE $col=? AND created_at>NOW()-INTERVAL 1 DAY)+(SELECT COUNT(*) FROM messages WHERE $col=? AND created_at>NOW()-INTERVAL 1 DAY)", [$v, $v]) >= 6)
            fail('We already have several messages from you today, and our team will reply. If it is urgent, please call us or use WhatsApp.', 429);
}
function links(string $v): int { return preg_match_all('~https?://|www\.~i', $v); }
function post(string $event, string $to, string $subject, array $design, string $reply = ''): void {
    try { send_mail($to, $subject, $design, $reply); $ok = 'sent'; $why = null; }
    catch (RuntimeException $e) { $ok = 'failed'; $why = $e->getMessage(); error_log('Website email: ' . $why); log_it(null, "$event could not be sent", null, null, $why); }
    q("INSERT INTO notification_logs(channel,event_type,recipient,status,detail) VALUES('email',?,?,?,?)", [$event, $to, $ok, $why]);
}
const ALERTS_AN_HOUR = 30;
function alert_team(string $subject, array $facts, string $reply, string $words = '', string $page = ''): void {
    if (setting('email_notifications_enabled') !== '1' || !($to = setting('notification_email'))) return;
    // A flood must not fill the mailbox or use up its daily sending limit. Everything is still saved in the dashboard.
    $recent = (int) one("SELECT COUNT(*) FROM notification_logs WHERE event_type='email alert' AND created_at>NOW()-INTERVAL 1 HOUR");
    if ($recent > ALERTS_AN_HOUR) return;
    if ($recent === ALERTS_AN_HOUR) { post('email alert', $to, 'Many enquiries are arriving', mail_design(['title' => 'Many enquiries are arriving', 'text' => 'More than ' . ALERTS_AN_HOUR . " alerts were sent in the last hour, so email alerts are paused for a while. This can be spam.\n\nNothing is lost: every new enquiry and message is still saved in your dashboard.", 'button' => ['Open the dashboard', site_url() . '/dashboard/']])); return; }
    post('email alert', $to, $subject, mail_design(['title' => $subject, 'text' => 'This just arrived from your website.', 'facts' => $facts, 'quote' => ['Message', $words],
        'button' => [$page === 'comments' ? 'Open the dashboard' : 'Reply in the dashboard', site_url() . "/dashboard/#$page"], 'note' => $page === 'comments' ? null : 'Replies sent from the dashboard are kept with the enquiry. If you reply to this email instead, it goes straight to the customer and is not kept there.']), $reply);
}
// Anyone can type any address into a form, so a confirmation repeats none of the visitor's own words, and one address gets at most three a day.
function will_confirm(string $mail): bool {
    return setting('customer_confirmation_enabled') === '1' && one("SELECT COUNT(*) FROM notification_logs WHERE event_type='confirmation email' AND recipient=? AND created_at>NOW()-INTERVAL 1 DAY", [$mail]) < 3
        && one("SELECT COUNT(*) FROM notification_logs WHERE event_type='confirmation email' AND created_at>NOW()-INTERVAL 1 HOUR") < 30;
}
function confirm_customer(string $mail, string $name, array $facts): void {
    $hello = preg_match("~^[\p{L}\p{M}' -]{1,60}$~u", $name) ? $name : 'there';
    post('confirmation email', $mail, 'We received your enquiry' . (isset($facts['Reference']) ? " ({$facts['Reference']})" : ''), mail_design(['title' => 'We received your enquiry', 'hello' => $hello,
        'text' => "Thank you for contacting Isoko Agriconnect Ltd. Your enquiry reached us safely.\n\nOur team will read it and reply to this email address. If it is urgent, please call or send us a WhatsApp message.", 'facts' => $facts,
        'button' => ['Chat with us on WhatsApp', 'https://wa.me/' . COMPANY_WHATSAPP], 'sign' => true, 'note' => 'If you did not contact us, you can ignore this email.']), setting('notification_email'));
}

const ARTICLE = "SELECT id,category,slug,title,excerpt,featured_image AS image,image_caption,COALESCE(publish_at,created_at) AS published_at";
const LIVE = " FROM articles WHERE status='published' AND (publish_at IS NULL OR publish_at<=NOW())";

function handle(): array {
    global $later;
    $post = $_SERVER['REQUEST_METHOD'] === 'POST'; $a = ($post ? 'POST ' : 'GET ') . wanted('action');
    ready();
    switch ($a) {
        case 'GET public_products': return ['products' => q("SELECT id,category,slug,title,title AS name,description,image FROM products WHERE status='published' ORDER BY featured DESC,created_at DESC,id DESC")->fetchAll()];
        case 'GET public_articles':
            $c = wanted('category');
            return ['articles' => q(ARTICLE . LIVE . ($c !== '' ? ' AND category=?' : '') . ' ORDER BY published_at DESC,id DESC', $c !== '' ? [$c] : [])->fetchAll()];
        case 'GET public_article':
            $x = q(ARTICLE . ',content' . LIVE . ' AND slug=?', [wanted('slug')])->fetch() ?: fail('Article not found.', 404);
            q('UPDATE articles SET views=views+1,updated_at=updated_at WHERE id=?', [$x['id']]);
            $x['content'] = clean_html($x['content']);
            return ['article' => $x, 'more' => q(ARTICLE . LIVE . ' AND id<>? ORDER BY category=? DESC,published_at DESC LIMIT 6', [$x['id'], $x['category']])->fetchAll()];
        case 'GET public_comments': return ['comments' => q("SELECT name,comment,DATE_FORMAT(created_at,'%e %b %Y') AS created_at FROM article_comments WHERE article_id=? AND status='approved' ORDER BY id", [(int) wanted('article_id')])->fetchAll()];
        case 'GET public_testimonials': return ['testimonials' => q("SELECT name,role,quote,photo FROM testimonials WHERE status='published' ORDER BY featured DESC,sort_order,id DESC LIMIT 30")->fetchAll()];
        case 'GET public_partners': return ['partners' => q("SELECT name,logo,website FROM partners WHERE status='published' ORDER BY sort_order,id LIMIT 40")->fetchAll()];
        case 'GET public_content': return ['content' => q('SELECT page_key,section_key,field_key,field_type,field_value FROM site_content')->fetchAll()];
        case 'GET public_categories': return ['categories' => q('SELECT slug,title,caption,image FROM content_categories WHERE content_type=? ORDER BY sort_order', [wanted('type')])->fetchAll()];
        case 'GET settings_public': return ['ga4_measurement_id' => setting('ga4_measurement_id')];

        case 'POST public_comments':
            $in = body(); if (!empty($in['website'])) return []; // only robots fill in the hidden box
            $x = q('SELECT id,title' . LIVE . ' AND id=?', [(int) ($in['article_id'] ?? 0)])->fetch() ?: fail('This article is no longer available.', 404);
            $name = text($in, 'name', 'Name', 150, true); $mail = email($in); $words = text($in, 'comment', 'Comment', 2000, true);
            visitor_log('left a comment', 'comments', null, $name, 20);
            q('INSERT INTO article_comments(article_id,name,email,comment) VALUES(?,?,?,?)', [$x['id'], $name, $mail, $words]);
            $later = fn() => alert_team('New comment to approve', ['Article' => $x['title'], 'Name' => $name, 'Email' => $mail], $mail, $words, 'comments');
            return [];
        case 'GET form_pass': return ['pass' => new_pass(), 'work' => PASS_WORK, 'wait' => PASS_MIN_AGE];
        case 'POST submit':
            $in = body(); $product = ($in['kind'] ?? '') === 'product_enquiry';
            if (!empty($in['website'])) return ['reference' => 'IAC'];
            $name = text($in, 'name', 'Name', 150, true); $mail = email($in); $phone = text($in, 'phone', 'Phone', 60, true);
            if (!preg_match('~^[+\d][\d\s()./-]{6,}$~', $phone)) fail('That phone number does not look right.');
            if (links($name)) fail('Please write only your name in the name box.');
            // One at a time, so many sent at the same moment cannot slip past the limits. The database frees this when the request ends.
            if (!one("SELECT GET_LOCK(CONCAT('isoko-form-', LEFT(DATABASE(), 50)), 10)")) fail('The website is busy. Please try again in a moment.', 503);
            if (!$product) {
                $subject = text($in, 'subject', 'Subject', 190); $words = text($in, 'message', 'Message', 5000, true);
                if (links($words) > 2) fail('Please use no more than two website links in your message.');
                if (one('SELECT COUNT(*) FROM messages WHERE email=? AND message=? AND created_at>NOW()-INTERVAL 1 DAY', [$mail, $words])) fail('We already received this message, and our team will reply. You do not need to send it again.', 429);
                check_sender($mail, $phone); use_pass($in); log_it(null, 'sent a message', 'messages', null, $name);
                q('INSERT INTO messages(name,email,phone,subject,message) VALUES(?,?,?,?,?)', [$name, $mail, $phone, $subject ?: null, $words]);
                $sure = will_confirm($mail);
                $later = function () use ($name, $mail, $phone, $subject, $words, $sure) {
                    alert_team('New message from ' . $name, ['Name' => $name, 'Email' => $mail, 'Phone' => $phone, 'Subject' => $subject], $mail, $words, 'messages');
                    if ($sure) confirm_customer($mail, $name, []);
                };
                one("SELECT RELEASE_LOCK(CONCAT('isoko-form-', LEFT(DATABASE(), 50)))"); // before the slow emails
                return ['confirming' => $sure];
            }
            $x = q("SELECT id,title,category FROM products WHERE id=? AND status='published'", [(int) ($in['product_id'] ?? 0)])->fetch() ?: fail('This product is no longer available.', 404);
            $amount = text($in, 'quantity', 'Quantity', 120, true); $place = text($in, 'address', 'Address', 1000, true); $words = text($in, 'message', 'Message', 5000);
            if (links("$amount $place $words") > 2) fail('Please use no more than two website links in your enquiry.');
            if (one('SELECT COUNT(*) FROM enquiries WHERE email=? AND product_id=? AND quantity=? AND created_at>NOW()-INTERVAL 1 HOUR', [$mail, $x['id'], $amount])) fail('We already received this enquiry, and our team will reply. You do not need to send it again.', 429);
            check_sender($mail, $phone); use_pass($in);
            $ref = 'IAC-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            log_it(null, 'sent an enquiry', 'enquiries', null, "$name ($ref)");
            q('INSERT INTO enquiries(reference_no,product_id,product_name,category,name,email,phone,quantity,address,message) VALUES(?,?,?,?,?,?,?,?,?,?)', [$ref, $x['id'], $x['title'], $x['category'], $name, $mail, $phone, $amount, $place, $words ?: null]);
            $sure = will_confirm($mail);
            $later = function () use ($x, $ref, $amount, $name, $mail, $phone, $place, $words, $sure) {
                alert_team('New enquiry: ' . $x['title'], ['Reference' => $ref, 'Product' => $x['title'], 'Quantity' => $amount, 'Name' => $name, 'Email' => $mail, 'Phone' => $phone, 'Address' => $place], $mail, $words, 'enquiries');
                if ($sure) confirm_customer($mail, $name, ['Reference' => $ref, 'Product' => $x['title']]);
            };
            one("SELECT RELEASE_LOCK(CONCAT('isoko-form-', LEFT(DATABASE(), 50)))");
            return ['reference' => $ref, 'confirming' => $sure];
        case 'POST track':
            $in = body(); $key = $in['visitor_key'] ?? '';
            if (!is_string($key) || !preg_match('/^[a-f0-9-]{36}$/', $key) || preg_match('/bot|crawl|spider|slurp|preview/i', $_SERVER['HTTP_USER_AGENT'] ?? '')) return [];
            $cut = fn($k, $n) => is_string($in[$k] ?? null) ? mb_substr($in[$k], 0, $n) : '';
            $path = '/' . ltrim(basename($cut('path', 255)), '/'); if (!preg_match('~^/([\w-]+\.html)?$~', $path)) return [];
            q('INSERT INTO visitors(visitor_key,first_seen,last_seen) VALUES(?,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_seen=NOW()', [$key]);
            $id = one('SELECT id FROM visitors WHERE visitor_key=?', [$key]);
            if (one('SELECT COUNT(*) FROM page_views WHERE visitor_id=? AND created_at>NOW()-INTERVAL 1 HOUR', [$id]) >= 200) return [];
            q('INSERT INTO page_views(visitor_id,page_path,page_title,referrer,device) VALUES(?,?,?,?,?)', [$id, $path, $cut('title', 255), $cut('referrer', 500), $cut('device', 30)]);
            // Now and then, forget visits older than a year.
            if (random_int(1, 200) === 1) $later = function () { q('DELETE FROM visitors WHERE last_seen<NOW()-INTERVAL 1 YEAR'); q('DELETE FROM page_views WHERE created_at<NOW()-INTERVAL 1 YEAR'); };
            return [];
    }
    fail('Unknown request.', 404);
}

$later = null;
try { $out = ['ok' => true] + handle(); }
catch (Fail $e) { http_response_code($e->getCode()); $out = ['ok' => false, 'error' => $e->getMessage()]; }
catch (Throwable $e) { error_log('Website: ' . $e); http_response_code(500); $out = ['ok' => false, 'error' => 'Something went wrong. Please try again, or call us.']; }
$json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
if ($later && $out['ok']) answer_then($json, $later); else echo $json;
