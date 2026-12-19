<?php
// Backoffice Foiano Pallavolo - funzioni comuni.
// Tutto quello che il backoffice scrive sta FUORI dallo ZIP del sito, così pubblicare una nuova versione non lo cancella:
//   admin/dati/               dati privati (utenti, archivio album, file temporanei)  -> protetta da .htaccess
//   galleria-dati/albums.json elenco pubblico degli album creati dal backoffice
//   assets/galleria-extra/    foto degli album creati dal backoffice

declare(strict_types=1);

define('ADMIN_DIR', __DIR__);
define('SITE_ROOT', dirname(__DIR__));
define('DATI', ADMIN_DIR . '/dati');
define('PUBLIC_JSON_DIR', SITE_ROOT . '/galleria-dati');
define('FOTO_DIR', SITE_ROOT . '/assets/galleria-extra');
define('CALENDARIO_DIR', SITE_ROOT . '/calendario-dati');
define('SITE_URL', 'https://www.foianopallavolo.it');

const CATEGORIE = [
    'formazione' => 'Formazione',
    'squadre' => 'Squadre',
    'partite' => 'Partite',
    'eventi' => 'Eventi e feste',
    'storia' => 'Dal 1976',
];

// Squadre del club a cui si riferiscono le foto (per raggruppare le partite).
const SQUADRE = [
    'serie-c-maschile' => 'Serie C maschile',
    'prima-divisione-femminile' => 'Prima Divisione femminile',
    'giovanili-maschili' => 'Giovanili maschili',
    'giovanili-femminili' => 'Giovanili femminili',
    'minivolley' => 'Minivolley',
    'altro' => 'Altra squadra',
];

function assicura_cartelle(): void
{
    foreach ([DATI, DATI . '/tmp', PUBLIC_JSON_DIR, FOTO_DIR, CALENDARIO_DIR] as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
    }
    foreach ([DATI, DATI . '/tmp'] as $d) {
        if (is_dir($d) && !is_file($d . '/.htaccess')) {
            @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($d . '/index.html', '');
        }
    }
}

// ---------- lettura/scrittura JSON con blocco del file ----------
function leggi_json(string $file, $default)
{
    if (!is_file($file)) {
        return $default;
    }
    $h = fopen($file, 'rb');
    if (!$h) {
        return $default;
    }
    flock($h, LOCK_SH);
    $txt = stream_get_contents($h);
    flock($h, LOCK_UN);
    fclose($h);
    $dati = json_decode((string)$txt, true);
    return $dati === null ? $default : $dati;
}

function scrivi_json(string $file, $dati): void
{
    $tmp = $file . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    @chmod($tmp, 0644);
    rename($tmp, $file);
}

// Modifica l'archivio album in modo "atomico": $fn riceve l'array e lo modifica per riferimento.
function modifica_archivio(callable $fn)
{
    assicura_cartelle();
    $lock = fopen(DATI . '/archivio.lock', 'c');
    flock($lock, LOCK_EX);
    $archivio = leggi_json(DATI . '/albums.json', ['albums' => []]);
    $ris = $fn($archivio);
    scrivi_json(DATI . '/albums.json', $archivio);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $ris;
}

function leggi_archivio(): array
{
    return leggi_json(DATI . '/albums.json', ['albums' => []]);
}

// ---------- pubblicazione: elenco pubblico per il sito + sitemap ----------
function pubblica_elenco(): void
{
    $archivio = leggi_archivio();
    $pub = [];
    $urls = [];
    foreach ($archivio['albums'] as $a) {
        if (empty($a['published']) || ($a['status'] ?? '') !== 'ready' || empty($a['photos'])) {
            continue;
        }
        $pub[] = [
            'id' => $a['id'],
            'title' => $a['title'],
            'category' => $a['category'],
            'date' => $a['date'] ?? '',
            'matchDate' => $a['matchDate'] ?? '',
            'year' => $a['year'] ?? '',
            'type' => $a['type'] ?? 'album',
            'home' => $a['home'] ?? '',
            'away' => $a['away'] ?? '',
            'competition' => $a['competition'] ?? '',
            'team' => $a['team'] ?? '',
            'description' => $a['description'] ?? '',
            'cover' => $a['cover'],
            'rowHeight' => 240,
            'base' => '/assets/galleria-extra/' . $a['id'] . '/',
            'photos' => array_map(fn($p) => ['file' => $p['file'], 'width' => $p['width'], 'height' => $p['height']], $a['photos']),
        ];
        $urls[] = SITE_URL . '/galleria.html?album=' . $a['id'];
    }
    scrivi_json(PUBLIC_JSON_DIR . '/albums.json', ['updated' => date('c'), 'albums' => $pub]);
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= '  <url><loc>' . htmlspecialchars($u, ENT_XML1) . "</loc></url>\n";
    }
    file_put_contents(PUBLIC_JSON_DIR . '/sitemap-album.xml', $xml . "</urlset>\n");
    @chmod(PUBLIC_JSON_DIR . '/albums.json', 0644);
    @chmod(PUBLIC_JSON_DIR . '/sitemap-album.xml', 0644);
}

// ---------- utenti e sessione ----------
function avvia_sessione(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('fp_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
}

function utenti(): array
{
    return leggi_json(DATI . '/utenti.json', ['utenti' => []])['utenti'];
}

function salva_utenti(array $lista): void
{
    assicura_cartelle();
    scrivi_json(DATI . '/utenti.json', ['utenti' => array_values($lista)]);
}

function utente_corrente(): ?array
{
    if (empty($_SESSION['utente'])) {
        return null;
    }
    foreach (utenti() as $u) {
        if ($u['email'] === $_SESSION['utente']) {
            return $u;
        }
    }
    return null;
}

const PASSWORD_MIN = 12;

function ip_client(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0';
}

// Limite ai tentativi di accesso: 6 errori in 15 minuti per indirizzo IP.
function accesso_bloccato(): bool
{
    $f = leggi_json(DATI . '/tentativi.json', []);
    $adesso = time();
    $t = array_filter($f[ip_client()] ?? [], fn($x) => $x > $adesso - 900);
    return count($t) >= 6;
}

function registra_tentativo(bool $riuscito): void
{
    assicura_cartelle();
    $f = leggi_json(DATI . '/tentativi.json', []);
    $adesso = time();
    foreach ($f as $ip => $lista) {
        $f[$ip] = array_values(array_filter($lista, fn($x) => $x > $adesso - 900));
        if (!$f[$ip]) {
            unset($f[$ip]);
        }
    }
    if ($riuscito) {
        unset($f[ip_client()]);
    } else {
        $f[ip_client()][] = $adesso;
    }
    scrivi_json(DATI . '/tentativi.json', $f);
}

function codice_installazione(): string
{
    assicura_cartelle();
    $f = DATI . '/codice-installazione.txt';
    if (!is_file($f)) {
        file_put_contents($f, bin2hex(random_bytes(6)) . "\n");
    }
    return trim((string)file_get_contents($f));
}

// ---------- partite ----------
const MESI = ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

function data_italiana(string $iso): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
        return '';
    }
    return (int)$m[3] . ' ' . MESI[(int)$m[2]] . ' ' . $m[1];
}

// Titolo, data e descrizione di una partita a partire da squadre e data.
function testi_partita(array $a): array
{
    $titolo = trim($a['home']) . ' – ' . trim($a['away']);
    $data = data_italiana($a['matchDate']);
    $comp = trim($a['competition'] ?? '');
    $desc = 'Le foto della partita tra ' . trim($a['home']) . ' e ' . trim($a['away']) . ', giocata il ' . $data . '.';
    if ($comp !== '') {
        $desc = $comp . '. ' . 'Le foto della partita tra ' . trim($a['home']) . ' e ' . trim($a['away']) . ', giocata il ' . $data . '.';
    }
    return [$titolo, $data, $desc];
}

// ---------- varie ----------
function slug(string $s): string
{
    $s = strtr(mb_strtolower($s, 'UTF-8'), ['à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', '–' => '-', '—' => '-']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-') ?: 'album';
}

function rimuovi_cartella(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

function funzione_disponibile(string $nome): bool
{
    if (!function_exists($nome)) {
        return false;
    }
    $disabilitate = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array($nome, $disabilitate, true);
}

function php_cli(): ?string
{
    $candidati = [
        '/usr/local/bin/php', '/usr/bin/php', PHP_BINDIR . '/php',
        '/opt/cpanel/ea-php84/root/usr/bin/php', '/opt/cpanel/ea-php83/root/usr/bin/php',
        '/opt/cpanel/ea-php82/root/usr/bin/php', '/opt/cpanel/ea-php81/root/usr/bin/php',
    ];
    foreach ($candidati as $c) {
        if (@is_executable($c)) {
            // deve essere la versione "cli", non php-cgi/fpm
            $out = funzione_disponibile('shell_exec') ? @shell_exec(escapeshellarg($c) . ' -r "echo PHP_SAPI;" 2>/dev/null') : null;
            if ($out === 'cli') {
                return $c;
            }
        }
    }
    return null;
}

function diagnostica(): array
{
    $liberi = @disk_free_space(SITE_ROOT);
    return [
        'php' => PHP_VERSION,
        'memory_limit' => ini_get('memory_limit'),
        'max_execution_time' => ini_get('max_execution_time'),
        'gd_webp' => function_exists('imagewebp'),
        'imagick' => class_exists('Imagick'),
        'zip' => class_exists('ZipArchive'),
        'curl' => function_exists('curl_init'),
        'exec' => funzione_disponibile('exec'),
        'php_cli' => php_cli(),
        'scrivibile' => is_writable(FOTO_DIR) && is_writable(PUBLIC_JSON_DIR) && is_writable(DATI),
        'spazio_libero_gb' => $liberi === false ? null : round($liberi / 1073741824, 1),
    ];
}

// ---------- registro delle attività e novità del sito ----------
// attivita.json: chi ha fatto cosa e quando (ultime 3000 voci). novita.json: versioni del sito caricate a mano
// (lo ZIP del sito contiene sempre la propria copia di novita.json, che compare nel registro "Novità del sito").
function registra_attivita(string $azione, string $dettaglio = '', ?string $chi = null): void
{
    assicura_cartelle();
    if ($chi === null) {
        $u = utente_corrente();
        $chi = $u ? $u['nome'] : 'Sistema';
    }
    $lock = fopen(DATI . '/attivita.lock', 'c');
    flock($lock, LOCK_EX);
    $f = leggi_json(DATI . '/attivita.json', ['voci' => []]);
    array_unshift($f['voci'], ['quando' => date('c'), 'chi' => $chi, 'azione' => $azione, 'dettaglio' => mb_substr($dettaglio, 0, 300)]);
    $f['voci'] = array_slice($f['voci'], 0, 3000);
    scrivi_json(DATI . '/attivita.json', $f);
    flock($lock, LOCK_UN);
    fclose($lock);
}

function elenco_attivita(int $max = 200): array
{
    return array_slice(leggi_json(DATI . '/attivita.json', ['voci' => []])['voci'], 0, $max);
}

function novita_sito(): array
{
    return leggi_json(ADMIN_DIR . '/novita.json', ['versione' => '', 'voci' => []]);
}

// Se è stata caricata a mano una versione nuova del sito (novita.json cambiata), lo scrive nel registro.
function controlla_nuova_versione(): void
{
    $n = novita_sito();
    $attuale = (string)($n['versione'] ?? '');
    if ($attuale === '') {
        return;
    }
    assicura_cartelle();
    $file = DATI . '/versione.txt';
    $vista = is_file($file) ? trim((string)file_get_contents($file)) : '';
    if ($vista !== $attuale) {
        $prima = $n['voci'][0] ?? [];
        registra_attivita($vista === '' ? 'Backoffice installato' : 'Nuova versione del sito caricata', 'Versione ' . $attuale . (isset($prima['titolo']) ? ' — ' . $prima['titolo'] : ''), 'Amministratore del sito (caricamento file)');
        file_put_contents($file, $attuale . "\n");
    }
}


// ---------- calendario e risultati inseriti a mano ----------
// Squadre del sito a cui si riferiscono le partite (stesso id usato dalle pagine pubbliche).
const SQUADRE_GARE = [
    'c' => 'Serie C maschile',
    'f' => 'Prima Divisione femminile',
    'gm' => 'Giovanili maschili',
    'gf' => 'Giovanili femminili',
    'mini' => 'Minivolley',
];

function leggi_partite(): array
{
    $file = DATI . '/partite.json';
    if (!is_file($file)) {
        // Prima volta: parte dalle gare già presenti nel sito (file partite-iniziali.json).
        $iniziali = leggi_json(ADMIN_DIR . '/partite-iniziali.json', []);
        scrivi_json($file, ['partite' => $iniziali]);
    }
    $d = leggi_json($file, ['partite' => []]);
    return $d['partite'] ?? [];
}

function modifica_partite(callable $fn)
{
    assicura_cartelle();
    $lock = fopen(DATI . '/partite.lock', 'c');
    flock($lock, LOCK_EX);
    $lista = leggi_partite();
    $ris = $fn($lista);
    usort($lista, fn($a, $b) => [$a['date'], $a['time'] ?? ''] <=> [$b['date'], $b['time'] ?? '']);
    scrivi_json(DATI . '/partite.json', ['partite' => array_values($lista)]);
    scrivi_json(CALENDARIO_DIR . '/partite.json', ['updated' => date('c'), 'partite' => array_values($lista)]);
    @chmod(CALENDARIO_DIR . '/partite.json', 0644);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $ris;
}
