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
function post(string $event, string $to, string $subject, array $design, string $reply = ''): void {
    try { send_mail($to, $subject, $design, $reply); $ok = 'sent'; $why = null; }
    catch (RuntimeException $e) { $ok = 'failed'; $why = $e->getMessage(); error_log('Website email: ' . $why); log_it(null, "$event could not be sent", null, null, $why); }
    q("INSERT INTO notification_logs(channel,event_type,recipient,status,detail) VALUES('email',?,?,?,?)", [$event, $to, $ok, $why]);
}
function alert_team(string $subject, array $facts, string $reply, string $words = '', string $page = ''): void {
    if (setting('email_notifications_enabled') !== '1' || !($to = setting('notification_email'))) return;
    post('email alert', $to, $subject, mail_design(['title' => $subject, 'text' => 'This just arrived from your website.', 'facts' => $facts, 'quote' => ['Message', $words],
        'button' => [$page === 'comments' ? 'Open the dashboard' : 'Reply in the dashboard', site_url() . "/dashboard/#$page"], 'note' => $page === 'comments' ? null : 'Replies sent from the dashboard are kept with the enquiry. If you reply to this email instead, it goes straight to the customer and is not kept there.']), $reply);
}
// Anyone can type any address into a form, so a confirmation repeats none of the visitor's own words, and one address gets at most three a day.
function will_confirm(string $mail): bool {
    return setting('customer_confirmation_enabled') === '1' && one("SELECT COUNT(*) FROM notification_logs WHERE event_type='confirmation email' AND recipient=? AND created_at>NOW()-INTERVAL 1 DAY", [$mail]) < 3;
}
function confirm_customer(string $mail, string $name, array $facts): void {
    $hello = preg_match("~^[\p{L}\p{M}' -]{1,60}$~u", $name) ? $name : 'there';
    post('confirmation email', $mail, 'We received your enquiry' . (isset($facts['Reference']) ? " ({$facts['Reference']})" : ''), mail_design(['title' => 'We received your enquiry', 'hello' => $hello,
        'text' => "Thank you for contacting IsokoAgriconnect. Your enquiry reached us safely.\n\nOur team will read it and reply to this email address. If it is urgent, please call or send us a WhatsApp message.", 'facts' => $facts,
        'button' => ['Chat with us on WhatsApp', 'https://wa.me/' . COMPANY_WHATSAPP], 'note' => 'If you did not contact us, you can ignore this email.']), setting('notification_email'));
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
        case 'POST submit':
            $in = body(); $product = ($in['kind'] ?? '') === 'product_enquiry';
            if (!empty($in['website'])) return ['reference' => 'IAC'];
            $name = text($in, 'name', 'Name', 150, true); $mail = email($in); $phone = text($in, 'phone', 'Phone', 60, true);
            if (!preg_match('~^[+\d][\d\s()./-]{6,}$~', $phone)) fail('That phone number does not look right.');
            if (!$product) {
                $subject = text($in, 'subject', 'Subject', 190); $words = text($in, 'message', 'Message', 5000, true);
                visitor_log('sent a message', 'messages', null, $name, 20);
                q('INSERT INTO messages(name,email,phone,subject,message) VALUES(?,?,?,?,?)', [$name, $mail, $phone, $subject ?: null, $words]);
                $sure = will_confirm($mail);
                $later = function () use ($name, $mail, $phone, $subject, $words, $sure) {
                    alert_team('New message from ' . $name, ['Name' => $name, 'Email' => $mail, 'Phone' => $phone, 'Subject' => $subject], $mail, $words, 'messages');
                    if ($sure) confirm_customer($mail, $name, []);
                };
                return ['confirming' => $sure];
            }
            $x = q("SELECT id,title,category FROM products WHERE id=? AND status='published'", [(int) ($in['product_id'] ?? 0)])->fetch() ?: fail('This product is no longer available.', 404);
            $amount = text($in, 'quantity', 'Quantity', 120, true); $place = text($in, 'address', 'Address', 1000, true); $words = text($in, 'message', 'Message', 5000);
            $ref = 'IAC-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            visitor_log('sent an enquiry', 'enquiries', null, "$name ($ref)", 20);
            q('INSERT INTO enquiries(reference_no,product_id,product_name,category,name,email,phone,quantity,address,message) VALUES(?,?,?,?,?,?,?,?,?,?)', [$ref, $x['id'], $x['title'], $x['category'], $name, $mail, $phone, $amount, $place, $words ?: null]);
            $sure = will_confirm($mail);
            $later = function () use ($x, $ref, $amount, $name, $mail, $phone, $place, $words, $sure) {
                alert_team('New enquiry: ' . $x['title'], ['Reference' => $ref, 'Product' => $x['title'], 'Quantity' => $amount, 'Name' => $name, 'Email' => $mail, 'Phone' => $phone, 'Address' => $place], $mail, $words, 'enquiries');
                if ($sure) confirm_customer($mail, $name, ['Reference' => $ref, 'Product' => $x['title']]);
            };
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
