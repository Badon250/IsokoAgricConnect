<?php
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data: blob:; style-src 'self' https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; font-src https://fonts.gstatic.com; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
$v = fn($f) => $f . '?v=' . filemtime(__DIR__ . '/' . $f);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Dashboard | IsokoAgriconnect</title>
<link rel="icon" type="image/jpeg" href="../assets/isoko-icon.jpg">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap">
<link rel="stylesheet" href="<?= $v('app.css') ?>">
</head>
<body>
<div id="app"><p class="boot">Opening the dashboard…</p></div>
<div id="toast" role="status" aria-live="polite"></div>
<noscript><p class="boot">Please turn on JavaScript to use the dashboard.</p></noscript>
<script src="<?= $v('icons.js') ?>"></script>
<script src="<?= $v('app.js') ?>"></script>
</body>
</html>
