<?php
// Contatore di visite del sito: senza cookie, senza dati personali.
// Conta le visite per giorno e per pagina; i "visitatori" sono contati con un codice anonimo che cambia ogni giorno
// (non si può risalire alla persona né seguirla da un giorno all'altro). I dati restano sul tuo server.
declare(strict_types=1);
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$dir = dirname(__DIR__) . '/admin/dati';
if (!is_dir($dir) || !is_writable($dir)) {
    http_response_code(204);
    exit;
}
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse|curl|wget|python|monitor/i', $ua)) {
    http_response_code(204);
    exit;
}
$corpo = json_decode((string)file_get_contents('php://input', false, null, 0, 600), true);
$p = is_array($corpo) ? (string)($corpo['p'] ?? '/') : '/';
$p = strtok($p, '?#') ?: '/';
$p = preg_replace('#/index(\.html)?$#', '/', $p) ?? '/';
if (!preg_match('#^/[a-z0-9\-_/.]{0,80}$#i', $p)) {
    http_response_code(204);
    exit;
}
$mobile = preg_match('/Mobi|Android|iPhone|iPad/i', $ua) === 1;
$oggi = date('Y-m-d');
$file = $dir . '/statistiche.json';
$fp = @fopen($file, 'c+');
if (!$fp) {
    http_response_code(204);
    exit;
}
flock($fp, LOCK_EX);
$d = json_decode((string)stream_get_contents($fp), true);
if (!is_array($d)) {
    $d = [];
}
$d += ['sale' => bin2hex(random_bytes(8)), 'giorni' => []];
$g = $d['giorni'][$oggi] ?? ['visite' => 0, 'mobile' => 0, 'pagine' => [], 'uniq' => []];
$g['visite']++;
$g['mobile'] += $mobile ? 1 : 0;
if (isset($g['pagine'][$p]) || count($g['pagine']) < 60) {
    $g['pagine'][$p] = ($g['pagine'][$p] ?? 0) + 1;
}
$codice = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $ua . '|' . $oggi . '|' . $d['sale']), 0, 10);
if (count($g['uniq']) < 20000 && !in_array($codice, $g['uniq'], true)) {
    $g['uniq'][] = $codice;
}
$d['giorni'][$oggi] = $g;
ksort($d['giorni']);
foreach (array_slice(array_keys($d['giorni']), 0, max(0, count($d['giorni']) - 120)) as $vecchio) {
    unset($d['giorni'][$vecchio]);
}
// i codici dei giorni passati non servono più: restano solo i conteggi
foreach ($d['giorni'] as $giorno => &$x) {
    if ($giorno !== $oggi && isset($x['uniq']) && is_array($x['uniq'])) {
        $x['visitatori'] = count($x['uniq']);
        unset($x['uniq']);
    }
}
unset($x);
ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($d));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);
http_response_code(204);
