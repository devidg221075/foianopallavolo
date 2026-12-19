# Piano: modifica dei contenuti del sito dal backoffice

Decisioni prese con il committente:
- **A tappe**, partendo dalle pagine più usate; ogni tappa è già utilizzabile.
- **Editor a campi per sezione + blocchi aggiungibili** (testo, foto, galleria, pulsante) in alcune pagine.
- **Nuove pagine** con indirizzo pulito `/nome-pagina.html`, inserite nel menu e nella sitemap.
- **Permessi:** tutti gli utenti possono fare tutto.
- **Sicurezza:** bozza → anteprima → pubblica; ogni pubblicazione salva una versione e si può ripristinare; tutto nel registro attività.

## Architettura
1. **Schema dei contenuti** (`src/content/schema.js`): per ogni pagina elenca sezioni e campi (tipo: testo breve, testo ricco, foto, link, elenco di voci…), con etichette in italiano e **valore predefinito** (i testi attuali del sito). È l'unica fonte di verità.
2. Uno script di build ne ricava `public/admin/schema-contenuti.json`, da cui il backoffice disegna i moduli.
3. **Dati**: documenti `contenuti` (pubblicato), `contenuti-bozza` e `contenuti-versioni` (database, con copia su file come per gli altri dati). Il pubblicato viene scritto anche in `contenuti-dati/contenuti.json` (file pubblico).
4. **Sito**: un hook `useContenuto("home.hero.titolo")` restituisce il valore salvato oppure il predefinito. Il file si carica una volta, come già avviene per partite e album, quindi non serve ricostruire il sito per ogni modifica. Se il file manca il sito resta identico a oggi.
5. **Foto**: caricamento dal backoffice (conversione WebP come per la galleria) in `assets/contenuti/`.
6. **Nuove pagine**: il backoffice crea `/slug.html` copiando un modello della pagina, aggiorna menu e `sitemap.xml`.

## Tappe
1. Base (schema, hook, bozza/pubblica/versioni, caricamento foto) + **Home con lo slider**, **menu**, **footer**, **Contatti**.
2. **Il club** e **Dal 1976** (storia), notizie.
3. Pagine **squadre** e **sponsor**.
4. **Nuove pagine** con blocchi.


## Stato tappe
- Tappa 1 (2.2.0): Home·slider, menu, footer, Contatti, contatti del club.
- Tappa 2 (2.4.0): Il club, Dal 1976, Notizie (rassegna stampa, `useNews`), contatti nelle finestre/fascia rossa da «Contatti del club».
- Tappa 3 (2.5.0): pagine squadre (testi, foto, rosa, staff) e Sponsor (loghi partner).
- Tappa 4 (2.5.0): nuove pagine con blocchi (`pagine.php`, `pagina-avvio.js/css` generati dalla build, `/nome.html` scritto dal backoffice, menu e sitemap automatici).
- Panoramica (2.5.0): schermata iniziale ispirata al mock-up; statistiche anonime con `public/api/visita.php` (dati in `admin/dati/statistiche.json`).
