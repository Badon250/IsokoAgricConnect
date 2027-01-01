<?php
// Sends the dashboard's emails. Uses the mailbox set in the private settings file, or the server's own mail if none is set.
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'mail.php') { http_response_code(404); exit; }

function site_url(): string { return rtrim((string) (config()['base_url'] ?? ''), '/'); }

// Throws RuntimeException with the real reason when it fails.
function send_mail(string $to, string $subject, string $text, string $reply = ''): void {
    $c = config();
    $user = trim((string) ($c['smtp_user'] ?? '')); $pass = (string) ($c['smtp_pass'] ?? '');
    $smtp = $user !== '' && $pass !== '' && !str_starts_with($user, 'PUT_') && !str_starts_with($pass, 'PUT_');
    $domain = preg_replace('~^www\.~', '', (string) parse_url(site_url(), PHP_URL_HOST)) ?: 'localhost';
    $from = $smtp ? $user : "noreply@$domain";
    foreach ([$to, $from] as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('The sender or receiver address is not valid.');
    $head = ["From: IsokoAgriconnect <$from>", 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: base64', 'Auto-Submitted: auto-generated'];
    if (filter_var($reply, FILTER_VALIDATE_EMAIL)) $head[] = "Reply-To: <$reply>";
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?='; $body = chunk_split(base64_encode($text));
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
        $say(implode("\r\n", $head) . "\r\n\r\n" . $body . '.', 250, 'The message was refused.');
        fwrite($s, "QUIT\r\n");
    } finally { fclose($s); }
}
