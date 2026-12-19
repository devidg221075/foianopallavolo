import { useSezione } from "./contenuti";
import { currentTeamId, isInnerPage, isTeamsPage } from "./routes";

// Voci del menu: quelle del sito, finché dal backoffice non vengono modificate.
export const MENU_PREDEFINITO = [
  { id: "home", etichetta: "Home", url: "/", intestazione: true, pie: true },
  { id: "squadre", etichetta: "Squadre", url: "/squadre.html", intestazione: true, pie: true },
  { id: "storia", etichetta: "Dal 1976", url: "/dal-1976.html", intestazione: true, pie: true },
  { id: "partite", etichetta: "Partite e risultati", url: "/partite-risultati.html", intestazione: true, pie: true },
  { id: "galleria", etichetta: "Galleria", url: "/galleria.html", intestazione: true, pie: true },
  { id: "club", etichetta: "Il club", url: "/il-club.html", intestazione: true, pie: true },
  { id: "news", etichetta: "News", url: "/#news", intestazione: false, pie: true },
  { id: "sponsor", etichetta: "Sponsor", url: "/sponsor.html", intestazione: true, pie: true },
  { id: "contatti", etichetta: "Contatti", url: "/contatti.html", intestazione: true, pie: true },
];

export function useMenu() {
  const sezione = useSezione("menu");
  return sezione?.voci?.length ? sezione.voci : MENU_PREDEFINITO;
}

// La voce corrisponde alla pagina aperta?
export function isCurrent(voce) {
  if (voce.id === "home") return !isInnerPage;
  if (voce.id === "squadre") return isTeamsPage || !!currentTeamId;
  const path = voce.url.split("#")[0].split("?")[0];
  return !!path && path !== "/" && location.pathname === path;
}
