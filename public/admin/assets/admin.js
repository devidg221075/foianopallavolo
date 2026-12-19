"use strict";
// Backoffice Foiano Pallavolo - gestione della galleria. Nessuna libreria: JavaScript semplice.

const app = document.getElementById("app");
let csrf = "";
let sessione = null;
let albums = [];
let daImportare = 0;
let vista = { nome: "elenco" };
let timer = null;

const MESI = ["", "gennaio", "febbraio", "marzo", "aprile", "maggio", "giugno", "luglio", "agosto", "settembre", "ottobre", "novembre", "dicembre"];

// Piccolo costruttore di elementi: sempre textContent, mai innerHTML, così i testi non possono inserire codice.
function h(tag, attrs, ...figli) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === false || v == null) continue;
    if (k === "class") el.className = v;
    else if (k.startsWith("on")) el.addEventListener(k.slice(2), v);
    else if (k === "value") el.value = v;
    else if (k === "style") el.style.cssText = v; // via CSSOM: la CSP vieta solo l'attributo style scritto nell'HTML
    else el.setAttribute(k, v === true ? "" : v);
  }
  for (const f of figli.flat()) {
    if (f == null || f === false) continue;
    el.append(f.nodeType ? f : document.createTextNode(String(f)));
  }
  return el;
}

async function api(azione, dati, metodo) {
  const post = dati !== undefined || metodo === "POST";
  const opzioni = { method: post ? "POST" : "GET", credentials: "same-origin", headers: {} };
  if (post) {
    opzioni.headers["X-CSRF"] = csrf;
    if (dati instanceof FormData) opzioni.body = dati;
    else {
      opzioni.headers["Content-Type"] = "application/json";
      opzioni.body = JSON.stringify(dati || {});
    }
  }
  const r = await fetch("api.php?a=" + azione, opzioni);
  let json = {};
  try {
    json = await r.json();
  } catch {
    json = { errore: "Risposta non valida dal server (" + r.status + ")." };
  }
  if (!r.ok) {
    if (r.status === 401 && azione !== "accedi") {
      sessione = null;
      disegna();
    }
    throw new Error(json.errore || "Errore " + r.status);
  }
  return json;
}

function dataIt(iso) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || "");
  return m ? Number(m[3]) + " " + MESI[Number(m[2])] + " " + m[1] : "";
}

function messaggio(testo, ok) {
  return h("p", { class: "msg" + (ok ? " ok" : ""), role: "status" }, testo);
}

function mostra(contenuto) {
  app.replaceChildren(...[].concat(contenuto));
}

// ---------- accesso ----------
function logo() {
  return h("img", { src: "/assets/logo-ufficiale-fondo-rosso.png", alt: "Foiano Pallavolo" });
}

// Modulo per collegare il database MySQL: serve sia all'installazione guidata sia alla pagina «Controllo del server».
function formDatabase(codice, alTermine, saltabile) {
  const msg = h("div");
  const campi = {};
  const campo = (k, et, tipo, valore, extra) => { campi[k] = h("input", Object.assign({ type: tipo, id: "d-" + k, value: valore, autocomplete: "off" }, extra)); return h("div", {}, h("label", { for: "d-" + k }, et), campi[k]); };
  const dati = (salva) => ({ codice, salva, host: campi.host.value, db: campi.db.value, utente: campi.utente.value, password: campi.password.value });
  const esegui = async (salva) => {
    msg.replaceChildren(messaggio(salva ? "Preparo il database e trasferisco i dati…" : "Provo la connessione…", true));
    try {
      const r = await api("wizard-database", dati(salva));
      if (!salva) msg.replaceChildren(messaggio("Connessione riuscita. Premi «Salva e collega» per usarlo.", true));
      else { msg.replaceChildren(messaggio("Database collegato" + (r.trasferiti.length ? ": trasferiti " + r.trasferiti.join(", ") + "." : "."), true)); alTermine(true); }
    } catch (err) { msg.replaceChildren(messaggio(err.message)); }
  };
  return h("div", {},
    h("p", { class: "aiuto" }, "Crea da cPanel → «Database MySQL» un database, un utente e la password, e assegna l’utente al database con tutti i privilegi. Poi inserisci qui i dati: la password resta salvata solo sul server, nella cartella protetta admin/dati."),
    h("div", { class: "griglia2" },
      campo("host", "Server del database", "text", "localhost"),
      campo("db", "Nome del database", "text", "", { placeholder: "es. utente_foiano" }),
      campo("utente", "Utente del database", "text", "", { placeholder: "es. utente_foiano" }),
      campo("password", "Password del database", "password", "", { autocomplete: "new-password" })),
    msg,
    h("p", {}, h("button", { class: "btn sec", type: "button", onclick: () => esegui(false) }, h("span", {}, "Prova la connessione")), " ",
      h("button", { class: "btn", type: "button", onclick: () => esegui(true) }, h("span", {}, "Salva e collega")),
      saltabile ? [" ", h("button", { class: "btn sec", type: "button", onclick: () => alTermine(false) }, h("span", {}, "Salta: uso solo i file"))] : null));
}

function schermataAccesso() {
  const msg = h("div");
  if (sessione.installato) {
    const inputs = {};
    const form = h("form", { onsubmit: async (e) => {
      e.preventDefault();
      try {
        await api("accedi", { email: inputs.email.value, password: inputs.password.value });
        await avvia();
      } catch (err) { msg.replaceChildren(messaggio(err.message)); }
    } },
    [["email", "E-mail", "email"], ["password", "Password", "password"]].flatMap(([k, etichetta, tipo]) => {
      inputs[k] = h("input", { type: tipo, id: "c-" + k, required: true, autocomplete: k === "password" ? "current-password" : "username" });
      return [h("label", { for: "c-" + k }, etichetta), inputs[k]];
    }).concat([h("p", {}, h("button", { class: "btn", type: "submit" }, h("span", {}, "Accedi")))]));
    mostra(h("div", { class: "login" }, logo(), h("h2", {}, "Backoffice galleria"), msg, form));
    return;
  }
  // ---- installazione guidata: codice → controlli → database → primo utente ----
  let passo = 1;
  let codice = "";
  const finestra = h("div", { class: "login ampio" });
  const intestazione = () => h("p", { class: "passi" }, ["1 · Codice", "2 · Server", "3 · Database", "4 · Primo utente"].map((t, i) => h("span", { class: i + 1 === passo ? "attivo" : i + 1 < passo ? "fatto" : "" }, t)));
  const disegnaPasso = async () => {
    const corpo = h("div");
    finestra.replaceChildren(logo(), h("h2", {}, "Installazione guidata"), intestazione(), corpo);
    if (passo === 1) {
      const c = h("input", { type: "text", id: "w-codice", autocomplete: "off" });
      corpo.append(h("p", { class: "aiuto" }, "Il codice di installazione è nel file admin/dati/codice-installazione.txt: aprilo da cPanel → Gestione file."),
        h("label", { for: "w-codice" }, "Codice di installazione"), c, msg,
        h("p", {}, h("button", { class: "btn", type: "button", onclick: async () => {
          try { codice = c.value.trim(); await api("wizard-controlli", { codice }); msg.replaceChildren(); passo = 2; disegnaPasso(); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
        } }, h("span", {}, "Avanti"))));
    } else if (passo === 2) {
      const r = await api("wizard-controlli", { codice });
      const d = r.diagnostica;
      const riga = (nome, ok, nota) => h("tr", {}, h("td", {}, nome), h("td", { class: ok ? "si" : "no" }, ok ? "ok" : "da sistemare"), h("td", {}, ok ? "" : nota));
      corpo.append(h("table", { class: "tabella" },
        riga("Versione PHP " + d.php, parseFloat(d.php) >= 8.1, "serve PHP 8.1 o superiore (cPanel → Seleziona versione PHP)"),
        riga("Conversione foto in WebP (GD)", d.gd_webp, "attiva l’estensione «gd» da cPanel → Seleziona versione PHP"),
        riga("Estensione ZIP", d.zip, "attiva «zip»"), riga("Download da link (cURL)", d.curl, "attiva «curl»"),
        riga("Cartelle scrivibili", d.scrivibile, "dai permessi 755/775 a admin/dati, assets/galleria-extra, galleria-dati, calendario-dati"),
        riga("Database MySQL (pdo_mysql)", r.database.pdo_mysql, "attiva «pdo_mysql» per usare il database; si può comunque lavorare con i file"),
        riga("Esecuzione in secondo piano", d.exec && !!d.php_cli, "facoltativo: funziona anche senza")),
        h("p", { class: "aiuto" }, "Le voci «da sistemare» si correggono da cPanel e puoi ricaricare questa pagina: l’installazione riparte da qui."),
        h("p", {}, h("button", { class: "btn", type: "button", onclick: () => { passo = 3; disegnaPasso(); } }, h("span", {}, "Avanti"))));
    } else if (passo === 3) {
      corpo.append(h("h3", {}, "Database MySQL"), formDatabase(codice, () => { passo = 4; disegnaPasso(); }, true));
    } else {
      const inputs = {};
      const form = h("form", { onsubmit: async (e) => {
        e.preventDefault();
        const dati = Object.fromEntries(Object.entries(inputs).map(([k, el]) => [k, el.value]));
        try { await api("installa", Object.assign({ codice }, dati)); await api("accedi", { email: dati.email, password: dati.password }); await avvia(); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
      } },
      [["nome", "Il tuo nome", "text"], ["email", "E-mail", "email"], ["password", "Password (almeno 12 caratteri)", "password"]].flatMap(([k, etichetta, tipo]) => {
        inputs[k] = h("input", { type: tipo, id: "c-" + k, required: true, autocomplete: k === "password" ? "new-password" : k === "email" ? "username" : "off" });
        return [h("label", { for: "c-" + k }, etichetta), inputs[k]];
      }).concat([msg, h("p", {}, h("button", { class: "btn", type: "submit" }, h("span", {}, "Crea il primo utente")))]));
      corpo.append(h("p", { class: "aiuto" }, "Ultimo passo: l’account da amministratore. Gli altri utenti li aggiungi dopo, dal menu «Utenti»."), form);
    }
  };
  mostra(finestra);
  disegnaPasso();
}

// ---------- struttura: menu laterale + piè di pagina con l'ultimo intervento ----------
const VOCI_MENU = [
  { gruppo: "Galleria fotografica", voci: [["elenco", "Album e partite"], ["nuovo-partita", "+ Nuova partita"], ["nuovo-album", "+ Nuovo album"]] },
  { gruppo: "Calendario e risultati", voci: [["calendario", "Partite e risultati"], ["calendario-nuova", "+ Nuova partita da giocare"]] },
  { gruppo: "Pagine del sito", voci: [["pagina:home", "Home · slider"], ["pagina:menu", "Menu"], ["pagina:footer", "Footer"], ["pagina:club", "Il club"], ["pagina:storia", "Dal 1976 · storia"], ["pagina:news", "Notizie"], ["pagina:contatti", "Pagina Contatti"], ["pagina:impostazioni", "Contatti del club"], ["versioni", "Pubblicazioni e versioni"]] },
  { gruppo: "Amministrazione", voci: [["utenti", "Utenti"], ["attivita", "Registro attività"], ["novita", "Novità del sito"], ["server", "Controllo del server"]] },
];

function vaiA(chiave) {
  if (chiave === "nuovo-partita") vista = { nome: "nuovo", tipo: "partita" };
  else if (chiave === "nuovo-album") vista = { nome: "nuovo", tipo: "album" };
  else if (chiave.startsWith("pagina:")) vista = { nome: "pagina", sezione: chiave.slice(7) };
  else if (chiave === "calendario-nuova") vista = { nome: "calendario", modifica: {} };
  else vista = { nome: chiave };
  disegna();
}

function chiaveVista() {
  if (vista.nome === "calendario") return vista.modifica && !vista.modifica.id ? "calendario-nuova" : "calendario";
  if (vista.nome === "pagina") return "pagina:" + vista.sezione;
  if (vista.nome === "nuovo") return vista.tipo === "partita" ? "nuovo-partita" : "nuovo-album";
  if (vista.nome === "album") return "elenco";
  return vista.nome;
}

function menu() {
  const attiva = chiaveVista();
  return h("nav", { class: "menu", "aria-label": "Sezioni del backoffice" },
    VOCI_MENU.map((g) => h("div", { class: "gruppo" }, h("p", {}, g.gruppo),
      g.voci.map(([k, etichetta, presto]) => presto
        ? h("span", { class: "voce presto" }, etichetta, h("small", {}, "in arrivo"))
        : h("button", { class: "voce" + (attiva === k ? " attiva" : ""), "aria-current": attiva === k ? "page" : false, onclick: () => vaiA(k) }, etichetta)))));
}

function barra() {
  return h("header", { class: "barra" }, logo(), h("h1", {}, "Backoffice"), h("span", { class: "spazio" }),
    h("span", { class: "utente" }, sessione.utente.nome),
    h("button", { class: "link", onclick: async () => { await api("esci", {}); sessione.utente = null; disegna(); } }, "Esci"));
}

function quando(iso) {
  const d = new Date(iso);
  if (isNaN(d)) return "";
  return d.toLocaleDateString("it-IT") + " alle " + d.toLocaleTimeString("it-IT", { hour: "2-digit", minute: "2-digit" });
}

function pieDiPagina() {
  const el = h("footer", { class: "pie" }, h("span", {}, "Ultimo intervento: …"));
  api("ultimo").then((r) => {
    el.replaceChildren(
      h("span", {}, r.ultimo ? ["Ultimo intervento: ", h("strong", {}, r.ultimo.chi), " · " + quando(r.ultimo.quando) + " · " + r.ultimo.azione + (r.ultimo.dettaglio ? " (" + r.ultimo.dettaglio + ")" : "")] : "Nessun intervento registrato."),
      h("span", { class: "dx" }, h("button", { class: "link", onclick: () => vaiA("attivita") }, "Registro attività"), " · ", h("button", { class: "link", onclick: () => vaiA("novita") }, "Novità" + (r.versione ? " · versione " + r.versione : ""))));
  }).catch(() => {});
  return el;
}

function disegna() {
  clearTimeout(timer);
  if (!sessione || !sessione.utente) return schermataAccesso();
  const corpo = h("main");
  mostra([barra(), h("div", { class: "struttura" }, menu(), h("div", { class: "contenuto" }, corpo, pieDiPagina()))]);
  if (vista.nome === "elenco") return vistaElenco(corpo);
  if (vista.nome === "nuovo") return vistaNuovo(corpo);
  if (vista.nome === "album") return vistaAlbum(corpo);
  if (vista.nome === "utenti") return vistaUtenti(corpo);
  if (vista.nome === "server") return vistaServer(corpo);
  if (vista.nome === "attivita") return vistaAttivita(corpo);
  if (vista.nome === "calendario") return vistaCalendario(corpo);
  if (vista.nome === "pagina") return vistaPagina(corpo);
  if (vista.nome === "versioni") return vistaVersioni(corpo);
  if (vista.nome === "novita") return vistaNovita(corpo);
  vista = { nome: "elenco" };
  vistaElenco(corpo);
}

async function ricarica() {
  const r = await api("album");
  albums = r.album;
  daImportare = r.da_importare || 0;
}

// ---------- elenco album per anno e squadra ----------
function annoDi(a) {
  return a.year || ((a.matchDate || a.date || "").match(/(19|20)\d\d/) || [""])[0];
}

function vistaElenco(corpo) {
  const ordina = async () => {
    try {
      await ricarica();
    } catch {
      return;
    }
    if (vista.nome !== "elenco") return;
    corpo.replaceChildren(...contenutoElenco());
    if (albums.some((a) => a.status === "working" || a.status === "queued")) timer = setTimeout(ordina, 2500);
  };
  corpo.replaceChildren(h("p", { class: "caricamento" }, "Caricamento…"));
  ordina();
}

function corpo_elenco_ridisegna() { disegna(); }

function contenutoElenco() {
  const nodi = [h("div", { class: "azioni" },
    h("button", { class: "btn", onclick: () => { vista = { nome: "nuovo", tipo: "partita" }; disegna(); } }, h("span", {}, "+ Nuova partita")),
    h("button", { class: "btn sec", onclick: () => { vista = { nome: "nuovo", tipo: "album" }; disegna(); } }, h("span", {}, "+ Album (evento, squadra, storia)")))];
  if (daImportare > 0) {
    const stato = h("div");
    nodi.push(h("div", { class: "pannello" }, h("h2", {}, "Album già presenti sul sito"),
      h("p", { class: "aiuto" }, "Ci sono " + daImportare + " album già pubblicati sul sito che non compaiono qui. Importandoli li puoi aprire, cambiare copertina, nascondere o aggiungere foto, come gli altri. Le foto vengono copiate: sul sito non cambia niente."),
      stato,
      h("p", {}, h("button", { class: "btn", onclick: async (e) => {
        e.currentTarget.disabled = true;
        stato.replaceChildren(messaggio("Importo gli album e copio le foto: può volerci un minuto…", true));
        try { const r = await api("album-importa", {}); await ricarica(); corpo_elenco_ridisegna(); if (r.senza_foto.length) alert("Senza foto trovate, non importati: " + r.senza_foto.join(", ")); } catch (err) { stato.replaceChildren(messaggio(err.message)); e.currentTarget.disabled = false; }
      } }, h("span", {}, "Importa i " + daImportare + " album")))));
  }
  if (!albums.length) {
    nodi.push(messaggio("Ancora nessun album. Crea la prima partita o importa quelli già presenti."));
    return nodi;
  }
  const anni = [...new Set(albums.map(annoDi))].sort((a, b) => (a === "" ? 1 : b === "" ? -1 : b.localeCompare(a)));
  for (const anno of anni) {
    nodi.push(h("h2", { class: "anno" }, anno || "Senza anno"));
    const dellAnno = albums.filter((a) => annoDi(a) === anno);
    const squadre = [...new Set(dellAnno.map((a) => a.team || "altro"))];
    for (const sq of squadre) {
      nodi.push(h("h3", { class: "squadra" }, sessione.squadre[sq] || "Altro"));
      nodi.push(h("div", { class: "elenco" }, dellAnno.filter((a) => (a.team || "altro") === sq).map(scheda)));
    }
  }
  return nodi;
}

function badge(a) {
  if (a.status === "error") return h("span", { class: "tag err" }, "Errore");
  if (a.status === "working" || a.status === "queued") return h("span", { class: "tag bozza" }, "In elaborazione");
  return a.published ? h("span", { class: "tag ok" }, "Online") : h("span", { class: "tag bozza" }, "Bozza (non visibile)");
}

function scheda(a) {
  const copertina = a.photos.find((f) => f.file === a.cover) || a.photos[0];
  const lavoro = a.status === "working" || a.status === "queued";
  return h("article", { class: "scheda" },
    h("div", { class: "foto", style: copertina ? "background-image:url(/assets/galleria-extra/" + a.id + "/" + copertina.file + "-t.webp)" : "" }),
    h("div", { class: "corpo" },
      h("strong", {}, a.title),
      h("small", {}, [a.date, a.competition].filter(Boolean).join(" · ") + (a.photos.length ? " · " + a.photos.length + " foto" : "")),
      h("div", {}, badge(a)),
      lavoro && [h("small", {}, a.step), h("div", { class: "barra-avanzamento" }, h("i", { style: "width:" + (a.progress || 0) + "%" }))],
      a.status === "error" && h("small", {}, a.step),
      h("div", { class: "riga" }, h("button", { class: "btn piccolo", onclick: () => { vista = { nome: "album", id: a.id }; disegna(); } }, h("span", {}, "Apri e modifica")))));
}

// ---------- nuova partita / nuovo album ----------
function selezionaFile(input) {
  return [...input.files];
}

async function caricaFoto(id, files, stato) {
  const gruppo = 4;
  let fatte = 0;
  const tot = { aggiunte: 0, doppie: 0, errori: 0 };
  for (let i = 0; i < files.length; i += gruppo) {
    const fd = new FormData();
    fd.append("id", id);
    files.slice(i, i + gruppo).forEach((f) => fd.append("foto[]", f));
    stato("Caricamento foto " + Math.min(i + gruppo, files.length) + " di " + files.length + "…");
    const r = await api("carica", fd);
    tot.aggiunte += r.aggiunte; tot.doppie += r.doppie; tot.errori += r.errori;
    fatte += gruppo;
  }
  return tot;
}

function vistaNuovo(corpo) {
  const partita = vista.tipo === "partita";
  const f = {};
  const msg = h("div");
  const campo = (chiave, etichetta, el, aiuto) => { f[chiave] = el; return h("div", {}, h("label", { for: "n-" + chiave }, etichetta), el, aiuto && h("p", { class: "aiuto" }, aiuto)); };
  const inp = (tipo, extra) => h("input", Object.assign({ type: tipo }, extra));
  const squadre = h("select", { id: "n-squadra" }, Object.entries(sessione.squadre).map(([k, v]) => h("option", { value: k }, v)));
  const scambia = () => { const t = f.casa.value; f.casa.value = f.trasferta.value; f.trasferta.value = t; };
  const lista = h("datalist", { id: "elenco-squadre" }, [...new Set(albums.flatMap((a) => [a.home, a.away]).filter(Boolean).concat(["Foiano Pallavolo"]))].map((n) => h("option", { value: n })));
  const files = h("input", { type: "file", id: "n-files", multiple: true, accept: "image/jpeg,image/png,image/webp" });
  f.files = files;

  const form = h("form", { class: "pannello", onsubmit: async (e) => {
    e.preventDefault();
    const bottone = form.querySelector("button[type=submit]");
    bottone.disabled = true;
    const stato = (t) => msg.replaceChildren(messaggio(t, true));
    try {
      stato("Creo l’album…");
      const dati = partita
        ? { tipo: "partita", squadra: squadre.value, casa: f.casa.value, trasferta: f.trasferta.value, data: f.data.value, competizione: f.competizione.value, link: f.link.value }
        : { tipo: "album", squadra: squadre.value, titolo: f.titolo.value, categoria: f.categoria.value, anno: f.anno.value, dataTesto: f.dataTesto.value, descrizione: f.descrizione.value, competizione: "", link: f.link.value };
      const r = await api("crea", dati);
      const scelti = selezionaFile(files);
      if (scelti.length) {
        const t = await caricaFoto(r.id, scelti, stato);
        stato("Fatto: " + t.aggiunte + " foto caricate" + (t.doppie ? ", " + t.doppie + " doppie scartate" : "") + (t.errori ? ", " + t.errori + " non leggibili" : "") + ".");
      }
      vista = { nome: "album", id: r.id };
      disegna();
    } catch (err) {
      msg.replaceChildren(messaggio(err.message));
      bottone.disabled = false;
    }
  } },
  h("h2", {}, partita ? "Nuova partita" : "Nuovo album"),
  h("p", { class: "aiuto" }, "Le foto si caricano da un link (Drive, Dropbox, o uno ZIP sul nostro sito), oppure scegliendole dal computer, o entrambi. L’album resta in bozza finché non lo pubblichi."),
  h("div", { class: "griglia2" },
    campo("squadra", "La nostra squadra (a cui si riferiscono le foto)", squadre),
    partita ? campo("competizione", "Campionato / torneo (facoltativo)", inp("text", { id: "n-competizione", placeholder: "Serie C maschile, girone…", list: "elenco-competizioni" })) : campo("categoria", "Categoria nella galleria", h("select", { id: "n-categoria" }, Object.entries(sessione.categorie).map(([k, v]) => h("option", { value: k }, v)))),
    ...(partita ? [
      campo("casa", "Squadra di casa", inp("text", { id: "n-casa", required: true, list: "elenco-squadre", value: "Foiano Pallavolo" })),
      campo("trasferta", "Squadra ospite", inp("text", { id: "n-trasferta", required: true, list: "elenco-squadre", placeholder: "Es. Polisportiva Savinese" })),
      campo("data", "Data della partita (l’anno si ricava da qui)", inp("date", { id: "n-data", required: true })),
      h("div", {}, h("label", {}, " "), h("button", { type: "button", class: "btn sec piccolo scambia", onclick: scambia }, h("span", {}, "⇄ Scambia casa/ospite"))),
    ] : [
      campo("titolo", "Titolo", inp("text", { id: "n-titolo", required: true })),
      campo("anno", "Anno", inp("text", { id: "n-anno", maxlength: 4, placeholder: "2026" })),
      campo("dataTesto", "Data (testo libero, facoltativa)", inp("text", { id: "n-dataTesto", placeholder: "Es. 6 aprile 2026" })),
      campo("descrizione", "Descrizione", h("textarea", { id: "n-descrizione", rows: 3 })),
    ])),
  campo("link", "Link con le foto (facoltativo)", inp("url", { id: "n-link", placeholder: "https://drive.google.com/file/d/…  oppure https://www.foianopallavolo.it/mie-foto.zip" }),
    "Drive: il file ZIP deve essere condiviso con «chiunque abbia il link». Cartelle di Drive e WeTransfer non si possono scaricare in automatico: scarica lo ZIP."),
  campo("files", "Foto singole dal computer (facoltativo)", files, "Puoi sceglierne molte insieme: vengono caricate poche per volta."),
  lista, h("datalist", { id: "elenco-competizioni" }, ["Serie C maschile", "Prima Divisione femminile", "Under 18", "Under 16", "Under 14", "Under 12", "Torneo", "Amichevole"].map((n) => h("option", { value: n }))),
  msg,
  h("p", {}, h("button", { class: "btn", type: "submit" }, h("span", {}, "Crea e carica le foto")), " ",
    h("button", { class: "btn sec", type: "button", onclick: () => { vista = { nome: "elenco" }; disegna(); } }, h("span", {}, "Annulla"))));
  corpo.replaceChildren(form);
}

// ---------- modifica di un album ----------
function vistaAlbum(corpo) {
  const trova = () => albums.find((a) => a.id === vista.id);
  const msg = h("div");
  const mostraTutto = async (primo) => {
    if (primo || !trova()) await ricarica().catch(() => {});
    const a = trova();
    if (!a) {
      vista = { nome: "elenco" };
      return disegna();
    }
    corpo.replaceChildren(...pagina(a));
    if (a.status === "working" || a.status === "queued") timer = setTimeout(() => mostraTutto(true), 2500);
  };

  const pagina = (a) => {
    const partita = a.type === "partita";
    const f = {};
    const lavoro = a.status === "working" || a.status === "queued";
    const squadre = h("select", {}, Object.entries(sessione.squadre).map(([k, v]) => h("option", Object.assign({ value: k }, (a.team || "altro") === k ? { selected: true } : {}), v)));
    const salva = async (extra, testoOk) => {
      try {
        await api("salva", Object.assign({ id: a.id }, extra));
        msg.replaceChildren(messaggio(testoOk || "Salvato.", true));
        await ricarica();
        corpo.replaceChildren(...pagina(trova()));
      } catch (err) {
        msg.replaceChildren(messaggio(err.message));
      }
    };
    const dati = h("div", { class: "pannello" },
      h("h2", {}, a.title),
      h("p", { class: "aiuto" }, "Indirizzo pubblico: /galleria.html?album=" + a.id),
      h("div", {}, badge(a), " ", a.status === "error" && a.step),
      lavoro && [h("p", {}, a.step), h("div", { class: "barra-avanzamento" }, h("i", { style: "width:" + (a.progress || 0) + "%" }))],
      a.report && h("p", { class: "aiuto" }, "Ultima importazione: " + a.report.aggiunte + " foto aggiunte, " + a.report.doppie + " doppie scartate, " + a.report.errori + " non leggibili."),
      h("div", { class: "griglia2" },
        h("div", {}, h("label", {}, "La nostra squadra"), squadre),
        partita ? h("div", {}, h("label", {}, "Campionato / torneo"), (f.competizione = h("input", { type: "text", value: a.competition || "" }))) : h("div", {}, h("label", {}, "Titolo"), (f.titolo = h("input", { type: "text", value: a.title }))),
        ...(partita ? [
          h("div", {}, h("label", {}, "Squadra di casa"), (f.casa = h("input", { type: "text", value: a.home || "" }))),
          h("div", {}, h("label", {}, "Squadra ospite"), (f.trasferta = h("input", { type: "text", value: a.away || "" }))),
          h("div", {}, h("label", {}, "Data"), (f.data = h("input", { type: "date", value: a.matchDate || "" }))),
        ] : [
          h("div", {}, h("label", {}, "Anno"), (f.anno = h("input", { type: "text", maxlength: 4, value: a.year || "" }))),
          h("div", {}, h("label", {}, "Data (testo)"), (f.dataTesto = h("input", { type: "text", value: a.date || "" }))),
          h("div", {}, h("label", {}, "Categoria"), (f.categoria = h("select", {}, Object.entries(sessione.categorie).map(([k, v]) => h("option", Object.assign({ value: k }, a.category === k ? { selected: true } : {}), v))))),
          h("div", {}, h("label", {}, "Descrizione"), (f.descrizione = h("textarea", { rows: 3 }, a.description || ""))),
        ])),
      h("p", {}, h("button", { class: "btn", onclick: () => salva(partita
        ? { squadra: squadre.value, casa: f.casa.value, trasferta: f.trasferta.value, data: f.data.value, competizione: f.competizione.value }
        : { squadra: squadre.value, titolo: f.titolo.value, anno: f.anno.value, dataTesto: f.dataTesto.value, categoria: f.categoria.value, descrizione: f.descrizione.value }) }, h("span", {}, "Salva i dati")), " ",
        h("button", { class: "btn" + (a.published ? " sec" : ""), disabled: lavoro || !a.photos.length, onclick: () => salva({ published: !a.published }, a.published ? "L’album non è più visibile sul sito." : "Album pubblicato: è visibile sul sito.") }, h("span", {}, a.published ? "Nascondi dal sito" : "Pubblica sul sito")), " ",
        !a.statico && h("button", { class: "btn pericolo", onclick: async () => { if (confirm("Eliminare l’album e tutte le sue foto? Non si può annullare.")) { await api("elimina-album", { id: a.id }); vista = { nome: "elenco" }; disegna(); } } }, h("span", {}, "Elimina l’album"))));

    const filesIn = h("input", { type: "file", multiple: true, accept: "image/jpeg,image/png,image/webp" });
    const linkIn = h("input", { type: "url", placeholder: "Link con altre foto (ZIP)" });
    const aggiungi = h("div", { class: "pannello" },
      h("h2", {}, "Aggiungi altre foto"),
      h("label", {}, "Da un link"), linkIn,
      h("p", {}, h("button", { class: "btn sec piccolo", disabled: lavoro, onclick: async () => {
        try { await api("aggiungi", { id: a.id, link: linkIn.value }); linkIn.value = ""; mostraTutto(true); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
      } }, h("span", {}, "Importa dal link"))),
      h("label", {}, "Dal computer"), filesIn,
      h("p", {}, h("button", { class: "btn sec piccolo", disabled: lavoro, onclick: async () => {
        const scelti = selezionaFile(filesIn);
        if (!scelti.length) return;
        try {
          const t = await caricaFoto(a.id, scelti, (x) => msg.replaceChildren(messaggio(x, true)));
          msg.replaceChildren(messaggio("Fatto: " + t.aggiunte + " foto caricate" + (t.doppie ? ", " + t.doppie + " doppie scartate" : "") + (t.errori ? ", " + t.errori + " non leggibili" : "") + ".", true));
          await ricarica(); corpo.replaceChildren(...pagina(trova()));
        } catch (err) { msg.replaceChildren(messaggio(err.message)); }
      } }, h("span", {}, "Carica le foto"))));

    const griglia = h("div", { class: "pannello" },
      h("h2", {}, "Foto (" + a.photos.length + ")"),
      h("p", { class: "aiuto" }, "Clicca «Copertina» sulla foto da usare come immagine dell’album."),
      h("div", { class: "fotogriglia" }, a.photos.map((p) => h("figure", { class: p.file === a.cover ? "copertina" : "" },
        h("img", { src: "/assets/galleria-extra/" + a.id + "/" + p.file + "-t.webp", alt: "Foto " + p.file, loading: "lazy" }),
        h("figcaption", {}, h("button", { onclick: () => salva({ cover: p.file }, "Copertina scelta.") }, p.file === a.cover ? "★ Copertina" : "Copertina"),
          h("button", { onclick: async () => { if (confirm("Eliminare questa foto?")) { await api("elimina-foto", { id: a.id, file: p.file }); await ricarica(); corpo.replaceChildren(...pagina(trova())); } } }, "Elimina"))))));
    return [h("p", {}, h("button", { class: "btn sec piccolo", onclick: () => { vista = { nome: "elenco" }; disegna(); } }, h("span", {}, "← Tutti gli album"))), msg, dati, aggiungi, griglia];
  };
  corpo.replaceChildren(h("p", { class: "caricamento" }, "Caricamento…"));
  mostraTutto(true);
}

// ---------- utenti ----------
async function vistaUtenti(corpo) {
  const msg = h("div");
  const disegnaLista = async () => {
    const lista = (await api("utenti")).utenti;
    const nome = h("input", { type: "text", id: "u-nome" });
    const email = h("input", { type: "email", id: "u-email" });
    const pw = h("input", { type: "password", id: "u-pw", autocomplete: "new-password" });
    const mia = h("input", { type: "password", id: "u-mia", autocomplete: "new-password" });
    corpo.replaceChildren(msg,
      h("div", { class: "pannello" }, h("h2", {}, "Utenti con accesso"),
        h("table", { class: "tabella" }, lista.map((u) => h("tr", {}, h("td", {}, u.nome), h("td", {}, u.email),
          h("td", {}, u.email !== sessione.utente.email && h("button", { class: "btn pericolo piccolo", onclick: async () => { if (confirm("Togliere l’accesso a " + u.nome + "?")) { await api("utente-elimina", { email: u.email }); disegnaLista(); } } }, h("span", {}, "Elimina")))))),
        h("h2", { style: "margin-top:24px" }, "Aggiungi una persona"),
        h("div", { class: "griglia2" }, h("div", {}, h("label", { for: "u-nome" }, "Nome"), nome), h("div", {}, h("label", { for: "u-email" }, "E-mail"), email), h("div", {}, h("label", { for: "u-pw" }, "Password (almeno 12 caratteri)"), pw)),
        h("p", {}, h("button", { class: "btn", onclick: async () => {
          try { await api("utente-nuovo", { nome: nome.value, email: email.value, password: pw.value }); msg.replaceChildren(messaggio("Utente aggiunto.", true)); disegnaLista(); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
        } }, h("span", {}, "Aggiungi")))),
      h("div", { class: "pannello" }, h("h2", {}, "La mia password"), h("label", { for: "u-mia" }, "Nuova password (almeno 12 caratteri)"), mia,
        h("p", {}, h("button", { class: "btn sec", onclick: async () => {
          try { await api("password", { password: mia.value }); mia.value = ""; msg.replaceChildren(messaggio("Password cambiata.", true)); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
        } }, h("span", {}, "Cambia password")))));
  };
  disegnaLista();
}

// ---------- calendario e risultati ----------
// Partite della Serie C che arrivano in automatico da FIPAV (stesso servizio usato dal sito).
async function partiteFipav() {
  try {
    const r = await fetch("/api/fipav.php", { cache: "no-store" });
    if (!r.ok) return [];
    const raw = await r.json();
    const FOIANO = "226262";
    return (raw.calendar?.data?.matches || [])
      .filter((m) => String(m.team1?.id) === FOIANO || String(m.team2?.id) === FOIANO)
      .map((m) => ({
        id: String(m.id), team: "c", date: m.date.split("/").reverse().join("-"), time: String(m.time || "").replace(".", ":"),
        home: m.team1.title.trim(), away: m.team2.title.trim(), venue: m.stadium || "", round: m.day || "",
        status: m.played ? "played" : "scheduled", score: m.played ? m["team1-setwin"] + "–" + m["team2-setwin"] : null,
        sets: (m.pt_a || []).map((a, i) => a + "–" + m.pt_b[i]).join(", "), official: m.ris_ufficiale === "1", fipav: true,
      }))
      .sort((a, b) => a.date.localeCompare(b.date) || a.time.localeCompare(b.time));
  } catch { return []; }
}

async function vistaCalendario(corpo) {
  const [{ partite, squadre }, fipav] = await Promise.all([api("partite"), partiteFipav()]);
  const corretti = new Set(partite.map((g) => g.id));
  const soloAuto = fipav.filter((g) => !corretti.has(g.id));
  const msg = h("div");
  const modifica = vista.modifica || null;
  const dataBreve = (iso) => new Date(iso + "T12:00:00").toLocaleDateString("it-IT", { day: "numeric", month: "short", year: "numeric" });

  // ---- modulo (nuova o modifica) ----
  let form = null;
  if (modifica) {
    const g = modifica;
    const sc = (g.score || "").split("–");
    const el = {};
    const campo = (k, et, x, aiuto) => { el[k] = x; return h("div", {}, h("label", { for: "g-" + k }, et), x, aiuto && h("p", { class: "aiuto" }, aiuto)); };
    const inp = (tipo, extra) => h("input", Object.assign({ type: tipo }, extra));
    const lista = h("datalist", { id: "g-squadre" }, [...new Set(partite.flatMap((x) => [x.home, x.away]).concat(["Foiano Pallavolo"]))].map((n) => h("option", { value: n })));
    const giocata = h("input", { type: "checkbox", id: "g-giocata" });
    giocata.checked = g.status === "played";
    const uff = h("input", { type: "checkbox", id: "g-uff" });
    uff.checked = !!g.official;
    const blocco = h("div", { class: "griglia2" },
      campo("sc1", "Set vinti dalla squadra di casa", inp("number", { id: "g-sc1", min: 0, max: 5, value: sc[0] || "" })),
      campo("sc2", "Set vinti dalla squadra ospite", inp("number", { id: "g-sc2", min: 0, max: 5, value: sc[1] || "" })),
      campo("sets", "Parziali dei set (facoltativi)", inp("text", { id: "g-sets", value: g.sets || "", placeholder: "25-20, 22-25, 25-18, 25-15" })),
      h("div", {}, h("label", { for: "g-uff" }, "Risultato ufficiale"), h("div", {}, uff, " omologato dalla federazione")));
    const mostraRis = () => { blocco.style.display = giocata.checked ? "" : "none"; };
    giocata.addEventListener("change", mostraRis);
    form = h("form", { class: "pannello", onsubmit: async (e) => {
      e.preventDefault();
      try {
        await api("partita-salva", { id: g.id || "", team: el.team.value, date: el.date.value, time: el.time.value, home: el.home.value, away: el.away.value, venue: el.venue.value, round: el.round.value, played: giocata.checked, setHome: el.sc1.value, setAway: el.sc2.value, sets: el.sets.value, official: uff.checked });
        vista = { nome: "calendario" };
        disegna();
      } catch (err) { msg.replaceChildren(messaggio(err.message)); }
    } },
    h("h2", {}, g.id ? "Modifica partita" : "Nuova partita"),
    h("div", { class: "griglia2" },
      campo("team", "Squadra del club", h("select", { id: "g-team" }, Object.entries(squadre).map(([k, v]) => { const o = h("option", { value: k }, v); if ((g.team || "f") === k) o.selected = true; return o; }))),
      campo("round", "Giornata (facoltativa)", inp("text", { id: "g-round", value: g.round || "", placeholder: "Giornata 9" })),
      campo("home", "Squadra di casa", inp("text", { id: "g-home", required: true, list: "g-squadre", value: g.home || "" })),
      campo("away", "Squadra ospite", inp("text", { id: "g-away", required: true, list: "g-squadre", value: g.away || "" })),
      campo("date", "Data", inp("date", { id: "g-date", required: true, value: g.date || "" })),
      campo("time", "Orario (facoltativo)", inp("time", { id: "g-time", value: g.time || "" })),
      campo("venue", "Palestra / indirizzo (facoltativo)", inp("text", { id: "g-venue", value: g.venue || "" }))),
    lista,
    h("p", {}, giocata, " ", h("label", { for: "g-giocata", style: "display:inline" }, "La partita è già stata giocata: inserisco il risultato")),
    blocco,
    msg,
    h("p", {}, h("button", { class: "btn", type: "submit" }, h("span", {}, "Salva")), " ",
      h("button", { class: "btn sec", type: "button", onclick: () => { vista = { nome: "calendario" }; disegna(); } }, h("span", {}, "Annulla"))));
    mostraRis();
  }

  // ---- elenco per squadra ----
  const riga = (g) => h("tr", {},
    h("td", {}, dataBreve(g.date) + (g.time ? " · " + g.time : "")),
    h("td", {}, g.home + " – " + g.away),
    h("td", {}, g.status === "played" ? g.score + (g.official ? " (ufficiale)" : "") : "Da giocare"),
    h("td", {}, g.round || ""),
    h("td", {}, h("button", { class: "btn sec piccolo", onclick: () => { vista = { nome: "calendario", modifica: g }; disegna(); } }, h("span", {}, g.status === "played" ? "Modifica" : "Risultato / modifica")), " ",
      h("button", { class: "btn pericolo piccolo", onclick: async () => { if (confirm("Eliminare la partita " + g.home + " – " + g.away + "?")) { await api("partita-elimina", { id: g.id }); disegna(); } } }, h("span", {}, "Elimina"))));
  const rigaAuto = (g) => h("tr", {},
    h("td", {}, dataBreve(g.date) + (g.time ? " · " + g.time : "")),
    h("td", {}, g.home + " – " + g.away),
    h("td", {}, g.status === "played" ? g.score + (g.official ? " (ufficiale)" : "") : "Da giocare"),
    h("td", {}, g.round || ""),
    h("td", {}, h("button", { class: "btn sec piccolo", onclick: () => { if (confirm("Correggendo a mano questa partita smette di aggiornarsi da sola con la FIPAV. Per tornare all’automatico basta eliminare la correzione. Continuare?")) { vista = { nome: "calendario", modifica: g }; disegna(); } } }, h("span", {}, "Correggi a mano"))));
  const gruppi = Object.entries(squadre).map(([k, nome]) => {
    const l = partite.filter((g) => g.team === k);
    const auto = k === "c" ? soloAuto : [];
    if (!l.length && !auto.length) return null;
    return h("div", { class: "pannello" }, h("h2", {}, nome),
      auto.length > 0 && h("p", { class: "aiuto" }, "Le partite della Serie C si aggiornano da sole con la FIPAV. Quelle in «automatica» le puoi solo correggere a mano; puoi anche aggiungerne altre (coppe, amichevoli)."),
      h("table", { class: "tabella" }, h("tr", {}, h("th", {}, "Data"), h("th", {}, "Partita"), h("th", {}, "Risultato"), h("th", {}, "Giornata"), h("th", {}, "")),
        [...l.map((g) => ({ g, auto: false })), ...auto.map((g) => ({ g, auto: true }))].sort((x, y) => x.g.date.localeCompare(y.g.date) || (x.g.time || "").localeCompare(y.g.time || "")).map((x) => x.auto ? rigaAuto(x.g) : riga(x.g))));
  }).filter(Boolean);

  corpo.replaceChildren(
    h("div", { class: "pannello" }, h("h2", {}, "Partite e risultati"),
      h("p", { class: "aiuto" }, "Qui inserisci a mano le partite delle squadre senza collegamento automatico con la FIPAV (Prima Divisione femminile, giovanili, minivolley…). Compaiono sul sito nelle stesse pagine delle partite automatiche della Serie C, e si aggiornano subito. Il risultato si inserisce dopo la gara con «Risultato / modifica»."),
      !modifica && h("p", {}, h("button", { class: "btn", onclick: () => { vista = { nome: "calendario", modifica: {} }; disegna(); } }, h("span", {}, "+ Nuova partita")))),
    form || "", ...(gruppi.length ? gruppi : [h("div", { class: "pannello" }, h("p", {}, "Ancora nessuna partita inserita."))]));
}

// ---------- contenuti delle pagine (bozza → anteprima → pubblica) ----------
const PAGINE_SITO = ["/", "/squadre.html", "/dal-1976.html", "/partite-risultati.html", "/galleria.html", "/il-club.html", "/sponsor.html", "/contatti.html", "/#news", "/#inizia"];

function valoreCampo(c, dati) {
  const v = dati ? dati[c.k] : undefined;
  return v === undefined ? JSON.parse(JSON.stringify(c.d ?? (c.t === "bool" ? false : c.t === "righe" || c.t === "elenco" ? [] : ""))) : v;
}

// Disegna un campo del modulo; i valori si leggono con la funzione restituita da leggi().
function campoModulo(c, valore, idBase) {
  const id = idBase + "-" + c.k;
  const riga = (corpo) => h("div", { class: "campo" }, h("label", { for: id }, c.e), corpo);
  if (c.t === "nascosto") return { el: null, leggi: () => valore || "" };
  if (c.t === "testo") { const i = h("input", { type: "text", id, value: valore, maxlength: 300 }); return { el: riga(i), leggi: () => i.value }; }
  if (c.t === "testolungo") { const i = h("textarea", { id, rows: 4 }); i.value = valore; return { el: riga(i), leggi: () => i.value }; }
  if (c.t === "bool") { const i = h("input", { type: "checkbox", id }); i.checked = !!valore; return { el: h("div", { class: "campo" }, h("label", { for: id, class: "spunta" }, i, " " + c.e)), leggi: () => i.checked }; }
  if (c.t === "righe") { const i = h("textarea", { id, rows: Math.min(8, Math.max(3, (c.max || 4))) }); i.value = (valore || []).join("\n"); return { el: riga(i), leggi: () => i.value.split("\n").slice(0, c.max || 10) }; }
  if (c.t === "link") {
    const lista = h("datalist", { id: id + "-l" }, PAGINE_SITO.map((u) => h("option", { value: u })));
    const i = h("input", { type: "text", id, value: valore, list: id + "-l", placeholder: "/squadre.html oppure https://…" });
    return { el: riga([i, lista]), leggi: () => i.value };
  }
  if (c.t === "foto") {
    let attuale = valore || "";
    const anteprima = h("img", { class: "anteprima-foto", alt: "" });
    const stato = h("small", {});
    const mostra = () => { anteprima.style.display = attuale ? "" : "none"; if (attuale) anteprima.src = attuale; stato.textContent = attuale || "Nessuna foto"; };
    const file = h("input", { type: "file", accept: "image/jpeg,image/png,image/webp", class: "nascosto-file" });
    file.addEventListener("change", async () => {
      if (!file.files[0]) return;
      stato.textContent = "Carico la foto…";
      const f = new FormData();
      f.append("foto[]", file.files[0]);
      try { attuale = (await api("foto-contenuto", f)).url; mostra(); } catch (err) { stato.textContent = err.message; }
      file.value = "";
    });
    mostra();
    return { el: h("div", { class: "campo" }, h("label", {}, c.e), anteprima, h("div", {}, h("button", { type: "button", class: "btn sec piccolo", onclick: () => file.click() }, h("span", {}, "Scegli o cambia foto")), " ",
      h("button", { type: "button", class: "btn sec piccolo", onclick: () => { attuale = ""; mostra(); } }, h("span", {}, "Togli")), file), stato), leggi: () => attuale };
  }
  if (c.t === "elenco") {
    const contenitore = h("div", { class: "elenco-voci" });
    let voci = (valore || []).map((v) => ({ campi: null, dati: v }));
    const disegna = () => {
      contenitore.replaceChildren(...voci.map((voce, n) => {
        const parti = c.campi.map((sc) => campoModulo(sc, valoreCampo(sc, voce.dati), idBase + "-" + c.k + n));
        voce.parti = parti;
        const titolo = (voce.dati.etichetta || voce.dati.eyebrow || (voce.dati.righe || [])[0] || c.voce) + "";
        return h("div", { class: "voce-elenco" },
          h("div", { class: "voce-testa" }, h("strong", {}, (n + 1) + ". " + titolo),
            h("span", {}, h("button", { type: "button", class: "btn sec piccolo", disabled: n === 0, onclick: () => { leggiTutto(); [voci[n - 1], voci[n]] = [voci[n], voci[n - 1]]; disegna(); } }, h("span", {}, "↑")), " ",
              h("button", { type: "button", class: "btn sec piccolo", disabled: n === voci.length - 1, onclick: () => { leggiTutto(); [voci[n + 1], voci[n]] = [voci[n], voci[n + 1]]; disegna(); } }, h("span", {}, "↓")), " ",
              h("button", { type: "button", class: "btn pericolo piccolo", onclick: () => { if (confirm("Togliere questa voce?")) { leggiTutto(); voci.splice(n, 1); disegna(); } } }, h("span", {}, "Elimina")))),
          h("div", { class: "griglia2" }, parti.map((x) => x.el)));
      }));
    };
    const leggiTutto = () => { voci.forEach((voce) => { if (voce.parti) { voce.dati = Object.fromEntries(c.campi.map((sc, i) => [sc.k, voce.parti[i].leggi()])); } }); };
    disegna();
    return { el: h("div", { class: "campo" }, h("label", {}, c.e), contenitore,
      h("p", {}, h("button", { type: "button", class: "btn sec piccolo", onclick: () => {
        leggiTutto();
        const nuova = Object.fromEntries(c.campi.map((sc) => [sc.k, sc.t === "bool" ? true : sc.t === "righe" ? ["", "", "", ""] : sc.k === "id" ? "v" + Date.now().toString(36) : sc.k === "k" ? "man" : ""]));
        voci.push({ dati: nuova }); disegna();
      } }, h("span", {}, "+ Aggiungi")))),
    leggi: () => { leggiTutto(); return voci.map((v) => v.dati); } };
  }
  return { el: null, leggi: () => valore };
}

async function vistaPagina(corpo) {
  const r = await api("contenuti");
  const def = r.schema[vista.sezione];
  const msg = h("div");
  if (!def) { corpo.replaceChildren(h("div", { class: "pannello" }, "Sezione non trovata.")); return; }
  const dati = r.bozza[vista.sezione] || {};
  const parti = def.campi.map((c) => campoModulo(c, valoreCampo(c, dati), "p"));
  const salva = async () => {
    await api("contenuti-salva", { sezione: vista.sezione, dati: Object.fromEntries(def.campi.map((c, i) => [c.k, parti[i].leggi()])) });
  };
  const barra = h("div", { class: "pannello stato-bozza" },
    h("span", { class: r.modificato ? "no" : "si" }, r.modificato ? "Ci sono modifiche non ancora pubblicate." : "Tutto pubblicato: il sito mostra questi contenuti."),
    h("span", {}, h("a", { class: "btn sec piccolo", href: "/?anteprima=1", target: "_blank", rel: "noopener" }, h("span", {}, "Anteprima sul sito ↗"))));
  corpo.replaceChildren(barra, h("form", { class: "pannello", onsubmit: (e) => e.preventDefault() },
    h("h2", {}, def.titolo), def.aiuto && h("p", { class: "aiuto" }, def.aiuto),
    parti.map((x) => x.el), msg,
    h("p", {},
      h("button", { type: "button", class: "btn sec", onclick: async () => { try { await salva(); msg.replaceChildren(messaggio("Bozza salvata. Per metterla online premi «Pubblica».", true)); } catch (err) { msg.replaceChildren(messaggio(err.message)); } } }, h("span", {}, "Salva la bozza")), " ",
      h("button", { type: "button", class: "btn", onclick: async () => {
        const nota = prompt("Vuoi aggiungere una nota a questa pubblicazione? (facoltativa)", "");
        if (nota === null) return;
        try { await salva(); await api("contenuti-pubblica", { nota }); msg.replaceChildren(messaggio("Pubblicato: il sito è aggiornato.", true)); setTimeout(disegna, 900); } catch (err) { msg.replaceChildren(messaggio(err.message)); }
      } }, h("span", {}, "Salva e pubblica")), " ",
      r.modificato && h("button", { type: "button", class: "btn pericolo", onclick: async () => { if (confirm("Scartare tutte le modifiche non pubblicate (di tutte le sezioni)?")) { await api("contenuti-scarta", {}); disegna(); } } }, h("span", {}, "Scarta le modifiche")))));
}

async function vistaVersioni(corpo) {
  const [r, c] = await Promise.all([api("contenuti-versioni"), api("contenuti")]);
  const msg = h("div");
  corpo.replaceChildren(msg, h("div", { class: "pannello" }, h("h2", {}, "Pubblicazioni e versioni"),
    h("p", { class: "aiuto" }, "Ogni pubblicazione salva una versione (le ultime 40). «Carica in bozza» rimette quella versione nelle sezioni: la controlli con l’anteprima e poi la pubblichi."),
    c.modificato && h("p", { class: "no" }, "Attenzione: hai modifiche non pubblicate. Caricando una versione le sostituisci."),
    r.voci.length ? h("table", { class: "tabella" }, h("tr", {}, h("th", {}, "Data e ora"), h("th", {}, "Chi"), h("th", {}, "Nota"), h("th", {}, "")),
      r.voci.map((v) => h("tr", {}, h("td", {}, quando(v.quando)), h("td", {}, v.chi), h("td", {}, v.nota), h("td", {}, h("button", { class: "btn sec piccolo", onclick: async () => {
        if (!confirm("Caricare questa versione nella bozza?")) return;
        await api("contenuti-ripristina", { id: v.id }); msg.replaceChildren(messaggio("Versione caricata in bozza. Controllala con l’anteprima e poi pubblicala.", true));
      } }, h("span", {}, "Carica in bozza")))))) : h("p", {}, "Ancora nessuna pubblicazione."),
    c.modificato && h("p", {}, h("button", { class: "btn", onclick: async () => { try { await api("contenuti-pubblica", { nota: "Pubblicazione dalla pagina versioni" }); disegna(); } catch (err) { msg.replaceChildren(messaggio(err.message)); } } }, h("span", {}, "Pubblica la bozza attuale")))));
}

// ---------- registro attività e novità ----------
async function vistaAttivita(corpo) {
  const { voci } = await api("attivita");
  corpo.replaceChildren(h("div", { class: "pannello" }, h("h2", {}, "Registro attività"),
    h("p", { class: "aiuto" }, "Chi ha fatto cosa e quando, dal backoffice e dai caricamenti manuali del sito. Le ultime 300 voci."),
    voci.length ? h("table", { class: "tabella" }, h("tr", {}, h("th", {}, "Data e ora"), h("th", {}, "Chi"), h("th", {}, "Cosa"), h("th", {}, "Dettaglio")),
      voci.map((x) => h("tr", {}, h("td", {}, quando(x.quando)), h("td", {}, x.chi), h("td", {}, x.azione), h("td", {}, x.dettaglio)))) : h("p", {}, "Ancora nessuna attività.")));
}

async function vistaNovita(corpo) {
  const n = await api("novita");
  corpo.replaceChildren(h("div", { class: "pannello" }, h("h2", {}, "Novità del sito" + (n.versione ? " · versione " + n.versione : "")),
    h("p", { class: "aiuto" }, "Le modifiche più grandi, caricate a mano dall’amministratore con un nuovo file del sito."),
    n.voci.map((x) => h("div", { class: "novita" }, h("h3", {}, x.versione + " · " + (x.data ? dataIt(x.data) : "") + " — " + x.titolo), h("ul", {}, (x.dettagli || []).map((d) => h("li", {}, d)))))));
}

// ---------- controllo del server ----------
async function vistaServer(corpo) {
  const d = await api("diagnostica");
  const db = d.database;
  const riga = (nome, valore, buono) => h("tr", {}, h("td", {}, nome), h("td", { class: buono === undefined ? "" : buono ? "si" : "no" }, valore === true ? "sì" : valore === false ? "no" : valore == null ? "non trovato" : String(valore)));
  const formDb = h("div");
  const mostraForm = () => formDb.replaceChildren(h("h3", {}, db.configurato ? "Cambia database" : "Collega un database"), formDatabase("", () => disegna(), false));
  corpo.replaceChildren(h("div", { class: "pannello diag" }, h("h2", {}, "Controllo del server"),
    h("p", { class: "aiuto" }, "Serve per sapere se il backoffice può elaborare gli archivi grandi. Se «Esecuzione in secondo piano» è «no», funziona lo stesso ma l’elaborazione dipende dalla pagina."),
    h("table", { class: "tabella" },
      riga("Versione PHP", d.php), riga("Memoria (memory_limit)", d.memory_limit), riga("Tempo massimo (max_execution_time)", d.max_execution_time + " s"),
      riga("Conversione in WebP (GD)", d.gd_webp, d.gd_webp), riga("Estensione ZIP", d.zip, d.zip), riga("Download (cURL)", d.curl, d.curl),
      riga("Esecuzione in secondo piano", d.exec && !!d.php_cli, d.exec && !!d.php_cli), riga("PHP da riga di comando", d.php_cli),
      riga("Cartelle scrivibili", d.scrivibile, d.scrivibile), riga("Spazio libero", d.spazio_libero_gb == null ? null : d.spazio_libero_gb + " GB"))),
    h("div", { class: "pannello diag" }, h("h2", {}, "Database e backup"),
      h("table", { class: "tabella" },
        riga("Database MySQL", db.configurato ? (db.connesso ? "collegato (" + db.db + " su " + db.host + ")" : "non raggiungibile: si lavora sui file") : "non configurato: si lavora sui file", db.configurato ? db.connesso : undefined),
        db.errore && riga("Messaggio del database", db.errore, false),
        db.da_riallineare && riga("Dati da rimandare al database", "sì, lo farà da solo alla prossima connessione riuscita", false)),
      h("p", { class: "aiuto" }, "Nel database stanno album, partite, utenti e registro. Le foto restano nelle cartelle del sito (assets/galleria-extra) e si salvano con il backup di cPanel. Ogni salvataggio lascia anche una copia dei dati in admin/dati."),
      h("p", {}, h("a", { class: "btn", href: "api.php?a=backup" }, h("span", {}, "Scarica il backup dei dati")), " ",
        h("button", { class: "btn sec", type: "button", onclick: mostraForm }, h("span", {}, db.configurato ? "Cambia database" : "Collega un database"))),
      formDb));
}

// ---------- avvio ----------
async function avvia() {
  try {
    sessione = await api("sessione");
    csrf = sessione.csrf;
    if (sessione.utente) await ricarica().catch(() => {});
    disegna();
  } catch (err) {
    mostra(h("div", { class: "login" }, h("h2", {}, "Backoffice non raggiungibile"), messaggio(err.message)));
  }
}
avvia();
