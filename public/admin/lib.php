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
    foreach ([DATI, DATI . '/tmp', PUBLIC_JSON_DIR, FOTO_DIR, CALENDARIO_DIR, SITE_ROOT . '/contenuti-dati', SITE_ROOT . '/assets/contenuti'] as $d) {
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
    $doc = nome_documento($file);
    if ($doc !== null && ($pdo = db()) !== null) {
        try {
            $st = $pdo->prepare('SELECT valore FROM fp_documenti WHERE nome = ?');
            $st->execute([$doc]);
            $v = $st->fetchColumn();
            if ($v !== false) {
                $dati = json_decode((string)$v, true);
                return $dati === null ? $default : $dati;
            }
            return $default;
        } catch (PDOException $e) {
            // database non raggiungibile: si usa la copia su file
        }
    }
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
    $doc = nome_documento($file);
    if ($doc !== null && config_db() !== null) {
        $ok = false;
        if (($pdo = db()) !== null) {
            try {
                db_salva($pdo, $doc, json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $ok = true;
            } catch (PDOException $e) {
            }
        }
        if (!$ok) {
            // la copia su file diventa quella più recente: verrà rimandata al database appena torna raggiungibile
            @file_put_contents(DATI . '/db-da-riallineare', date('c'));
        }
    }
    $tmp = $file . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    @chmod($tmp, 0644);
    rename($tmp, $file);
}

function esiste_documento(string $file): bool
{
    $doc = nome_documento($file);
    if ($doc !== null && ($pdo = db()) !== null) {
        try {
            $st = $pdo->prepare('SELECT 1 FROM fp_documenti WHERE nome = ?');
            $st->execute([$doc]);
            return $st->fetchColumn() !== false;
        } catch (PDOException $e) {
        }
    }
    return is_file($file);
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
    $nascosti = [];
    foreach ($archivio['albums'] as $a) {
        if (!empty($a['statico']) && empty($a['published'])) {
            $nascosti[] = $a['id']; // album già presente nel sito e poi nascosto: il sito non deve più mostrare quello vecchio
        }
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
            'base' => $a['base'] ?? ('/assets/galleria-extra/' . $a['id'] . '/'),
            'photos' => array_map(fn($p) => ['file' => $p['file'], 'width' => $p['width'], 'height' => $p['height']] + (isset($p['alt']) && $p['alt'] !== '' ? ['alt' => $p['alt']] : []), $a['photos']),
        ];
        $urls[] = SITE_URL . '/galleria.html?album=' . $a['id'];
    }
    scrivi_json(PUBLIC_JSON_DIR . '/albums.json', ['updated' => date('c'), 'hidden' => $nascosti, 'albums' => $pub]);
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
    if (!esiste_documento($file)) {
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


// ---------- database MySQL (facoltativo) ----------
// Con il database configurato (admin/dati/config-db.json, scritto dall'installazione guidata) i documenti
// albums, utenti, attivita, tentativi e partite stanno nella tabella fp_documenti. Ogni salvataggio lascia
// anche una copia su file in admin/dati: se il database non risponde il backoffice continua con i file e,
// quando il database torna, la copia più recente viene rimandata al database (file db-da-riallineare).
// Le foto stanno sempre nelle cartelle del sito.
// Documenti già in uso e quelli previsti per i contenuti del sito (pagine, menu, footer, slider, impostazioni):
// le tabelle ci sono da subito, così gli aggiornamenti futuri non richiedono di rifare l'installazione.
const DOCUMENTI = ['albums', 'utenti', 'attivita', 'tentativi', 'partite', 'contenuti', 'contenuti-bozza', 'contenuti-versioni', 'pagine', 'menu', 'impostazioni'];

function nome_documento(string $file): ?string
{
    if (dirname($file) === DATI && preg_match('/^(' . implode('|', DOCUMENTI) . ')\.json$/', basename($file), $m)) {
        return $m[1];
    }
    return null;
}

function config_db(): ?array
{
    $c = is_file(DATI . '/config-db.json') ? json_decode((string)file_get_contents(DATI . '/config-db.json'), true) : null;
    return is_array($c) && !empty($c['db']) ? $c : null;
}

function db_connetti(array $c): PDO
{
    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException("Su questo server manca l'estensione PHP «pdo_mysql»: attivala da cPanel → Seleziona versione PHP.");
    }
    $pdo = new PDO(
        'mysql:host=' . $c['host'] . ';dbname=' . $c['db'] . ';charset=utf8mb4',
        $c['utente'],
        $c['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5, PDO::ATTR_EMULATE_PREPARES => false]
    );
    return $pdo;
}

function db_prepara(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS fp_documenti (
        nome VARCHAR(40) NOT NULL PRIMARY KEY,
        valore LONGTEXT NOT NULL,
        aggiornato DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // storico delle pubblicazioni (per tornare a una versione precedente)
    $pdo->exec('CREATE TABLE IF NOT EXISTS fp_versioni (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        documento VARCHAR(40) NOT NULL,
        valore LONGTEXT NOT NULL,
        autore VARCHAR(120) NOT NULL DEFAULT \'\',
        nota VARCHAR(255) NOT NULL DEFAULT \'\',
        creato DATETIME NOT NULL,
        KEY idx_documento (documento, creato)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // foto e file caricati per le pagine
    $pdo->exec('CREATE TABLE IF NOT EXISTS fp_media (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        percorso VARCHAR(255) NOT NULL,
        descrizione VARCHAR(255) NOT NULL DEFAULT \'\',
        larghezza SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        altezza SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        autore VARCHAR(120) NOT NULL DEFAULT \'\',
        creato DATETIME NOT NULL,
        UNIQUE KEY uq_percorso (percorso)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

function db_salva(PDO $pdo, string $nome, string $json): void
{
    $st = $pdo->prepare('INSERT INTO fp_documenti (nome, valore, aggiornato) VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE valore = VALUES(valore), aggiornato = NOW()');
    $st->execute([$nome, $json]);
}

// Connessione condivisa. null = database non configurato oppure non raggiungibile.
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $pdo = null;
    $c = config_db();
    if ($c === null) {
        return null;
    }
    try {
        $p = db_connetti($c);
        db_prepara($p);
        $flag = DATI . '/db-da-riallineare';
        if (is_file($flag)) {
            foreach (DOCUMENTI as $d) {
                if (is_file(DATI . '/' . $d . '.json')) {
                    db_salva($p, $d, (string)file_get_contents(DATI . '/' . $d . '.json'));
                }
            }
            @unlink($flag);
        }
        $pdo = $p;
    } catch (Throwable $e) {
        $GLOBALS['db_errore'] = $e->getMessage();
    }
    return $pdo;
}

// Copia nel database i documenti oggi su file (tiene quello più recente se il database ne ha già).
function db_migra(PDO $pdo): array
{
    $copiati = [];
    foreach (DOCUMENTI as $d) {
        $file = DATI . '/' . $d . '.json';
        if (!is_file($file)) {
            continue;
        }
        $st = $pdo->prepare('SELECT UNIX_TIMESTAMP(aggiornato) FROM fp_documenti WHERE nome = ?');
        $st->execute([$d]);
        $nelDb = $st->fetchColumn();
        if ($nelDb === false || (int)$nelDb < filemtime($file)) {
            db_salva($pdo, $d, (string)file_get_contents($file));
            $copiati[] = $d;
        }
    }
    return $copiati;
}

// Il wizard e le impostazioni del database si possono usare solo con l'accesso fatto oppure, prima
// dell'installazione, con il codice di installazione.
function wizard_autorizzato(string $codice): bool
{
    if (utente_corrente() !== null) {
        return true;
    }
    return !utenti() && $codice !== '' && hash_equals(codice_installazione(), $codice);
}

function stato_database(): array
{
    $c = config_db();
    $pdo = $c ? db() : null;
    return [
        'configurato' => $c !== null,
        'connesso' => $pdo !== null,
        'host' => $c['host'] ?? '',
        'db' => $c['db'] ?? '',
        'utente' => $c['utente'] ?? '',
        'pdo_mysql' => extension_loaded('pdo_mysql'),
        'errore' => $c && !$pdo ? ($GLOBALS['db_errore'] ?? 'Il database non risponde.') : '',
        'da_riallineare' => is_file(DATI . '/db-da-riallineare'),
    ];
}

// Backup dei dati (non delle foto): uno ZIP con i documenti in formato JSON.
function crea_backup(): ?string
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    assicura_cartelle();
    $file = DATI . '/tmp/backup-' . bin2hex(random_bytes(4)) . '.zip';
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::CREATE) !== true) {
        return null;
    }
    foreach (DOCUMENTI as $d) {
        $z->addFromString($d . '.json', json_encode(leggi_json(DATI . '/' . $d . '.json', []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
    $z->addFromString('LEGGIMI.txt', "Backup dei dati del backoffice di Foiano Pallavolo del " . date('d/m/Y H:i') . ".\nLe foto non sono incluse: stanno in assets/galleria-extra (backup di cPanel).\n");
    $z->close();
    return $file;
}
