import { Fragment, useState } from "react";
import {
  ArrowRightIcon,
  ArrowUpRightIcon,
  EnvelopeSimpleIcon,
  MapPinIcon,
  PhoneIcon,
  VolleyballIcon,
} from "@phosphor-icons/react";
import { PageHero } from "../components/PageHero";
import { righe, useSezione } from "../lib/contenuti";
import { useImpostazioni } from "../lib/impostazioni";

const INTERESSI = [
  "Informazioni generali",
  "Vieni a giocare",
  "Serie C maschile",
  "Prima Divisione femminile",
  "Giovanili maschili",
  "Giovanili femminili",
  "Minivolley",
  "Sponsorizzazione Foiano Pallavolo",
  "Storia e archivio",
];

// Testo su più righe → paragrafo con <br />.
const Righe = ({ testo }) =>
  testo.split("\n").map((riga, indice) => (
    <Fragment key={indice}>
      {indice > 0 && <br />}
      {riga}
    </Fragment>
  ));

export function ContactPage() {
  const contatti = useImpostazioni();
  const t = useSezione("contatti") || {};
  const interessi = righe(t.interessi, INTERESSI);
  const [name, setName] = useState("");
  const [interest, setInterest] = useState("Informazioni generali");
  const [message, setMessage] = useState("");
  const [emailPrepared, setEmailPrepared] = useState(false);
  function prepareEmail(event) {
    event.preventDefault();
    const body = `Ciao Foiano Pallavolo,
sono ${name}.

${message}

Interesse: ${interest}`;
    location.href =
      "mailto:" + contatti.email + "?subject=" +
      encodeURIComponent(interest + " - " + name) +
      "&body=" +
      encodeURIComponent(body);
    setEmailPrepared(true);
  }
  return (
    <div className="teams-page sc-page">
      <PageHero
        title={righe(t.titolo, ["PARLIAMO.", "FACCIAMO", "SQUADRA."])}
        sub={t.sottotitolo || "Per iniziare, collaborare o semplicemente conoscerci."}
        image="youth"
        crumb="CONTATTI"
      />
      <section className="sc-contact teams-wrap">
        <div>
          <div className="teams-kicker">{t.kicker1 || "SIAMO QUI PER TE"}</div>
          <h2>
            {t.titolo1a || "Il prossimo passo"}{" "}
            <em>{t.titolo1b || "comincia da qui."}</em>
          </h2>
          <p>
            Vuoi conoscere le squadre, chiedere informazioni per la tua famiglia
            o parlare di una collaborazione? Scrivici: saremo felici di
            aiutarti.
          </p>
          <div className="sc-contact-list">
            <a href={contatti.telefonoHref}>
              <PhoneIcon />
              <span>
                <small>TELEFONO</small>
                <strong>{contatti.telefono}</strong>
              </span>
              <ArrowUpRightIcon />
            </a>
            <a href={"mailto:" + contatti.email}>
              <EnvelopeSimpleIcon />
              <span>
                <small>EMAIL</small>
                <strong>{contatti.email}</strong>
              </span>
              <ArrowUpRightIcon />
            </a>
            <div>
              <MapPinIcon />
              <span>
                <small>{t.etichetta_sede || "LA NOSTRA SEDE SPORTIVA"}</small>
                <strong>
                  <Righe testo={contatti.indirizzo} />
                </strong>
              </span>
            </div>
            <div>
              <VolleyballIcon />
              <span>
                <small>FOIANO PALLAVOLO</small>
                <strong>Matricola FIPAV {contatti.matricola}</strong>
              </span>
            </div>
          </div>
        </div>
        <div className="sc-form">
          <div className="teams-kicker">{t.kicker2 || "SCRIVICI"}</div>
          <h2>{t.titolo2 || "Raccontaci di te."}</h2>
          <p>
            {t.testo2 ||
              "Compila i campi: si aprirà la tua applicazione email con il messaggio pronto da controllare e inviare."}
          </p>
          <form onSubmit={prepareEmail}>
            <label>
              Nome e cognome
              <input
                required
                autoComplete="name"
                value={name}
                onChange={(event) => setName(event.target.value)}
                placeholder="Come ti chiami?"
              />
            </label>
            <label>
              Mi interessa
              <select
                value={interest}
                onChange={(event) => setInterest(event.target.value)}
              >
                {interessi.map((item) => (
                  <option key={item}>{item}</option>
                ))}
              </select>
            </label>
            <label>
              Il tuo messaggio
              <textarea
                required
                rows="5"
                value={message}
                onChange={(event) => setMessage(event.target.value)}
                placeholder="Come possiamo aiutarti?"
              />
            </label>
            <button className="button primary" type="submit">
              Prepara l’email <ArrowRightIcon />
            </button>
            {emailPrepared && (
              <p role="status">
                Messaggio preparato. Se l’app email non si apre, scrivi a
                {contatti.email}.
              </p>
            )}
          </form>
        </div>
      </section>
      <section className="sc-location teams-wrap">
        <div>
          <div className="teams-kicker">{t.kicker3 || "LA NOSTRA CASA"}</div>
          <h2>
            {t.titolo3a || "Ci vediamo"} <em>{t.titolo3b || "in palestra."}</em>
          </h2>
          <p>
            <Righe
              testo={
                t.testo3 ||
                "Palazzetto dello Sport Loredano Vannuccini\nVia Foro Boario, Foiano della Chiana (AR)."
              }
            />
          </p>
          <p>
            {t.testo3b ||
              "Contattaci per confermare sede e orari dell’attività che ti interessa."}
          </p>
          <a
            className="button primary"
            href={
              t.mappa ||
              "https://www.google.com/maps/search/?api=1&query=Palazzetto+dello+Sport+Via+Foro+Boario+Foiano+della+Chiana"
            }
            target="_blank"
            rel="noopener noreferrer"
          >
            Apri la mappa <ArrowUpRightIcon />
          </a>
        </div>
        <div className="sc-location-art">
          <MapPinIcon weight="thin" />
          <strong>
            FOIANO
            <br />
            DELLA
            <br />
            CHIANA.
          </strong>
          <span>DAL 1976 · SEMPRE IN CAMPO</span>
        </div>
      </section>
      <section className="teams-join on-red">
        <div className="teams-wrap">
          <div>
            <h2>{t.banner_titolo || "IL TUO POSTO È QUI."}</h2>
            <p>{t.banner_testo || "Scopri tutte le nostre squadre."}</p>
          </div>
          <a className="button white" href={t.banner_link || "/squadre.html"}>
            {t.banner_pulsante || "Scopri le squadre"} <ArrowRightIcon />
          </a>
        </div>
      </section>
    </div>
  );
}
