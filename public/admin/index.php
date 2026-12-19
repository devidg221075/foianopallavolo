<?php
// Backoffice Foiano Pallavolo: gestione della galleria fotografica.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");
$v = @filemtime(__DIR__ . '/assets/admin.js') ?: 1;
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Backoffice galleria · Foiano Pallavolo</title>
<link rel="icon" href="/assets/giglio-rosso.png" type="image/png">
<link rel="stylesheet" href="assets/admin.css?v=<?= $v ?>">
</head>
<body>
<div id="app"><p class="caricamento">Caricamento…</p></div>
<script src="assets/admin.js?v=<?= $v ?>" defer></script>
</body>
</html>
