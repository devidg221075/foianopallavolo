<?php
// Nuove pagine del sito create dal backoffice: ogni pagina ha un indirizzo pulito (/nome-pagina.html),
// compare nel menu e nella mappa del sito (sitemap) e si compone di blocchi (testo, foto, galleria, schede…).
declare(strict_types=1);

const PAGINE_RISERVATE = ['index', 'pagina', 'pagina-avvio', 'squadre', 'serie-c-maschile', 'prima-divisione-femminile', 'giovanili-maschili', 'giovanili-femminili', 'minivolley', 'dal-1976', 'partite-risultati', 'galleria', 'il-club', 'sponsor', 'contatti', 'admin', 'assets', 'api', 'sitemap', 'robots', 'galleria-dati', 'calendario-dati', 'contenuti-dati'];

function blocchi_schema(): array
{
    $voce = [
        ['k' => 'titolo', 't' => 'testo', 'e' => 'Titolo'],
        ['k' => 'testo', 't' => 'testolungo', 'e' => 'Testo'],
        ['k' => 'foto', 't' => 'foto', 'e' => 'Foto'],
        ['k' => 'link', 't' => 'link', 'e' => 'Link (facoltativo)'],
    ];
    return [
        ['k' => 'tipo', 't' => 'scelta', 'e' => 'Tipo di blocco', 'opzioni' => [
            ['testo', 'Testo'], ['foto_testo', 'Foto e testo affiancati'], ['foto', 'Foto grande'], ['galleria', 'Galleria di foto'],
            ['schede', 'Schede (3 colonne)'], ['video', 'Video YouTube'], ['citazione', 'Citazione'], ['banda', 'Banda rossa con pulsante'], ['elenco', 'Elenco puntato'],
        ]],
        ['k' => 'titolo', 't' => 'testo', 'e' => 'Titolo', 'mostra_se' => ['testo', 'foto_testo', 'galleria', 'schede', 'video', 'banda', 'elenco']],
        ['k' => 'testo', 't' => 'testolungo', 'e' => 'Testo (una riga vuota separa i paragrafi)', 'mostra_se' => ['testo', 'foto_testo', 'citazione', 'banda']],
        ['k' => 'foto', 't' => 'foto', 'e' => 'Foto', 'mostra_se' => ['foto_testo', 'foto']],
        ['k' => 'lato', 't' => 'scelta', 'e' => 'Posizione della foto', 'opzioni' => [['sinistra', 'A sinistra'], ['destra', 'A destra']], 'mostra_se' => ['foto_testo']],
        ['k' => 'didascalia', 't' => 'testo', 'e' => 'Didascalia / chi parla', 'mostra_se' => ['foto', 'citazione']],
        ['k' => 'video', 't' => 'link', 'e' => 'Indirizzo del video YouTube', 'mostra_se' => ['video']],
        ['k' => 'pulsante', 't' => 'testo', 'e' => 'Testo del pulsante (facoltativo)', 'mostra_se' => ['foto_testo', 'banda', 'testo']],
        ['k' => 'link', 't' => 'link', 'e' => 'Dove porta il pulsante', 'mostra_se' => ['foto_testo', 'banda', 'testo']],
        ['k' => 'voci', 't' => 'elenco', 'e' => 'Voci', 'voce' => 'Voce', 'campi' => $voce, 'mostra_se' => ['galleria', 'schede']],
        ['k' => 'punti', 't' => 'righe', 'e' => 'Punti dell\'elenco (uno per riga)', 'max' => 30, 'mostra_se' => ['elenco']],
    ];
}

function pagine_schema(): array
{
    return [
        ['k' => 'id', 't' => 'nascosto'],
        ['k' => 'titolo', 't' => 'testo', 'e' => 'Titolo della pagina'],
        ['k' => 'slug', 't' => 'testo', 'e' => 'Indirizzo (solo lettere minuscole, numeri e trattini; se vuoto lo ricavo dal titolo)'],
        ['k' => 'descrizione', 't' => 'testolungo', 'e' => 'Descrizione per Google (una o due frasi)'],
        ['k' => 'sottotitolo', 't' => 'testo', 'e' => 'Frase sotto il titolo nella testata'],
        ['k' => 'foto_testata', 't' => 'foto', 'e' => 'Foto della testata (facoltativa)'],
        ['k' => 'pubblicata', 't' => 'bool', 'e' => 'Pagina pubblicata (visibile a tutti)', 'd' => false],
        ['k' => 'nel_menu', 't' => 'bool', 'e' => 'Mostra nel menu del sito', 'd' => false],
        ['k' => 'etichetta_menu', 't' => 'testo', 'e' => 'Nome nel menu (se vuoto uso il titolo)'],
        ['k' => 'blocchi', 't' => 'elenco', 'e' => 'Contenuto della pagina', 'voce' => 'Blocco', 'campi' => blocchi_schema()],
    ];
}

function leggi_pagine(): array
{
    $d = leggi_json(DATI . '/pagine.json', ['pagine' => [], 'file' => []]);
    return ['pagine' => array_values($d['pagine'] ?? []), 'file' => array_values($d['file'] ?? [])];
}

function slug_pagina_valido(string $s): bool
{
    return (bool)preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $s) && strlen($s) <= 60;
}

// Pulizia dei valori "scelta": solo opzioni previste.
function pulisci_pagina(array $in, array $tutte): array
{
    $p = pulisci_campi(pagine_schema(), $in);
    if ($p['titolo'] === '') {
        throw new InvalidArgumentException('Scrivi un titolo per la pagina.');
    }
    $slug = $p['slug'] !== '' ? $p['slug'] : slug($p['titolo']);
    $slug = slug($slug);
    if (!slug_pagina_valido($slug) || in_array($slug, PAGINE_RISERVATE, true)) {
        throw new InvalidArgumentException('Indirizzo non utilizzabile: «' . $slug . '» è riservato o non valido. Scegline un altro.');
    }
    foreach ($tutte as $altra) {
        if ($altra['slug'] === $slug && $altra['id'] !== $p['id']) {
            throw new InvalidArgumentException('Esiste già un\'altra pagina con questo indirizzo.');
        }
    }
    $p['slug'] = $slug;
    if ($p['id'] === '') {
        $p['id'] = 'p' . substr(bin2hex(random_bytes(5)), 0, 9);
    }
    $p['aggiornata'] = date('c');
    return $p;
}

function pagina_html(array $p): string
{
    $t = htmlspecialchars($p['titolo'] . ' — Foiano Pallavolo', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $d = htmlspecialchars($p['descrizione'] !== '' ? $p['descrizione'] : 'Foiano Pallavolo dal 1976. Serie C maschile, Prima Divisione femminile, squadre giovanili e Minivolley a Foiano della Chiana.', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $u = SITE_URL . '/' . $p['slug'] . '.html';
    $img = SITE_URL . ($p['foto_testata'] !== '' ? $p['foto_testata'] : '/assets/logo-ufficiale-fondo-rosso.png');
    return '<!doctype html>' . "\n" . '<html lang="it">' . "\n" . '<head>' . "\n" .
        '<meta charset="UTF-8" />' . "\n" .
        '<meta name="viewport" content="width=device-width, initial-scale=1.0" />' . "\n" .
        '<meta name="theme-color" content="#C1272D" />' . "\n" .
        '<meta name="description" content="' . $d . '" />' . "\n" .
        '<meta name="pagina-libera" content="' . htmlspecialchars($p['slug'], ENT_QUOTES) . '" />' . "\n" .
        '<title>' . $t . '</title>' . "\n" .
        '<link rel="canonical" href="' . htmlspecialchars($u, ENT_QUOTES) . '" />' . "\n" .
        '<meta property="og:type" content="website" />' . "\n" .
        '<meta property="og:title" content="' . $t . '" />' . "\n" .
        '<meta property="og:description" content="' . $d . '" />' . "\n" .
        '<meta property="og:url" content="' . htmlspecialchars($u, ENT_QUOTES) . '" />' . "\n" .
        '<meta property="og:image" content="' . htmlspecialchars($img, ENT_QUOTES) . '" />' . "\n" .
        '<link rel="icon" href="/assets/logo-ufficiale-fondo-rosso.png" />' . "\n" .
        '<link rel="stylesheet" href="/pagina-avvio.css" />' . "\n" .
        '<script type="module" src="/pagina-avvio.js"></script>' . "\n" .
        '</head>' . "\n" . '<body>' . "\n" . '<div id="root"></div>' . "\n" . '</body>' . "\n" . '</html>' . "\n";
}

// Riscrive i file pubblici: elenco delle pagine pubblicate, una .html per pagina, sitemap. Toglie i file delle pagine tolte.
function rigenera_pagine_pubbliche(): void
{
    assicura_cartelle();
    $stato = leggi_pagine();
    $attuali = [];
    $pubbliche = [];
    foreach ($stato['pagine'] as $p) {
        if (!empty($p['pubblicata'])) {
            $pubbliche[] = $p;
            $attuali[] = $p['slug'] . '.html';
        }
    }
    if ($pubbliche && (!is_file(SITE_ROOT . '/pagina-avvio.js') || !is_file(SITE_ROOT . '/pagina-avvio.css'))) {
        throw new RuntimeException('Mancano i file pagina-avvio.js / pagina-avvio.css del sito: carica l\'ultimo ZIP del sito e riprova.');
    }
    foreach ($stato['file'] as $vecchio) {
        if (!in_array($vecchio, $attuali, true) && preg_match('/^[a-z0-9-]+\.html$/', $vecchio) && !in_array(substr($vecchio, 0, -5), PAGINE_RISERVATE, true)) {
            @unlink(SITE_ROOT . '/' . $vecchio);
        }
    }
    foreach ($pubbliche as $p) {
        $f = SITE_ROOT . '/' . $p['slug'] . '.html';
        if (file_exists($f) && !in_array($p['slug'] . '.html', $stato['file'], true)) {
            throw new RuntimeException('Sul sito esiste già un file «' . $p['slug'] . '.html»: scegli un altro indirizzo.');
        }
        if (file_put_contents($f, pagina_html($p)) === false) {
            throw new RuntimeException('Non riesco a scrivere ' . $p['slug'] . '.html: controlla i permessi della cartella del sito.');
        }
        @chmod($f, 0644);
    }
    $d = leggi_json(DATI . '/pagine.json', ['pagine' => [], 'file' => []]);
    $d['file'] = $attuali;
    scrivi_json(DATI . '/pagine.json', $d);
    $pub = array_map(fn($p) => array_diff_key($p, ['aggiornata' => 1]) + ['aggiornata' => $p['aggiornata'] ?? ''], $pubbliche);
    scrivi_json(CONTENUTI_DIR . '/pagine.json', ['updated' => date('c'), 'pagine' => $pub]);
    @chmod(CONTENUTI_DIR . '/pagine.json', 0644);
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($pubbliche as $p) {
        $xml .= '  <url><loc>' . SITE_URL . '/' . $p['slug'] . '.html</loc><lastmod>' . substr((string)($p['aggiornata'] ?? date('c')), 0, 10) . '</lastmod></url>' . "\n";
    }
    file_put_contents(CONTENUTI_DIR . '/sitemap-pagine.xml', $xml . "</urlset>\n");
    @chmod(CONTENUTI_DIR . '/sitemap-pagine.xml', 0644);
}

function salva_pagina_libera(array $in): array
{
    $stato = leggi_pagine();
    $p = pulisci_pagina($in, $stato['pagine']);
    $trovata = false;
    foreach ($stato['pagine'] as $i => $altra) {
        if ($altra['id'] === $p['id']) {
            $stato['pagine'][$i] = $p;
            $trovata = true;
        }
    }
    if (!$trovata) {
        $stato['pagine'][] = $p;
    }
    $d = leggi_json(DATI . '/pagine.json', ['pagine' => [], 'file' => []]);
    $d['pagine'] = $stato['pagine'];
    scrivi_json(DATI . '/pagine.json', $d);
    rigenera_pagine_pubbliche();
    return $p;
}

function elimina_pagina_libera(string $id): void
{
    $d = leggi_json(DATI . '/pagine.json', ['pagine' => [], 'file' => []]);
    $d['pagine'] = array_values(array_filter($d['pagine'] ?? [], fn($p) => $p['id'] !== $id));
    scrivi_json(DATI . '/pagine.json', $d);
    rigenera_pagine_pubbliche();
}
