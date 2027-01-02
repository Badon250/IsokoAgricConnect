<?php
// Sends the dashboard's emails. Uses the mailbox set in the private settings file, or the server's own mail if none is set.
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'mail.php') { http_response_code(404); exit; }

function site_url(): string { return rtrim((string) (config()['base_url'] ?? ''), '/'); }

const COMPANY_PHONE = '+250 788 600 498';
const COMPANY_WHATSAPP = '250788600498';
const SIGNATURE_NAME = 'Isoko Agriconnect Ltd';

// Builds one designed email. Returns the plain text version and the HTML version, so it can be read everywhere.
// $m: title, hello, text, facts [label => value], quote [label, words], button [label, address], sign (true adds the company signature), note. Everything is escaped here.
function mail_design(array $m): array {
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); $lines = fn($v) => nl2br($e($v), false);
    $url = site_url(); $font = "font-family:'DM Sans',Arial,Helvetica,sans-serif"; $p = "margin:0 0 18px;$font;font-size:16px;line-height:1.6;color:#16241c";
    $facts = array_filter($m['facts'] ?? [], fn($v) => trim((string) $v) !== '');

    $text = (isset($m['hello']) ? "Hello {$m['hello']},\n\n" : '') . $m['text'] . "\n";
    $site = preg_replace('~^https?://~', '', $url); $signed = !empty($m['sign']);
    $sign = $signed ? "\n" . SIGNATURE_NAME . "\nWebsite: $url\nTelephone: " . COMPANY_PHONE . "\n" : '';
    if (!isset($m['button'])) $text .= $sign; // a button belongs to the message, so the signature comes after it
    if ($facts) { $text .= "\n"; foreach ($facts as $k => $v) $text .= "$k: $v\n"; }
    if (!empty($m['quote'][1])) $text .= "\n{$m['quote'][0]}:\n" . preg_replace('~^~m', '> ', $m['quote'][1]) . "\n";
    if (isset($m['button'])) $text .= "\n{$m['button'][0]}: {$m['button'][1]}\n$sign";
    if (isset($m['note'])) $text .= "\n{$m['note']}\n";
    $text .= "\n--\nIsoko Agriconnect Ltd. Connecting Farmers to Markets\n" . ($signed ? '' : 'Phone: ' . COMPANY_PHONE . "\n$url\n") . "WhatsApp: https://wa.me/" . COMPANY_WHATSAPP . "\n";

    $body = '<h1 style="margin:0 0 18px;' . $font . ';font-size:25px;line-height:1.25;font-weight:700;color:#123f2c">' . $e($m['title']) . '</h1>';
    if (isset($m['hello'])) $body .= "<p style=\"$p\">Hello " . $e($m['hello']) . ',</p>';
    $body .= "<p style=\"$p\">" . $lines($m['text']) . '</p>';
    $soft = 'color:#59675e;text-decoration:none;font-weight:300;font-style:italic';
    $sign = $signed ? "<table role=\"presentation\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin:4px 0 24px\"><tr><td style=\"padding:2px 0 2px 16px;border-left:3px solid #f5b400;$font;font-size:15px;line-height:1.7;$soft\">"
        . '<strong style="font-size:18px;font-weight:700;font-style:normal;color:#123f2c">' . SIGNATURE_NAME . '</strong><br>Website: <a href="' . $e($url) . "\" style=\"$soft\">" . $e($site) . '</a><br>Telephone: <a href="tel:' . str_replace(' ', '', COMPANY_PHONE) . "\" style=\"$soft\">" . COMPANY_PHONE . '</a></td></tr></table>' : '';
    if (!isset($m['button'])) $body .= $sign;
    if ($facts) {
        $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 24px;border-collapse:separate;background:#eef5e8;border:1px solid #cfe0c3;border-radius:14px"><tr><td style="padding:10px 20px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
        $n = 0; foreach ($facts as $k => $v) { $line = $n++ ? 'border-top:1px solid #d9e7cf;' : ''; $body .= "<tr><td valign=\"top\" width=\"32%\" style=\"{$line}padding:10px 12px 10px 0;$font;font-size:14px;line-height:1.5;color:#59675e\">" . $e($k) . "</td><td valign=\"top\" style=\"{$line}padding:10px 0;$font;font-size:15px;line-height:1.5;font-weight:600;color:#16241c;word-break:break-word\">" . $lines($v) . '</td></tr>'; }
        $body .= '</table></td></tr></table>';
    }
    if (!empty($m['quote'][1])) $body .= "<p style=\"margin:0 0 8px;$font;font-size:14px;color:#59675e\">" . $e($m['quote'][0]) . '</p><div style="margin:0 0 24px;padding:4px 0 4px 16px;border-left:4px solid #f5b400;' . $font . ';font-size:15px;line-height:1.6;color:#3d4c43;word-break:break-word">' . $lines($m['quote'][1]) . '</div>';
    if (isset($m['button'])) $body .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 24px"><tr><td bgcolor="#123f2c" style="border-radius:12px"><a href="' . $e($m['button'][1]) . "\" style=\"display:inline-block;padding:14px 26px;$font;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none\">" . $e($m['button'][0]) . '</a></td></tr></table>' . $sign;
    if (isset($m['note'])) $body .= "<p style=\"margin:0;$font;font-size:14px;line-height:1.6;color:#59675e\">" . $lines($m['note']) . '</p>';

    $a = 'color:#236b49;text-decoration:underline';
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>' . $e($m['title']) . '</title></head><body style="margin:0;padding:0;background:#f0f4ec">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f0f4ec"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;border-collapse:separate;background:#ffffff;border-radius:18px;overflow:hidden">'
        . '<tr><td bgcolor="#123f2c" style="padding:20px 28px;border-bottom:5px solid #f5b400"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="padding-right:14px"><img src="' . $e("$url/assets/email-logo.jpg") . '" width="52" height="52" alt="" style="display:block;border:0;border-radius:50%"></td>'
        . "<td style=\"$font;font-size:19px;line-height:1.3;font-weight:700;color:#ffffff\">Isoko Agriconnect Ltd<br><span style=\"font-size:13px;font-weight:400;color:#cfdfd4\">Connecting Farmers to Markets</span></td></tr></table></td></tr>"
        . '<tr><td style="padding:32px 28px 30px">' . $body . '</td></tr>'
        . "<tr><td bgcolor=\"#f7f9f4\" style=\"padding:20px 28px;border-top:1px solid #e1e7df;$font;font-size:13px;line-height:1.7;color:#59675e\"><strong style=\"color:#123f2c\">Isoko Agriconnect Ltd</strong><br>" . ($signed ? "Connecting Farmers to Markets &nbsp;|&nbsp; <a href=\"https://wa.me/" . COMPANY_WHATSAPP . "\" style=\"$a\">WhatsApp</a>" : "Call <a href=\"tel:" . str_replace(' ', '', COMPANY_PHONE) . "\" style=\"$a\">" . COMPANY_PHONE . "</a> &nbsp;|&nbsp; <a href=\"https://wa.me/" . COMPANY_WHATSAPP . "\" style=\"$a\">WhatsApp</a> &nbsp;|&nbsp; <a href=\"" . $e($url) . "\" style=\"$a\">" . $e($site) . '</a>') . '</td></tr>'
        . '</table></td></tr></table></body></html>';
    return ['text' => $text, 'html' => $html];
}

// Throws RuntimeException with the real reason when it fails.
// $text is plain words, or what mail_design() returns. $auto marks emails that no person wrote.
function send_mail(string $to, string $subject, string|array $text, string $reply = '', bool $auto = true): void {
    $c = config();
    $user = trim((string) ($c['smtp_user'] ?? '')); $pass = (string) ($c['smtp_pass'] ?? '');
    $smtp = $user !== '' && $pass !== '' && !str_starts_with($user, 'PUT_') && !str_starts_with($pass, 'PUT_');
    $domain = preg_replace('~^www\.~', '', (string) parse_url(site_url(), PHP_URL_HOST)) ?: 'localhost';
    $from = $smtp ? $user : "noreply@$domain";
    foreach ([$to, $from] as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('The sender or receiver address is not valid.');
    $head = ["From: Isoko Agriconnect Ltd <$from>", 'MIME-Version: 1.0'];
    if ($auto) $head[] = 'Auto-Submitted: auto-generated';
    if (filter_var($reply, FILTER_VALIDATE_EMAIL)) $head[] = "Reply-To: <$reply>";
    // Spam filters distrust text they cannot read directly, so plain subjects stay plain and the body is quoted-printable, not base64.
    $subject = trim((string) preg_replace('~[\s\x00-\x1f\x7f]+~', ' ', $subject));
    if (preg_match('~[^\x20-\x7e]|=\?~', $subject)) $subject = implode("\r\n ", array_map(fn($part) => '=?UTF-8?B?' . base64_encode($part) . '?=', mb_str_split($subject, 10, 'UTF-8')));
    $pack = fn($t) => quoted_printable_encode((string) preg_replace('~\r\n|\r|\n~', "\r\n", $t));
    if (is_array($text)) {
        $mark = 'isoko-' . bin2hex(random_bytes(12)); $head[] = "Content-Type: multipart/alternative; boundary=\"$mark\""; $body = '';
        foreach (['plain' => $text['text'], 'html' => $text['html']] as $type => $t) $body .= "--$mark\r\nContent-Type: text/$type; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . $pack($t) . "\r\n";
        $body .= "--$mark--\r\n";
    } else { array_push($head, 'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: quoted-printable'); $body = $pack($text); }
    if (!$smtp) {
        if (!@mail($to, $subject, $body, implode("\r\n", $head), '-f' . $from)) throw new RuntimeException('The server did not accept the email. Add a mailbox in the private settings file.');
        return;
    }
    $host = (string) ($c['smtp_host'] ?? 'smtp.hostinger.com'); $port = (int) ($c['smtp_port'] ?? 465);
    $s = @stream_socket_client(($port === 465 ? 'ssl' : 'tcp') . "://$host:$port", $no, $err, 12, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['peer_name' => $host]]));
    if (!$s) throw new RuntimeException("Could not connect to $host on port $port.");
    stream_set_timeout($s, 12);
    $say = function (?string $line, int $want, string $step) use ($s): void {
        if ($line !== null) fwrite($s, $line . "\r\n");
        do { $r = fgets($s, 1024); } while ($r !== false && ($r[3] ?? '') === '-');
        if ($r === false || (int) $r !== $want) throw new RuntimeException($step . ($r ? ' (' . trim(substr($r, 0, 160)) . ')' : ''));
    };
    try {
        $say(null, 220, 'The mail server did not answer.'); $say("EHLO $domain", 250, 'The mail server refused the connection.');
        if ($port !== 465) {
            $say('STARTTLS', 220, 'The mail server does not offer a secure connection on this port. Use port 465.');
            if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('A secure connection to the mail server could not be made.');
            $say("EHLO $domain", 250, 'The mail server refused the connection.');
        }
        $say('AUTH LOGIN', 334, 'The mail server did not ask for a password.'); $say(base64_encode($user), 334, 'The mailbox address was refused.');
        $say(base64_encode($pass), 235, 'The mailbox address or password is wrong.');
        $say("MAIL FROM:<$from>", 250, 'The sender was refused.'); $say("RCPT TO:<$to>", 250, 'The receiver was refused.'); $say('DATA', 354, 'The message was refused.');
        $head = [...$head, "To: <$to>", "Subject: $subject", 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>"];
        $body = preg_replace('~^\.~m', '..', rtrim($body, "\r\n")); // a line that starts with a dot would end the message early
        $say(implode("\r\n", $head) . "\r\n\r\n" . $body . "\r\n.", 250, 'The message was refused.');
        fwrite($s, "QUIT\r\n");
    } finally { fclose($s); }
}
