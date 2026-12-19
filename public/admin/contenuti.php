<?php
// Contenuti modificabili delle pagine: bozza, pubblicazione, versioni, foto.
// Il formato di ogni sezione è descritto in schema-contenuti.json.
declare(strict_types=1);

define('CONTENUTI_DIR', SITE_ROOT . '/contenuti-dati');
define('CONTENUTI_FOTO', SITE_ROOT . '/assets/contenuti');

function schema_contenuti(): array
{
    return leggi_json(ADMIN_DIR . '/schema-contenuti.json', ['sezioni' => []])['sezioni'];
}

function contenuti_pubblicati(): array
{
    return leggi_json(DATI . '/contenuti.json', []);
}

// La bozza è l'ultimo stato salvato; finché non c'è una bozza coincide con il pubblicato.
function contenuti_bozza(): array
{
    $b = leggi_json(DATI . '/contenuti-bozza.json', null);
    return is_array($b) ? $b : contenuti_pubblicati();
}

function ha_bozza(): bool
{
    return esiste_documento(DATI . '/contenuti-bozza.json')
        && json_encode(contenuti_bozza()) !== json_encode(contenuti_pubblicati());
}

function testo_pulito(string $s, int $max): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

function link_valido(string $s): string
{
    $s = trim($s);
    if ($s === '') {
        return '';
    }
    return preg_match('#^(/|\#|https://|http://|mailto:|tel:)[^\s<>"\']*$#i', $s) ? mb_substr($s, 0, 500) : '';
}

function foto_valida(string $s): string
{
    $s = trim($s);
    return preg_match('#^/assets/[A-Za-z0-9._/-]{1,200}\.(webp|png|jpg|jpeg|svg)$#', $s) && !str_contains($s, '..') ? $s : '';
}

// Tiene solo i campi previsti dallo schema, del tipo giusto e con lunghezze ragionevoli.
function pulisci_campi(array $campi, $dati): array
{
    $dati = is_array($dati) ? $dati : [];
    $out = [];
    foreach ($campi as $c) {
        $k = $c['k'];
        $v = $dati[$k] ?? null;
        switch ($c['t']) {
            case 'testo':
                $out[$k] = testo_pulito((string)($v ?? ''), 300);
                break;
            case 'testolungo':
                $out[$k] = testo_pulito((string)($v ?? ''), 5000);
                break;
            case 'nascosto':
                $out[$k] = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($v ?? ''));
                break;
            case 'link':
                $out[$k] = link_valido((string)($v ?? ''));
                break;
            case 'foto':
                $out[$k] = foto_valida((string)($v ?? ''));
                break;
            case 'bool':
                $out[$k] = (bool)$v;
                break;
            case 'scelta': {
                $ammessi = array_map(fn($o) => $o[0], $c['opzioni'] ?? []);
                $out[$k] = in_array($v, $ammessi, true) ? $v : ($ammessi[0] ?? '');
                break;
            }
            case 'righe':
                $out[$k] = array_values(array_map(fn($r) => testo_pulito((string)$r, 300), array_slice(is_array($v) ? $v : [], 0, (int)($c['max'] ?? 10))));
                break;
            case 'elenco':
                $voci = [];
                foreach (array_slice(is_array($v) ? $v : [], 0, 60) as $voce) {
                    $voci[] = pulisci_campi($c['campi'], $voce);
                }
                $out[$k] = $voci;
                break;
        }
    }
    return $out;
}

function salva_sezione_bozza(string $sezione, $dati): void
{
    $schema = schema_contenuti();
    if (!isset($schema[$sezione])) {
        throw new InvalidArgumentException('Sezione sconosciuta.');
    }
    $bozza = contenuti_bozza();
    $bozza[$sezione] = pulisci_campi($schema[$sezione]['campi'], $dati);
    scrivi_json(DATI . '/contenuti-bozza.json', $bozza);
}

function pubblica_contenuti(string $chi, string $nota = ''): void
{
    assicura_cartelle();
    $bozza = contenuti_bozza();
    $v = leggi_json(DATI . '/contenuti-versioni.json', ['voci' => []]);
    array_unshift($v['voci'], ['id' => date('YmdHis') . substr(bin2hex(random_bytes(2)), 0, 3), 'quando' => date('c'), 'chi' => $chi, 'nota' => testo_pulito($nota, 200), 'dati' => $bozza]);
    $v['voci'] = array_slice($v['voci'], 0, 40);
    scrivi_json(DATI . '/contenuti-versioni.json', $v);
    scrivi_json(DATI . '/contenuti.json', $bozza);
    scrivi_json(CONTENUTI_DIR . '/contenuti.json', ['updated' => date('c')] + $bozza);
    @chmod(CONTENUTI_DIR . '/contenuti.json', 0644);
}

// Salva una foto caricata per le pagine: la converte in WebP (max 2000 px) in assets/contenuti.
function salva_foto_contenuto(string $tmp, string $nomeOriginale): ?string
{
    $gd = carica_gd($tmp);
    if (!$gd) {
        return null;
    }
    $gd = ridimensiona($gd, 2000);
    if (!is_dir(CONTENUTI_FOTO)) {
        @mkdir(CONTENUTI_FOTO, 0755, true);
    }
    $base = slug(pathinfo($nomeOriginale, PATHINFO_FILENAME)) ?: 'foto';
    $nome = $base . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.webp';
    imagewebp($gd, CONTENUTI_FOTO . '/' . $nome, 82);
    @chmod(CONTENUTI_FOTO . '/' . $nome, 0644);
    $w = imagesx($gd);
    $h = imagesy($gd);
    imagedestroy($gd);
    if (($pdo = db()) !== null) {
        try {
            $st = $pdo->prepare('INSERT IGNORE INTO fp_media (percorso, descrizione, larghezza, altezza, autore, creato) VALUES (?, ?, ?, ?, ?, NOW())');
            $st->execute(['/assets/contenuti/' . $nome, '', $w, $h, utente_corrente()['nome'] ?? '']);
        } catch (PDOException $e) {
        }
    }
    return '/assets/contenuti/' . $nome;
}
