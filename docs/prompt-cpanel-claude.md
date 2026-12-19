# Prompt per Claude nella chat laterale del browser (cPanel)

Come si usa: apri cPanel nel browser, apri la chat laterale di Claude, incolla tutto il testo qui sotto
(dal riquadro in giù) e carica/indica il file ZIP `foiano-pallavolo-sito-completo.zip`.
Non scrivere password nella chat: gli account li crei tu direttamente nel backoffice.

---

Sei il mio assistente tecnico. Sto lavorando nel cPanel del dominio **www.foianopallavolo.it**.
Devi guidarmi (e, dove possibile, eseguire tu stesso i click) per installare e far funzionare il
backoffice del sito, che sta nella cartella `admin/` dentro il file ZIP del sito.
Procedi UN PASSO ALLA VOLTA, dimmi cosa stai per fare e aspetta il mio ok prima di qualsiasi
operazione che cancella o sovrascrive file. Non chiedermi mai le password di altri e non
scrivere password in chat: le credenziali le inserisco io nelle schermate.

## Contesto
- Sito statico (React) + backoffice in PHP (>= 8.1), senza database. Dominio principale: la
  document root è `public_html/` (verifica in cPanel > Domini).
- Il backoffice salva i dati in `public_html/admin/dati/` (privata, protetta da `.htaccess`), le foto
  in `public_html/assets/galleria-extra/` e l'elenco pubblico in `public_html/galleria-dati/`.
- Queste cartelle (`admin/dati`, `assets/galleria-extra`, `galleria-dati`) NON stanno nello ZIP e
  NON vanno MAI cancellate o sovrascritte negli aggiornamenti successivi.

## Passi da eseguire
1. **Backup prima di tutto**: in cPanel > Backup (o Gestione file) fai un backup completo/della
   home. Se esiste già `public_html/admin/dati/`, segnalamelo: significa che il backoffice è già installato.
2. **PHP**: in cPanel > "Seleziona versione PHP" (MultiPHP Manager) imposta PHP 8.1 o superiore
   (meglio 8.2/8.3) per il dominio. Controlla che siano attive le estensioni: `gd` (con supporto WebP),
   `zip`, `curl`, `mbstring`, `fileinfo`, `json`. Attivale se mancano.
3. **Limiti PHP**: in "Seleziona versione PHP > Opzioni" imposta, se possibile,
   `upload_max_filesize = 40M`, `post_max_size = 200M`, `max_execution_time = 300`,
   `memory_limit = 512M`, `max_file_uploads = 30`. (Il file `admin/.user.ini` li propone già:
   se l'host li ignora, impostali da qui.)
4. **Caricamento file**: in Gestione file apri `public_html`, carica lo ZIP del sito e usa "Estrai"
   direttamente in `public_html`. Non cancellare nulla a mano prima: l'estrazione sovrascrive solo i
   file del sito. Poi elimina lo ZIP. Verifica che esistano `public_html/admin/index.php`,
   `public_html/admin/api.php`, `public_html/admin/novita.json`, `public_html/index.html`.
5. **Permessi**: cartelle 755, file 644. Verifica che PHP possa SCRIVERE in `public_html/admin/dati/`
   (se non esiste la crea, 755), `public_html/assets/galleria-extra/` e `public_html/galleria-dati/`
   (creale se mancano, 755). Se il backoffice più avanti segnala "cartella non scrivibile", porta
   quella cartella a 775.
6. **HTTPS**: verifica che il sito risponda su `https://www.foianopallavolo.it` con certificato valido
   (cPanel > SSL/TLS Status > esegui AutoSSL se serve) e che `http://` rimandi a `https://`.
7. **Protezione dati**: apri nel browser `https://www.foianopallavolo.it/admin/dati/utenti.json`
   e `https://www.foianopallavolo.it/admin/lib.php`: devono dare errore 403/404 (MAI mostrare contenuto).
   Se mostrano qualcosa, fermati e dimmelo subito: il file `.htaccess` non è attivo (potrebbe servire
   AllowOverride o l'host è su Nginx: in quel caso va chiesto al supporto di bloccare `admin/dati`).
8. **Primo accesso**: apri `https://www.foianopallavolo.it/admin/`. Il primo utente si crea con un
   "codice di installazione" che sta nel file `public_html/admin/dati/codice-installazione.txt`
   (aprilo in Gestione file e dimmi SOLO dove si trova, il codice lo copio io). Crea il mio
   utente amministratore con una password di almeno 12 caratteri.
9. **Controllo del server**: nel backoffice, menu "Controllo del server": tutte le voci devono essere
   verdi (GD/WebP, zip, curl, scrittura cartelle, avvio in background). Per ogni voce rossa dimmi
   come correggerla in cPanel.
10. **Prova completa**: crea una partita di prova (non pubblicata) con un piccolo ZIP di 3-4 foto
    ospitato sul dominio o su un link Google Drive condiviso "Chiunque abbia il link"; verifica che le
    foto vengano importate, poi aprila, imposta la copertina, pubblicala, controlla che compaia in
    `https://www.foianopallavolo.it/galleria` nel gruppo anno/squadra giusto, quindi eliminala.
11. **Altri utenti**: nel menu "Utenti" creo io gli account (uno per persona). Tu spiegami solo come.
12. **Backup automatico**: in cPanel > Backup, controlla che i backup automatici includano
    `public_html/admin/dati` e `public_html/assets/galleria-extra` (sono dati che esistono solo sul server).
13. **Robots e sitemap**: verifica che `https://www.foianopallavolo.it/robots.txt` contenga
    `Disallow: /admin/` e che `https://www.foianopallavolo.it/sitemap.xml` si apra.

## Aggiornamenti futuri del sito
Quando carico un nuovo ZIP del sito: fai SEMPRE un backup, estrai sopra `public_html` senza cancellare
nulla, non toccare `admin/dati`, `assets/galleria-extra`, `galleria-dati`. Poi apri il backoffice: nel
"Registro attività" deve comparire "Nuova versione del sito caricata".

## Regole
- Un passo alla volta, con l'esito di ciascuno ("ok" / "problema + causa + rimedio").
- Mai cancellare cartelle o file di dati senza il mio ok esplicito.
- Mai aprire il sito ad altri servizi o cambiare DNS/email/altri siti dell'account.
- Se un passo non è possibile dal tuo browser, dimmi il percorso esatto nei menu di cPanel.
- Alla fine fammi un riepilogo: cosa è stato fatto, cosa è verde, cosa resta da fare.
