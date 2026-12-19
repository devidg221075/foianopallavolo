import { useEffect, useState } from "react";
import { IS_PREVIEW, useContenuti } from "./contenuti";

// Pagine create dal backoffice ("Nuove pagine"): quelle pubblicate sono in /contenuti-dati/pagine.json.
// Con /pagina.html?slug=nome&anteprima=1 (dopo l'accesso al backoffice) si vedono anche quelle in bozza.
let pubbliche = null;
let richiesta = null;
const ascoltatori = new Set();

function carica() {
  if (richiesta) return;
  richiesta = fetch("/contenuti-dati/pagine.json", { cache: "no-store" })
    .then((r) => (r.ok ? r.json() : null))
    .then((j) => {
      pubbliche = Array.isArray(j?.pagine) ? j.pagine : [];
      ascoltatori.forEach((fn) => fn(pubbliche));
    })
    .catch(() => {
      pubbliche = [];
    });
}

export function usePagine() {
  const contenuti = useContenuti();
  const [valore, setValore] = useState(pubbliche);
  useEffect(() => {
    if (IS_PREVIEW) return undefined;
    ascoltatori.add(setValore);
    carica();
    if (pubbliche) setValore(pubbliche);
    return () => ascoltatori.delete(setValore);
  }, []);
  return IS_PREVIEW ? contenuti._pagine || null : valore;
}

export const slugPaginaLibera = (() => {
  const meta = document.querySelector('meta[name="pagina-libera"]')?.content;
  if (meta) return meta;
  if (/\/pagina(?:\.html)?\/?$/.test(location.pathname)) {
    return new URLSearchParams(location.search).get("slug") || "";
  }
  return "";
})();
export const isFreePage = /\/pagina(?:\.html)?\/?$/.test(location.pathname) || !!document.querySelector('meta[name="pagina-libera"]');
