<?php
// Importazione delle foto di un album da un link: scarica, estrae, toglie i doppioni, converte in webp.
// Si lancia in secondo piano (worker.php) oppure, se il server non lo permette, dopo la risposta alla richiesta.

declare(strict_types=1);

require_once __DIR__ . '/lib.php';

function stato_album(string $id, array $campi): void
{
    modifica_archivio(function (&$arch) use ($id, $campi) {
        foreach ($arch['albums'] as &$a) {
            if ($a['id'] === $id) {
                $a = array_merge($a, $campi);
            }
        }
    });
}

// Trasforma il link incollato in un indirizzo scaricabile. Restituisce [url, errore].
function indirizzo_scaricabile(string $link): array
{
    $link = trim($link);
    if (!preg_match('~^https?://~i', $link)) {
        return [null, 'Il link deve iniziare con http:// o https://.'];
    }
    $host = strtolower((string)parse_url($link, PHP_URL_HOST));
    if (str_contains($host, 'drive.google.com') || str_contains($host, 'docs.google.com')) {
        if (preg_match('~/folders/~', $link)) {
            return [null, 'Questo è il link di una cartella di Drive. In Drive seleziona la cartella → clic destro → Scarica: si crea uno ZIP. Caricalo sul sito (cPanel) o in un file condiviso e incolla il link dello ZIP.'];
        }
        if (preg_match('~/d/([A-Za-z0-9_-]{10,})~', $link, $m) || preg_match('~[?&]id=([A-Za-z0-9_-]{10,})~', $link, $m)) {
            return ['https://drive.usercontent.google.com/download?id=' . $m[1] . '&export=download&confirm=t', null];
        }
        return [null, 'Non riesco a leggere il codice del file in questo link di Drive.'];
    }
    if (str_contains($host, 'wetransfer.com') || str_contains($host, 'we.tl')) {
        return [null, 'I link di WeTransfer non si possono scaricare in automatico. Scarica lo ZIP e caricalo sul sito (cPanel), oppure usa Drive o Dropbox.'];
    }
    if (str_contains($host, 'dropbox.com')) {
        $link = preg_replace('~([?&])dl=0~', '$1dl=1', $link);
        if (!str_contains($link, 'dl=1')) {
            $link .= (str_contains($link, '?') ? '&' : '?') . 'dl=1';
        }
        return [$link, null];
    }
    return [$link, null];
}

function scarica(string $url, string $destinazione, callable $avanza): ?string
{
    for ($tentativo = 0; $tentativo < 3; $tentativo++) {
        $h = fopen($destinazione, 'wb');
        $ultimo = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $h,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; FoianoBackoffice/1.0)',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $tot, $fatto) use ($avanza, &$ultimo) {
                if (time() - $ultimo >= 2) {
                    $ultimo = time();
                    $avanza((int)$fatto, (int)$tot);
                }
                return 0;
            },
            // il link deve restare su http/https
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        $ok = curl_exec($ch);
        $codice = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $tipo = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $errore = curl_error($ch);
        curl_close($ch);
        fclose($h);
        if (!$ok || $codice >= 400) {
            if ($tentativo < 2 && ($codice === 0 || $codice >= 500)) {
                sleep(3);
                continue;
            }
            return 'Download non riuscito' . ($codice ? ' (errore ' . $codice . ')' : '') . ($errore ? ': ' . $errore : '') . '. Controlla che il link sia condiviso con «chiunque abbia il link».';
        }
        // Drive, per i file grandi, risponde con una pagina HTML con un modulo di conferma.
        if (stripos($tipo, 'text/html') !== false && filesize($destinazione) < 3000000) {
            $html = (string)file_get_contents($destinazione);
            if (preg_match('~<form[^>]+action="([^"]+)"~i', $html, $f) && str_contains($f[1], 'google')) {
                preg_match_all('~<input[^>]+type="hidden"[^>]+name="([^"]+)"[^>]+value="([^"]*)"~i', $html, $campi, PREG_SET_ORDER);
                $q = [];
                foreach ($campi as $c) {
                    $q[html_entity_decode($c[1])] = html_entity_decode($c[2]);
                }
                $url = html_entity_decode($f[1]) . '?' . http_build_query($q);
                continue;
            }
            return 'Il link non porta a un file scaricabile (apre una pagina web). Controlla la condivisione del file.';
        }
        return null;
    }
    return 'Download non riuscito.';
}

function firma_immagine($gd): string
{
    $p = imagecreatetruecolor(24, 24);
    imagecopyresampled($p, $gd, 0, 0, 0, 0, 24, 24, imagesx($gd), imagesy($gd));
    $s = '';
    for ($y = 0; $y < 24; $y++) {
        for ($x = 0; $x < 24; $x++) {
            $c = imagecolorat($p, $x, $y);
            $s .= chr((int)round((0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255))));
        }
    }
    imagedestroy($p);
    return $s;
}

function distanza_firme(string $a, string $b): float
{
    $t = 0;
    $n = strlen($a);
    for ($i = 0; $i < $n; $i++) {
        $t += abs(ord($a[$i]) - ord($b[$i]));
    }
    return $t / $n;
}

function carica_gd(string $file)
{
    $info = @getimagesize($file);
    if (!$info) {
        return null;
    }
    $gd = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file),
        default => null,
    };
    if (!$gd) {
        return null;
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($file);
        $o = $ex['Orientation'] ?? 1;
        $gd = match ($o) {
            3 => imagerotate($gd, 180, 0),
            6 => imagerotate($gd, -90, 0),
            8 => imagerotate($gd, 90, 0),
            default => $gd,
        };
    }
    return $gd;
}

function ridimensiona($gd, int $lato)
{
    $w = imagesx($gd);
    $h = imagesy($gd);
    $max = max($w, $h);
    if ($max <= $lato) {
        return $gd;
    }
    $r = $lato / $max;
    return imagescale($gd, (int)round($w * $r), (int)round($h * $r), IMG_BICUBIC);
}

// Converte una foto: se non è un doppione la salva come NN.webp (grande) e NN-t.webp (miniatura)
// e la aggiunge a $foto. Restituisce 'ok', 'doppia' oppure 'errore'.
function converti_file(string $file, string $cartella, array &$foto, array &$firme, int &$ultimo): string
{
    $gd = carica_gd($file);
    if (!$gd) {
        return 'errore';
    }
    $firma = firma_immagine($gd);
    foreach ($firme as $f) {
        if ($f !== '' && strlen($f) === strlen($firma) && distanza_firme($f, $firma) < 2.0) {
            imagedestroy($gd);
            return 'doppia';
        }
    }
    $grande = ridimensiona($gd, 1800);
    $miniatura = ridimensiona($grande, 700);
    $ultimo++;
    $nome = str_pad((string)$ultimo, 2, '0', STR_PAD_LEFT);
    if (!is_dir($cartella)) {
        mkdir($cartella, 0755, true);
    }
    imagewebp($grande, $cartella . '/' . $nome . '.webp', 78);
    imagewebp($miniatura, $cartella . '/' . $nome . '-t.webp', 74);
    @chmod($cartella . '/' . $nome . '.webp', 0644);
    @chmod($cartella . '/' . $nome . '-t.webp', 0644);
    $foto[] = ['file' => $nome, 'width' => imagesx($grande), 'height' => imagesy($grande), 'sig' => base64_encode($firma)];
    $firme[] = $firma;
    if ($miniatura !== $grande) {
        imagedestroy($miniatura);
    }
    if ($grande !== $gd) {
        imagedestroy($grande);
    }
    imagedestroy($gd);
    return 'ok';
}

function esegui_lavoro(string $id): void
{
    @ini_set('memory_limit', '-1');
    @set_time_limit(0);
    ignore_user_abort(true);
    $lock = fopen(DATI . '/lavoro-' . $id . '.lock', 'c');
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        return; // già in corso
    }
    $tmp = DATI . '/tmp/' . $id;
    try {
        $archivio = leggi_archivio();
        $album = null;
        foreach ($archivio['albums'] as $a) {
            if ($a['id'] === $id) {
                $album = $a;
            }
        }
        if (!$album || empty($album['job']['link'])) {
            return;
        }
        rimuovi_cartella($tmp);
        mkdir($tmp, 0755, true);
        $cartellaFoto = FOTO_DIR . '/' . $id;
        if (!is_dir($cartellaFoto)) {
            mkdir($cartellaFoto, 0755, true);
        }

        // 1. download
        [$url, $err] = indirizzo_scaricabile((string)$album['job']['link']);
        if ($err) {
            throw new RuntimeException($err);
        }
        stato_album($id, ['status' => 'working', 'step' => 'Download in corso…', 'progress' => 0]);
        $zipFile = $tmp . '/arch.zip';
        $err = scarica($url, $zipFile, function ($fatto, $tot) use ($id) {
            $mb = round($fatto / 1048576);
            stato_album($id, ['step' => 'Download in corso: ' . $mb . ' MB' . ($tot > 0 ? ' su ' . round($tot / 1048576) : ''), 'progress' => $tot > 0 ? (int)($fatto / $tot * 30) : 5]);
        });
        if ($err) {
            throw new RuntimeException($err);
        }

        // 2. elenco delle immagini nello ZIP
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('Il file scaricato non è uno ZIP valido.');
        }
        $voci = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string)$zip->getNameIndex($i);
            $base = basename($nome);
            if (str_ends_with($nome, '/') || str_contains($nome, '__MACOSX') || str_starts_with($base, '.')) {
                continue;
            }
            if (preg_match('~\.(jpe?g|png|webp)$~i', $base)) {
                $voci[] = [$i, $base];
            }
        }
        if (!$voci) {
            throw new RuntimeException('Nello ZIP non ci sono foto (JPG, PNG o WebP).');
        }
        usort($voci, fn($x, $y) => strnatcasecmp($x[1], $y[1]));

        // 3. conversione, una foto alla volta
        $foto = $album['photos'] ?? [];
        $ultimo = 0;
        foreach ($foto as $f) {
            $ultimo = max($ultimo, (int)$f['file']);
        }
        $firme = array_map(fn($f) => base64_decode($f['sig'] ?? ''), $foto);
        $aggiunte = 0;
        $doppie = 0;
        $errori = 0;
        $totale = count($voci);
        foreach ($voci as $n => [$indice, $base]) {
            if ($n % 3 === 0) {
                stato_album($id, ['step' => 'Conversione delle foto: ' . ($n + 1) . ' di ' . $totale, 'progress' => 30 + (int)($n / $totale * 68)]);
            }
            $grezzo = $tmp . '/orig';
            $in = $zip->getStream($zip->getNameIndex($indice));
            if (!$in) {
                $errori++;
                continue;
            }
            $o = fopen($grezzo, 'wb');
            stream_copy_to_stream($in, $o);
            fclose($o);
            fclose($in);
            $esito = converti_file($grezzo, $cartellaFoto, $foto, $firme, $ultimo);
            @unlink($grezzo);
            if ($esito === 'ok') {
                $aggiunte++;
            } elseif ($esito === 'doppia') {
                $doppie++;
            } else {
                $errori++;
            }
            if ($aggiunte % 10 === 0) {
                stato_album($id, ['photos' => $foto]);
            }
        }
        $zip->close();
        if (!$aggiunte && !$foto) {
            throw new RuntimeException('Nessuna foto utilizzabile nello ZIP.');
        }
        $copertina = $album['cover'] ?: ($foto[0]['file'] ?? '');
        stato_album($id, [
            'status' => 'ready', 'step' => 'Pronto', 'progress' => 100, 'photos' => $foto, 'cover' => $copertina, 'job' => null,
            'report' => ['aggiunte' => $aggiunte, 'doppie' => $doppie, 'errori' => $errori],
        ]);
        pubblica_elenco();
    } catch (Throwable $e) {
        stato_album($id, ['status' => 'error', 'step' => $e->getMessage(), 'job' => null]);
    } finally {
        rimuovi_cartella($tmp);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
