import { useSyncExternalStore } from "react";

// Contenuti modificabili dal backoffice (/admin), salvati in /contenuti-dati/contenuti.json.
// Ogni componente usa questi valori se ci sono e, altrimenti, i testi scritti nel codice:
// senza il file il sito resta identico a prima.
// Con /?anteprima=1 (e l'accesso al backoffice fatto) si vede invece la bozza non ancora pubblicata.
export const IS_PREVIEW = /[?&]anteprima=1\b/.test(location.search);

let state = {};
const listeners = new Set();
let started = false;

async function load() {
  try {
    const response = await fetch(
      IS_PREVIEW ? "/admin/api.php?a=bozza-anteprima" : "/contenuti-dati/contenuti.json",
      { cache: "no-store", credentials: "same-origin" },
    );
    if (!response.ok) return;
    const data = await response.json();
    if (data && typeof data === "object") {
      state = data;
      listeners.forEach((listener) => listener());
    }
  } catch {
    // resta il contenuto scritto nel sito
  }
}

function subscribe(listener) {
  listeners.add(listener);
  if (!started) {
    started = true;
    load();
  }
  return () => listeners.delete(listener);
}

export const useContenuti = () => useSyncExternalStore(subscribe, () => state);

// Una sezione salvata, oppure null se non è mai stata modificata dal backoffice.
export const useSezione = (nome) => useContenuti()[nome] || null;

// Testo con "a capo" → righe per i titoli.
export const righe = (valore, predefinite) =>
  Array.isArray(valore) && valore.some((riga) => riga) ? valore.filter(Boolean) : predefinite;

// Percorso di una foto: i valori salvati dal backoffice sono già percorsi completi (/assets/...).
export const fotoUrl = (valore, predefinita) => valore || predefinita;
