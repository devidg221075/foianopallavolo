import { useSyncExternalStore } from "react";
import snapshot from "../data/fipav-snapshot.json";
import { FIXTURES } from "../data/fixtures";
import { normalizeFipav, withLogos } from "../lib/fipav";

// Gare da FIPAV (Serie C maschile) più quelle inserite a mano (Prima Divisione femminile e altre).
// Le partite a mano arrivano dal backoffice (/calendario-dati/partite.json); finché non sono state
// caricate (o se il file manca) si usa la copia inclusa nel sito, src/data/fixtures.json.
let manual = FIXTURES;
let fipav = normalizeFipav(snapshot);

function merge() {
  // una partita corretta a mano nel backoffice (stesso id) sostituisce quella automatica della FIPAV
  const ids = new Set(manual.map((fixture) => String(fixture.id)));
  return {
    ...fipav,
    fixtures: [
      ...fipav.fixtures.filter((fixture) => !ids.has(String(fixture.id))),
      ...withLogos(manual),
    ].sort(
      (a, b) => a.date.localeCompare(b.date) || a.time.localeCompare(b.time),
    ),
  };
}

// Un solo caricamento condiviso da tutti i componenti della pagina.
// Parte subito con la copia salvata nel sito (src/data/fipav-snapshot.json), poi chiede i dati
// aggiornati a /api/fipav.php all'apertura e ogni 5 minuti. Se il servizio non risponde
// (per esempio senza PHP) resta la copia salvata.
let state = { ...merge(), live: false };
const listeners = new Set();
let started = false;

function publish(next) {
  state = next;
  listeners.forEach((listener) => listener());
}

async function loadManual() {
  try {
    const response = await fetch("/calendario-dati/partite.json", {
      cache: "no-store",
    });
    if (!response.ok) return;
    const { partite } = await response.json();
    if (Array.isArray(partite)) manual = partite;
  } catch {
    // resta l'elenco già in uso
  }
}

async function load() {
  await loadManual();
  try {
    const response = await fetch("/api/fipav.php", { cache: "no-store" });
    if (!response.ok) throw new Error();
    fipav = normalizeFipav(await response.json());
    publish({ ...merge(), live: true });
  } catch {
    publish({ ...state, ...merge(), live: state.live });
  }
}

function subscribe(listener) {
  listeners.add(listener);
  if (!started) {
    started = true;
    load();
    setInterval(load, 300000);
  }
  return () => listeners.delete(listener);
}

export const useFipav = () => useSyncExternalStore(subscribe, () => state);
