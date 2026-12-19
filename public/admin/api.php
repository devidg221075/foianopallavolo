<?php
// Interfaccia JSON del backoffice (la usa la pagina index.php).
declare(strict_types=1);

require __DIR__ . '/lavoro.php';
require __DIR__ . '/contenuti.php';
require __DIR__ . '/pagine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

assicura_cartelle();
avvia_sessione();

function rispondi($dati, int $codice = 200): never
{
    http_response_code($codice);
    echo json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function errore(string $testo, int $codice = 400): never
{
    rispondi(['errore' => $testo], $codice);
}

$azione = $_GET['a'] ?? '';
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = in_array($azione, ['carica', 'foto-contenuto'], true) ? [] : (json_decode((string)file_get_contents('php://input'), true) ?: []);
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        errore('Sessione scaduta: ricarica la pagina.', 403);
    }
}
$testo = fn(string $k, int $max = 200): string => trim(mb_substr((string)($in[$k] ?? ''), 0, $max));

function album_pubblico(array $a): array
{
    foreach ($a['photos'] ?? [] as $i => $f) {
        unset($a['photos'][$i]['sig']);
    }
    return $a;
}

function avvia_lavoro(string $id): void
{
    $cli = php_cli();
    if ($cli && funzione_disponibile('exec')) {
        $cmd = 'nohup ' . escapeshellarg($cli) . ' ' . escapeshellarg(__DIR__ . '/worker.php') . ' ' . escapeshellarg($id) . ' > /dev/null 2>&1 &';
        exec($cmd);
        return;
    }
    // Senza esecuzione in secondo piano: si risponde subito e si continua a lavorare dopo.
    register_shutdown_function(function () use ($id) {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        esegui_lavoro($id);
    });
}

// ---------- accesso (non serve essere dentro) ----------
if ($azione === 'sessione') {
    $u = utente_corrente();
    if (!utenti()) {
        codice_installazione(); // crea subito il file con il codice, così si può leggere da cPanel
    }
    if ($u) {
        controlla_nuova_versione();
    }
    rispondi([
        'csrf' => $_SESSION['csrf'],
        'versione' => novita_sito()['versione'] ?? '',
        'installato' => count(utenti()) > 0,
        'utente' => $u ? ['email' => $u['email'], 'nome' => $u['nome']] : null,
        'categorie' => CATEGORIE,
        'squadre' => SQUADRE,
    ]);
}
if ($azione === 'wizard-controlli') {
    if (!wizard_autorizzato($testo('codice', 40))) {
        registra_tentativo(false);
        errore('Codice di installazione non valido.');
    }
    rispondi(['diagnostica' => diagnostica(), 'database' => stato_database()]);
}
if ($azione === 'wizard-database') {
    // prova la connessione e, se "salva", prepara le tabelle, trasferisce i dati attuali e memorizza le credenziali
    if (accesso_bloccato()) {
        errore('Troppi tentativi: riprova tra 15 minuti.', 429);
    }
    if (!wizard_autorizzato($testo('codice', 40))) {
        registra_tentativo(false);
        errore('Codice di installazione non valido.');
    }
    $c = ['host' => $testo('host', 190) ?: 'localhost', 'db' => $testo('db', 64), 'utente' => $testo('utente', 64), 'password' => (string)($in['password'] ?? '')];
    if ($c['db'] === '' || $c['utente'] === '') {
        errore('Inserisci il nome del database e dell’utente.');
    }
    if (!preg_match('/^[A-Za-z0-9_.:\\-]+$/', $c['host']) || !preg_match('/^[A-Za-z0-9_$-]+$/', $c['db'])) {
        errore('Host o nome del database con caratteri non validi.');
    }
    try {
        $pdo = db_connetti($c);
        db_prepara($pdo);
    } catch (Throwable $e) {
        errore('Connessione non riuscita: ' . ($e instanceof PDOException ? preg_replace('/^SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?/', '', $e->getMessage()) : $e->getMessage()));
    }
    if (empty($in['salva'])) {
        rispondi(['ok' => true, 'salvato' => false]);
    }
    assicura_cartelle();
    $copiati = db_migra($pdo);
    file_put_contents(DATI . '/config-db.json', json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    @chmod(DATI . '/config-db.json', 0600);
    @unlink(DATI . '/db-da-riallineare');
    registra_attivita('Database configurato', $c['db'] . ' su ' . $c['host'] . ($copiati ? ' · trasferiti: ' . implode(', ', $copiati) : ''), utente_corrente()['nome'] ?? 'Installazione');
    rispondi(['ok' => true, 'salvato' => true, 'trasferiti' => $copiati]);
}
if ($azione === 'installa') {
    if (utenti()) {
        errore('Il backoffice è già configurato.');
    }
    if (accesso_bloccato()) {
        errore('Troppi tentativi: riprova tra 15 minuti.', 429);
    }
    if (!hash_equals(codice_installazione(), $testo('codice', 40))) {
        registra_tentativo(false);
        errore('Codice di installazione non valido.');
    }
    $email = mb_strtolower($testo('email', 190));
    $pw = (string)($in['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $testo('nome', 100) === '') {
        errore('Inserisci nome ed e-mail validi.');
    }
    if (mb_strlen($pw) < PASSWORD_MIN) {
        errore('La password deve avere almeno ' . PASSWORD_MIN . ' caratteri.');
    }
    salva_utenti([['email' => $email, 'nome' => $testo('nome', 100), 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'creato' => date('c')]]);
    registra_tentativo(true);
    rispondi(['ok' => true]);
}
if ($azione === 'accedi') {
    if (accesso_bloccato()) {
        errore('Troppi tentativi: riprova tra 15 minuti.', 429);
    }
    $email = mb_strtolower($testo('email', 190));
    $trovato = null;
    foreach (utenti() as $u) {
        if ($u['email'] === $email) {
            $trovato = $u;
        }
    }
    $hash = $trovato['hash'] ?? '$2y$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidinv';
    if (!password_verify((string)($in['password'] ?? ''), $hash) || !$trovato) {
        registra_tentativo(false);
        errore('E-mail o password non corrette.', 401);
    }
    registra_tentativo(true);
    session_regenerate_id(true);
    $_SESSION['utente'] = $email;
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    registra_attivita('Accesso', '', $trovato['nome']);
    rispondi(['ok' => true]);
}
if ($azione === 'esci') {
    $_SESSION = [];
    session_destroy();
    rispondi(['ok' => true]);
}

// ---------- da qui serve aver fatto l'accesso ----------
$utente = utente_corrente();
if (!$utente) {
    errore('Accesso richiesto.', 401);
}

switch ($azione) {
    case 'album':
        $arch = leggi_archivio();
        $lista = array_map('album_pubblico', $arch['albums']);
        usort($lista, fn($a, $b) => strcmp($b['matchDate'] ?? $b['created'] ?? '', $a['matchDate'] ?? $a['created'] ?? ''));
        $presenti = array_column($arch['albums'], 'id');
        $esistenti = leggi_json(ADMIN_DIR . '/album-esistenti.json', ['albums' => []])['albums'];
        $mancanti = count(array_filter($esistenti, fn($x) => !in_array($x['id'], $presenti, true)));
        rispondi(['album' => $lista, 'da_importare' => $mancanti]);

    case 'album-importa': {
        // Porta nel backoffice gli album già presenti nel sito: copia le foto in assets/galleria-extra e li rende gestibili.
        @set_time_limit(300);
        $esistenti = leggi_json(ADMIN_DIR . '/album-esistenti.json', ['albums' => []])['albums'];
        $importati = 0;
        $senzaFoto = [];
        modifica_archivio(function (&$arch) use ($esistenti, &$importati, &$senzaFoto) {
            $presenti = array_column($arch['albums'], 'id');
            foreach ($esistenti as $e) {
                if (in_array($e['id'], $presenti, true) || !preg_match('/^[a-z0-9-]{1,80}$/', $e['id'])) {
                    continue;
                }
                $da = SITE_ROOT . '/assets/galleria/' . $e['id'];
                $a = FOTO_DIR . '/' . $e['id'];
                if (!is_dir($a)) {
                    @mkdir($a, 0755, true);
                }
                $foto = [];
                foreach ($e['photos'] as $p) {
                    $f = preg_replace('/[^0-9A-Za-z_-]/', '', (string)$p['file']);
                    if (is_file($da . '/' . $f . '.webp') && copy($da . '/' . $f . '.webp', $a . '/' . $f . '.webp')) {
                        if (is_file($da . '/' . $f . '-t.webp')) {
                            copy($da . '/' . $f . '-t.webp', $a . '/' . $f . '-t.webp');
                        }
                        $foto[] = ['file' => $f, 'width' => (int)$p['width'], 'height' => (int)$p['height'], 'alt' => (string)($p['alt'] ?? '')];
                    }
                }
                if (!$foto) {
                    $senzaFoto[] = $e['id'];
                    continue;
                }
                $e['photos'] = $foto;
                $e += ['status' => 'ready', 'step' => 'Pronto', 'progress' => 100, 'published' => true, 'statico' => true, 'job' => null, 'created' => date('c')];
                $e['status'] = 'ready';
                $e['published'] = true;
                $e['statico'] = true;
                $e['created'] = date('c');
                $arch['albums'][] = $e;
                $importati++;
            }
        });
        pubblica_elenco();
        registra_attivita('Album già presenti importati', $importati . ' album');
        rispondi(['ok' => true, 'importati' => $importati, 'senza_foto' => $senzaFoto]);
    }

    case 'ultimo':
        $v = elenco_attivita(1);
        rispondi(['ultimo' => $v[0] ?? null, 'versione' => novita_sito()['versione'] ?? '']);

    case 'attivita':
        rispondi(['voci' => elenco_attivita(300)]);

    case 'novita':
        rispondi(novita_sito());

    case 'diagnostica':
        rispondi(diagnostica() + ['database' => stato_database()]);

    case 'backup': {
        $f = crea_backup();
        if ($f === null) {
            errore('Impossibile creare il backup su questo server (manca l’estensione ZIP).', 500);
        }
        registra_attivita('Backup dei dati scaricato');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="foiano-backup-dati-' . date('Ymd-Hi') . '.zip"');
        header('Content-Length: ' . filesize($f));
        readfile($f);
        @unlink($f);
        exit;
    }

    case 'crea': {
        $tipo = $testo('tipo', 10) === 'album' ? 'album' : 'partita';
        $link = $testo('link', 1500);
        $conLink = $link !== '';
        if ($conLink) {
            [$url, $err] = indirizzo_scaricabile($link);
            if ($err) {
                errore($err);
            }
        }
        $squadra = array_key_exists($testo('squadra', 40), SQUADRE) ? $testo('squadra', 40) : 'altro';
        $nuovo = [
            'type' => $tipo, 'status' => $conLink ? 'queued' : 'ready', 'step' => $conLink ? 'In coda…' : 'In attesa delle foto', 'progress' => 0, 'published' => false,
            'photos' => [], 'cover' => '', 'created' => date('c'), 'job' => $conLink ? ['link' => $link] : null,
            'competition' => $testo('competizione', 80), 'team' => $squadra,
        ];
        if ($tipo === 'partita') {
            $nuovo['home'] = $testo('casa', 80);
            $nuovo['away'] = $testo('trasferta', 80);
            $nuovo['matchDate'] = $testo('data', 10);
            if ($nuovo['home'] === '' || $nuovo['away'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nuovo['matchDate'])) {
                errore('Per una partita servono squadra di casa, squadra ospite e data.');
            }
            $nuovo['year'] = substr($nuovo['matchDate'], 0, 4);
            $nuovo['category'] = 'partite';
            [$nuovo['title'], $nuovo['date'], $nuovo['description']] = testi_partita($nuovo);
            $base = slug($nuovo['home'] . ' ' . $nuovo['away'] . ' ' . $nuovo['matchDate']);
        } else {
            $nuovo['title'] = $testo('titolo', 120);
            $nuovo['category'] = array_key_exists($testo('categoria', 20), CATEGORIE) ? $testo('categoria', 20) : 'eventi';
            $nuovo['date'] = $testo('dataTesto', 60);
            $nuovo['description'] = $testo('descrizione', 500);
            $nuovo['matchDate'] = '';
            $nuovo['year'] = $testo('anno', 4);
            if ($nuovo['title'] === '') {
                errore('Scrivi un titolo per l’album.');
            }
            $base = slug($nuovo['title'] . ' ' . $nuovo['year']);
        }
        $id = modifica_archivio(function (&$arch) use (&$nuovo, $base) {
            $id = $base;
            $n = 2;
            $esistenti = array_column($arch['albums'], 'id');
            while (in_array($id, $esistenti, true) || is_dir(SITE_ROOT . '/assets/galleria/' . $id)) {
                $id = $base . '-' . $n++;
            }
            $nuovo['id'] = $id;
            array_unshift($arch['albums'], $nuovo);
            return $id;
        });
        registra_attivita('Album creato', $nuovo['title'] . ($conLink ? ' (importazione da link)' : ''));
        if ($conLink) {
            avvia_lavoro($id);
        }
        rispondi(['ok' => true, 'id' => $id]);
    }

    case 'aggiungi': {
        $id = $testo('id', 80);
        $link = $testo('link', 1500);
        [$url, $err] = indirizzo_scaricabile($link);
        if ($err) {
            errore($err);
        }
        $ok = modifica_archivio(function (&$arch) use ($id, $link) {
            foreach ($arch['albums'] as &$a) {
                if ($a['id'] === $id && ($a['status'] ?? '') !== 'working' && ($a['status'] ?? '') !== 'queued') {
                    $a['status'] = 'queued';
                    $a['step'] = 'In coda…';
                    $a['progress'] = 0;
                    $a['job'] = ['link' => $link];
                    return true;
                }
            }
            return false;
        });
        if (!$ok) {
            errore('Album non trovato o già in elaborazione.');
        }
        registra_attivita('Foto aggiunte da link', $id);
        avvia_lavoro($id);
        rispondi(['ok' => true]);
    }

    case 'salva': {
        $id = $testo('id', 80);
        $esito = modifica_archivio(function (&$arch) use ($id, $in, $testo) {
            foreach ($arch['albums'] as &$a) {
                if ($a['id'] !== $id) {
                    continue;
                }
                if (isset($in['published'])) {
                    $a['published'] = (bool)$in['published'];
                }
                if (isset($in['cover']) && in_array($in['cover'], array_column($a['photos'], 'file'), true)) {
                    $a['cover'] = $in['cover'];
                }
                if (isset($in['squadra']) && array_key_exists($testo('squadra', 40), SQUADRE)) {
                    $a['team'] = $testo('squadra', 40);
                }
                if (($a['type'] ?? '') === 'partita' && isset($in['casa'])) {
                    $a['home'] = $testo('casa', 80);
                    $a['away'] = $testo('trasferta', 80);
                    $a['competition'] = $testo('competizione', 80);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $testo('data', 10))) {
                        $a['matchDate'] = $testo('data', 10);
                        $a['year'] = substr($a['matchDate'], 0, 4);
                    }
                    [$a['title'], $a['date'], $a['description']] = testi_partita($a);
                } elseif (isset($in['titolo'])) {
                    $a['title'] = $testo('titolo', 120);
                    $a['date'] = $testo('dataTesto', 60);
                    $a['year'] = $testo('anno', 4);
                    $a['description'] = $testo('descrizione', 500);
                    if (array_key_exists($testo('categoria', 20), CATEGORIE)) {
                        $a['category'] = $testo('categoria', 20);
                    }
                }
                if (isset($in['descrizionePersonale'])) {
                    $a['description'] = $testo('descrizionePersonale', 500);
                }
                return true;
            }
            return false;
        });
        if (!$esito) {
            errore('Album non trovato.');
        }
        pubblica_elenco();
        registra_attivita(isset($in['published']) ? ($in['published'] ? 'Album pubblicato' : 'Album nascosto') : (isset($in['cover']) && count($in) <= 2 ? 'Copertina cambiata' : 'Album modificato'), $id);
        rispondi(['ok' => true]);
    }

    case 'carica': {
        // Una o più foto singole (multipart): $_FILES['foto'], id album in $_POST['id'].
        $id = (string)($_POST['id'] ?? '');
        if (!preg_match('/^[a-z0-9-]{1,80}$/', $id) || empty($_FILES['foto'])) {
            errore('Richiesta non valida.');
        }
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $risultati = modifica_archivio(function (&$arch) use ($id) {
            foreach ($arch['albums'] as &$a) {
                if ($a['id'] !== $id) {
                    continue;
                }
                $foto = $a['photos'];
                $ultimo = 0;
                foreach ($foto as $f) {
                    $ultimo = max($ultimo, (int)$f['file']);
                }
                $firme = array_map(fn($f) => base64_decode($f['sig'] ?? ''), $foto);
                $r = ['aggiunte' => 0, 'doppie' => 0, 'errori' => 0];
                $nomi = (array)$_FILES['foto']['tmp_name'];
                foreach ($nomi as $i => $tmp) {
                    if (!is_uploaded_file($tmp) || ((array)$_FILES['foto']['error'])[$i] !== UPLOAD_ERR_OK) {
                        $r['errori']++;
                        continue;
                    }
                    $e = converti_file($tmp, FOTO_DIR . '/' . $id, $foto, $firme, $ultimo);
                    $r[$e === 'ok' ? 'aggiunte' : ($e === 'doppia' ? 'doppie' : 'errori')]++;
                }
                $a['photos'] = $foto;
                if ($a['cover'] === '' && $foto) {
                    $a['cover'] = $foto[0]['file'];
                }
                if (($a['status'] ?? '') === 'ready') {
                    $a['step'] = 'Pronto';
                }
                return $r;
            }
            return null;
        });
        if ($risultati === null) {
            errore('Album non trovato.');
        }
        pubblica_elenco();
        registra_attivita('Foto caricate dal computer', $id . ': ' . $risultati['aggiunte'] . ' foto');
        rispondi(['ok' => true] + $risultati);
    }

    case 'elimina-foto': {
        $id = $testo('id', 80);
        $file = $testo('file', 10);
        modifica_archivio(function (&$arch) use ($id, $file) {
            foreach ($arch['albums'] as &$a) {
                if ($a['id'] === $id) {
                    $a['photos'] = array_values(array_filter($a['photos'], fn($f) => $f['file'] !== $file));
                    if ($a['cover'] === $file) {
                        $a['cover'] = $a['photos'][0]['file'] ?? '';
                    }
                    if (preg_match('/^\d+$/', $file)) {
                        @unlink(FOTO_DIR . '/' . $id . '/' . $file . '.webp');
                        @unlink(FOTO_DIR . '/' . $id . '/' . $file . '-t.webp');
                    }
                }
            }
        });
        pubblica_elenco();
        registra_attivita('Foto eliminata', $id . ' · foto ' . $file);
        rispondi(['ok' => true]);
    }

    case 'elimina-album': {
        $id = $testo('id', 80);
        if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) {
            errore('Identificativo non valido.');
        }
        foreach (leggi_archivio()['albums'] as $x) {
            if ($x['id'] === $id && !empty($x['statico'])) {
                errore('Questo album era già nel sito: non si elimina, si nasconde con «Rendi invisibile».');
            }
        }
        modifica_archivio(function (&$arch) use ($id) {
            $arch['albums'] = array_values(array_filter($arch['albums'], fn($a) => $a['id'] !== $id));
        });
        rimuovi_cartella(FOTO_DIR . '/' . $id);
        pubblica_elenco();
        registra_attivita('Album eliminato', $id);
        rispondi(['ok' => true]);
    }

    case 'contenuti':
        rispondi(['schema' => schema_contenuti(), 'bozza' => (object)contenuti_bozza(), 'pubblicato' => (object)contenuti_pubblicati(), 'modificato' => ha_bozza()]);

    case 'bozza-anteprima':
        // usata dall'anteprima del sito (/?anteprima=1) da chi ha fatto l'accesso
        rispondi((object)(contenuti_bozza() + ['_pagine' => leggi_pagine()['pagine']]));

    case 'contenuti-salva': {
        try {
            salva_sezione_bozza($testo('sezione', 30), $in['dati'] ?? []);
        } catch (InvalidArgumentException $e) {
            errore($e->getMessage());
        }
        registra_attivita('Bozza salvata', schema_contenuti()[$testo('sezione', 30)]['titolo'] ?? '');
        rispondi(['ok' => true]);
    }

    case 'contenuti-pubblica':
        pubblica_contenuti($utente['nome'], $testo('nota', 200));
        registra_attivita('Contenuti pubblicati', $testo('nota', 200));
        rispondi(['ok' => true]);

    case 'contenuti-scarta':
        scrivi_json(DATI . '/contenuti-bozza.json', contenuti_pubblicati());
        registra_attivita('Bozza scartata');
        rispondi(['ok' => true]);

    case 'contenuti-versioni': {
        $v = leggi_json(DATI . '/contenuti-versioni.json', ['voci' => []])['voci'];
        rispondi(['voci' => array_map(fn($x) => ['id' => $x['id'], 'quando' => $x['quando'], 'chi' => $x['chi'], 'nota' => $x['nota']], $v)]);
    }

    case 'contenuti-ripristina': {
        $id = $testo('id', 30);
        foreach (leggi_json(DATI . '/contenuti-versioni.json', ['voci' => []])['voci'] as $x) {
            if ($x['id'] === $id) {
                scrivi_json(DATI . '/contenuti-bozza.json', $x['dati']);
                registra_attivita('Versione caricata in bozza', date('d/m/Y H:i', strtotime($x['quando'])));
                rispondi(['ok' => true]);
            }
        }
        errore('Versione non trovata.');
    }

    case 'statistiche': {
        $d = leggi_json(DATI . '/statistiche.json', ['giorni' => []]);
        $giorni = $d['giorni'] ?? [];
        $out = [];
        foreach ($giorni as $giorno => $x) {
            $out[$giorno] = ['visite' => (int)($x['visite'] ?? 0), 'mobile' => (int)($x['mobile'] ?? 0), 'visitatori' => isset($x['uniq']) ? count($x['uniq']) : (int)($x['visitatori'] ?? 0), 'pagine' => $x['pagine'] ?? (object)[]];
        }
        rispondi(['giorni' => (object)$out, 'oggi' => date('Y-m-d')]);
    }

    case 'pagine':
        rispondi(['pagine' => leggi_pagine()['pagine'], 'schema' => pagine_schema(), 'pronto' => is_file(SITE_ROOT . '/pagina-avvio.js')]);

    case 'pagina-salva': {
        try {
            $p = salva_pagina_libera(is_array($in['pagina'] ?? null) ? $in['pagina'] : []);
        } catch (InvalidArgumentException | RuntimeException $e) {
            errore($e->getMessage());
        }
        registra_attivita('Pagina salvata', $p['titolo'] . ' (/' . $p['slug'] . '.html' . (empty($p['pubblicata']) ? ', in bozza' : '') . ')');
        rispondi(['ok' => true, 'pagina' => $p]);
    }

    case 'pagina-elimina': {
        elimina_pagina_libera($testo('id', 30));
        registra_attivita('Pagina eliminata', $testo('id', 30));
        rispondi(['ok' => true]);
    }

    case 'foto-contenuto': {
        if (empty($_FILES['foto']) || ((array)$_FILES['foto']['error'])[0] !== UPLOAD_ERR_OK) {
            errore('Nessuna foto ricevuta (controlla che non sia troppo pesante).');
        }
        @ini_set('memory_limit', '1024M');
        $tmp = ((array)$_FILES['foto']['tmp_name'])[0];
        $url = is_uploaded_file($tmp) ? salva_foto_contenuto($tmp, (string)((array)$_FILES['foto']['name'])[0]) : null;
        if ($url === null) {
            errore('Foto non leggibile: usa un file JPG, PNG o WebP.');
        }
        registra_attivita('Foto caricata per le pagine', $url);
        rispondi(['ok' => true, 'url' => $url]);
    }

    case 'partite':
        rispondi(['partite' => leggi_partite(), 'squadre' => SQUADRE_GARE]);

    case 'partita-salva': {
        $id = $testo('id', 60);
        $team = $testo('team', 10);
        $data = $testo('date', 10);
        $ora = $testo('time', 5);
        $casa = $testo('home', 120);
        $osp = $testo('away', 120);
        if (!isset(SQUADRE_GARE[$team])) {
            errore('Scegli la squadra.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !checkdate((int)substr($data, 5, 2), (int)substr($data, 8, 2), (int)substr($data, 0, 4))) {
            errore('Data non valida.');
        }
        if ($ora !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ora)) {
            errore('Orario non valido (esempio 21:00).');
        }
        if ($casa === '' || $osp === '') {
            errore('Indica la squadra di casa e quella ospite.');
        }
        $giocata = !empty($in['played']);
        $sc = [(int)($in['setHome'] ?? 0), (int)($in['setAway'] ?? 0)];
        $parziali = [];
        if ($giocata) {
            if ($sc[0] < 0 || $sc[1] < 0 || $sc[0] > 5 || $sc[1] > 5 || $sc[0] === $sc[1]) {
                errore('Risultato in set non valido (es. 3 e 1).');
            }
            foreach (preg_split('/[,;\n]+/', $testo('sets', 200)) as $p) {
                if (preg_match('/^\s*(\d{1,2})\s*[-–]\s*(\d{1,2})\s*$/', $p, $m)) {
                    $parziali[] = $m[1] . '–' . $m[2];
                }
            }
        }
        $gara = [
            'id' => $id !== '' && preg_match('/^[A-Za-z0-9._-]{1,60}$/', $id) ? $id : 'm-' . date('ymdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'team' => $team,
            'date' => $data,
            'time' => $ora,
            'home' => $casa,
            'away' => $osp,
            'venue' => $testo('venue', 200),
            'round' => $testo('round', 60),
            'status' => $giocata ? 'played' : 'scheduled',
            'score' => $giocata ? $sc[0] . '–' . $sc[1] : null,
            'sets' => implode(', ', $parziali),
            'official' => $giocata && !empty($in['official']),
        ];
        $nuova = modifica_partite(function (&$lista) use ($gara) {
            foreach ($lista as $i => $g) {
                if ($g['id'] === $gara['id']) {
                    $lista[$i] = array_merge($g, $gara);
                    return false;
                }
            }
            $lista[] = $gara;
            return true;
        });
        registra_attivita($nuova ? 'Partita inserita' : 'Partita modificata', SQUADRE_GARE[$team] . ' · ' . $casa . ' – ' . $osp . ' · ' . $data . ($giocata ? ' · ' . $gara['score'] : ''));
        rispondi(['ok' => true, 'id' => $gara['id']]);
    }

    case 'partita-elimina': {
        $id = $testo('id', 60);
        $descr = '';
        modifica_partite(function (&$lista) use ($id, &$descr) {
            foreach ($lista as $g) {
                if ($g['id'] === $id) {
                    $descr = $g['home'] . ' – ' . $g['away'] . ' · ' . $g['date'];
                }
            }
            $lista = array_values(array_filter($lista, fn($g) => $g['id'] !== $id));
        });
        registra_attivita('Partita eliminata', $descr);
        rispondi(['ok' => true]);
    }

    case 'utenti':
        rispondi(['utenti' => array_map(fn($u) => ['email' => $u['email'], 'nome' => $u['nome']], utenti())]);

    case 'utente-nuovo': {
        $email = mb_strtolower($testo('email', 190));
        $pw = (string)($in['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $testo('nome', 100) === '') {
            errore('Inserisci nome ed e-mail validi.');
        }
        if (mb_strlen($pw) < PASSWORD_MIN) {
            errore('La password deve avere almeno ' . PASSWORD_MIN . ' caratteri.');
        }
        $lista = utenti();
        foreach ($lista as $u) {
            if ($u['email'] === $email) {
                errore('Esiste già un utente con questa e-mail.');
            }
        }
        $lista[] = ['email' => $email, 'nome' => $testo('nome', 100), 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'creato' => date('c')];
        salva_utenti($lista);
        registra_attivita('Utente aggiunto', $testo('nome', 100));
        rispondi(['ok' => true]);
    }

    case 'utente-elimina': {
        $email = mb_strtolower($testo('email', 190));
        if ($email === $utente['email']) {
            errore('Non puoi eliminare il tuo stesso utente.');
        }
        salva_utenti(array_filter(utenti(), fn($u) => $u['email'] !== $email));
        registra_attivita('Utente eliminato', $email);
        rispondi(['ok' => true]);
    }

    case 'password': {
        $pw = (string)($in['password'] ?? '');
        if (mb_strlen($pw) < PASSWORD_MIN) {
            errore('La password deve avere almeno ' . PASSWORD_MIN . ' caratteri.');
        }
        $lista = utenti();
        foreach ($lista as &$u) {
            if ($u['email'] === $utente['email']) {
                $u['hash'] = password_hash($pw, PASSWORD_DEFAULT);
            }
        }
        salva_utenti($lista);
        registra_attivita('Password cambiata');
        rispondi(['ok' => true]);
    }
}
errore('Azione sconosciuta.', 404);
