import { useSezione } from "./contenuti";

// Contatti del club: gli stessi nel footer e nella pagina Contatti.
const PREDEFINITE = {
  telefono: "333 9331480",
  email: "marketing.foianopallavolo@gmail.com",
  indirizzo: "Via Foro Boario\nFoiano della Chiana (AR)",
  matricola: "100460024",
};

export function useImpostazioni() {
  const salvate = useSezione("impostazioni") || {};
  const valori = { ...PREDEFINITE };
  for (const chiave of Object.keys(PREDEFINITE)) {
    if (salvate[chiave]) valori[chiave] = salvate[chiave];
  }
  const cifre = valori.telefono.replace(/[^\d+]/g, "");
  return {
    ...valori,
    telefonoHref: "tel:" + (cifre.startsWith("+") ? cifre : "+39" + cifre),
    righeIndirizzo: valori.indirizzo.split("\n").filter(Boolean),
  };
}

// Testo su più righe → elementi separati da <br />.
export const conARiga = (righe, Br) =>
  righe.flatMap((riga, indice) => (indice ? [Br(indice), riga] : [riga]));
