# Backoffice della galleria — installazione e uso

Il backoffice è nella cartella `admin/` del sito: si apre da `https://www.foianopallavolo.it/admin/`.
Non usa database. Scrive direttamente sul sito, quindi quello che carichi è online subito (se pubblichi l'album).

## Cosa deve avere il server (cPanel)
- PHP **8.1 o più recente** (cPanel → *MultiPHP Manager*).
- Estensioni PHP attive: **gd** (con supporto WebP), **zip**, **curl**, **mbstring** (cPanel → *Select PHP Version* → *Extensions*).
- Spazio libero: l'ZIP scaricato (anche 1–2 GB) resta sul server solo durante l'importazione, poi si cancella.
Dopo l'installazione la pagina **Server** del backoffice mostra tutto questo con «sì/no».

## Installazione, passo per passo
1. **Copia di sicurezza**: cPanel → *Backup* → scarica un backup della cartella principale del sito (`public_html`).
2. **Carica lo ZIP del sito** (quello esportato, che ora contiene anche `admin/`): cPanel → *Gestione file* → apri la cartella principale del dominio `www.foianopallavolo.it` (di solito `public_html`) → *Carica* → scegli lo ZIP → torna alla cartella → clic destro sullo ZIP → *Estrai*. Se chiede di sovrascrivere, conferma.
3. Apri `https://www.foianopallavolo.it/admin/`. La prima volta compare «Prima configurazione».
4. **Codice di installazione**: in *Gestione file* apri `admin/dati/codice-installazione.txt` (la cartella `dati` viene creata proprio quando apri la pagina del punto 3) e copia il codice. Serve solo per creare il primo utente.
5. Inserisci codice, nome, e-mail e password (almeno 12 caratteri). Sei dentro.
6. Apri **Server** (in alto): devono essere «sì» GD/WebP, ZIP, cURL, cartelle scrivibili. Se qualcosa è «no», scrivimi cosa vedi.
7. **Prova**: «+ Nuova partita» con un ZIP piccolo, poi «Pubblica sul sito» e controlla `galleria.html`.
8. **Altre persone**: *Utenti* → «Aggiungi una persona» (nome, e-mail, password). Ognuno ha il proprio accesso.

## Come si carica una partita
«+ Nuova partita»: la nostra squadra, squadra di casa, squadra ospite (c'è il tasto per scambiarle), data (da qui si ricava l'anno), campionato.
Poi il **link** con le foto e/o le **foto singole** dal computer. L'album nasce in **bozza**: scegli la copertina e premi «Pubblica sul sito».
Sul sito le partite sono raggruppate per **anno** e, dentro l'anno, per **squadra**.

### Link accettati
- **Google Drive**: file ZIP condiviso con «chiunque abbia il link» (link del tipo `drive.google.com/file/d/…`). Le **cartelle** di Drive non si possono scaricare in automatico: in Drive → clic destro sulla cartella → *Scarica* → ottieni uno ZIP → caricalo su Drive come file e condividi quello, oppure caricalo sul sito (cPanel) e incolla il suo indirizzo.
- **Dropbox**: link condiviso a un ZIP.
- **ZIP sul nostro sito**: carichi lo ZIP da cPanel e incolli `https://www.foianopallavolo.it/nomefile.zip`.
- WeTransfer non è supportato (non offre download diretti).

## Cosa NON viene cancellato quando carichi un nuovo ZIP del sito
Lo ZIP del sito non contiene `admin/dati/`, `galleria-dati/` e `assets/galleria-extra/`: si sovrascrive il resto, ma queste cartelle restano. **Sono però solo sul server**: includile nei backup di cPanel.

## Sicurezza
Password con almeno 12 caratteri; dopo 6 tentativi sbagliati si aspetta 15 minuti; ogni azione richiede una chiave di sessione (CSRF); la cartella `admin/dati/` è chiusa dal web (`.htaccess`); `/admin/` non è indicizzato dai motori di ricerca.


## Menu, registro attività e novità del sito
- Il menu a sinistra (in alto su telefono) raggruppa le sezioni: Galleria fotografica, Calendario e risultati (in arrivo) e Amministrazione.
- In fondo a ogni pagina c'è l'**ultimo intervento** (chi, quando, cosa). Il **Registro attività** elenca le ultime 300 azioni.
- **Novità del sito**: il file `admin/novita.json` elenca le versioni. Ad ogni caricamento manuale dello ZIP, aggiungi in testa una voce e aumenta `versione`: al primo accesso il backoffice scrive nel registro "Nuova versione del sito caricata" a nome dell'Amministratore del sito.
- Prompt pronto per la chat di Claude nel browser su cPanel: `docs/prompt-cpanel-claude.md`.

## Installazione guidata e database
Al primo accesso a `/admin/` parte l'installazione guidata: codice (file `admin/dati/codice-installazione.txt`), controllo del server, database MySQL (facoltativo, si può saltare) e creazione del primo utente. Il database si collega anche in seguito da «Controllo del server».
- Da cPanel → «Database MySQL»: crea database e utente, assegna all'utente tutti i privilegi, poi inserisci i dati nel wizard. La password è salvata solo in `admin/dati/config-db.json` (cartella protetta).
- Nel database stanno album, partite, utenti e registro (tabella `fp_documenti`). Ogni salvataggio lascia anche una copia su file in `admin/dati`. Se il database non risponde si lavora sui file e, al ritorno del database, i dati più recenti vengono rimandati da soli.
- Le foto restano in `assets/galleria-extra` (backup di cPanel). «Scarica il backup dei dati» dà uno ZIP con i dati in JSON.
- Partite e risultati: inseriti dal backoffice, sono pubblicati in `calendario-dati/partite.json` e uniti alle partite FIPAV nelle pagine pubbliche.

## Contenuti delle pagine (tappa 1)
Menu «Pagine del sito»: Home · slider, Menu, Footer, Pagina Contatti, Contatti del club, Pubblicazioni e versioni.
- Le modifiche si salvano in **bozza**; «Anteprima sul sito» apre `/?anteprima=1` (serve aver fatto l'accesso al backoffice) e mostra la bozza; «Salva e pubblica» la mette online e salva una versione (ultime 40) ripristinabile da «Pubblicazioni e versioni».
- Il sito legge `contenuti-dati/contenuti.json` (cartella creata dal backoffice, non presente nello ZIP). Senza quel file, o per le sezioni mai modificate, restano i testi scritti nel sito.
- I campi di ogni sezione sono descritti in `admin/schema-contenuti.json`.
- Foto caricate: `assets/contenuti/` (da includere nei backup di cPanel).

## Importare ciò che c'è già
- **Album:** in «Album e partite» compare «Importa gli album già presenti sul sito». Le foto vengono copiate in `assets/galleria-extra`; gli album diventano modificabili (anno, squadra, copertina, foto). Quelli importati non si eliminano, si nascondono. Dopo ogni nuovo album aggiunto nel codice, rigenera l'elenco con `node scripts/galleria/esporta-album.mjs`.
- **Partite:** la Serie C si legge da FIPAV (sola lettura) e ogni gara ha «Correggi a mano»; eliminare la correzione riporta all'automatico.

## Nuove pagine e statistiche (2.5.0)
- **Nuove pagine**: dal menu «Pagine del sito → Nuove pagine». Il backoffice scrive `/nome-pagina.html` nella cartella del sito (serve che PHP possa scrivere in `public_html`, come per le foto) e aggiorna `contenuti-dati/pagine.json` e `contenuti-dati/sitemap-pagine.xml`. Le pagine usano `pagina-avvio.js/.css`, file che ogni nuovo ZIP del sito rigenera: dopo un aggiornamento le pagine create restano valide.
- **Statistiche**: il sito chiama `api/visita.php` a ogni pagina vista. Niente cookie né indirizzi IP salvati: un codice anonimo che cambia ogni giorno conta i visitatori. I bot noti sono ignorati. Dati in `admin/dati/statistiche.json` (ultimi 120 giorni).
