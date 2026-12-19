import { useSyncExternalStore } from "react";
import { ALBUMS } from "../data/gallery";

// Album del sito = album scritti nel codice (src/data/gallery.js) + album creati dal backoffice,
// che il backoffice pubblica in /galleria-dati/albums.json. Se il file non c'è (sito senza backoffice) restano
// solo gli album del codice.
let remote = [];
let hidden = [];
let loaded = false;
let combined = ALBUMS;
const listeners = new Set();
let started = false;

const sortKey = (album) => album.matchDate || "";

function rebuild() {
  const extra = [...remote].sort((a, b) => sortKey(b).localeCompare(sortKey(a)));
  const ids = new Set(extra.map((album) => album.id));
  combined = [
    ...extra,
    ...ALBUMS.filter((album) => !ids.has(album.id) && !hidden.includes(album.id)),
  ];
  listeners.forEach((listener) => listener());
}

async function load() {
  try {
    const response = await fetch("/galleria-dati/albums.json?t=" + Date.now(), {
      cache: "no-store",
    });
    if (!response.ok) throw new Error();
    const data = await response.json();
    remote = Array.isArray(data.albums) ? data.albums : [];
    hidden = Array.isArray(data.hidden) ? data.hidden : [];
  } catch {
    remote = [];
    hidden = [];
  }
  loaded = true;
  rebuild();
}

function subscribe(listener) {
  listeners.add(listener);
  if (!started) {
    started = true;
    load();
  }
  return () => listeners.delete(listener);
}

// Restituisce { albums, loaded }.
let snapshotCache = { albums: combined, loaded };
function getSnapshot() {
  if (snapshotCache.albums !== combined || snapshotCache.loaded !== loaded) {
    snapshotCache = { albums: combined, loaded };
  }
  return snapshotCache;
}

export function useAlbums() {
  return useSyncExternalStore(subscribe, getSnapshot, getSnapshot);
}
