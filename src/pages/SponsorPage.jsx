import { ArrowRightIcon, ArrowUpRightIcon } from "@phosphor-icons/react";
import { PageHero } from "../components/PageHero";
import { righe, useSezione } from "../lib/contenuti";

const BENEFICI = [
  ["Territorio", "Sostieni una realtà sportiva radicata a Foiano della Chiana."],
  ["Comunità", "Affianca le attività di atleti, atlete e famiglie."],
  ["Visibilità", "Valuta con la società gli spazi disponibili e le opportunità di presenza."],
];
const SPAZI = ["MAIN PARTNER", "OFFICIAL PARTNER", "OFFICIAL PARTNER", "OFFICIAL PARTNER"];

export function SponsorPage({ openContact }) {
  const t = useSezione("sponsor") || {};
  const v = (chiave, predefinito) => t[chiave] || predefinito;
  const benefici =
    Array.isArray(t.benefici) && t.benefici.length
      ? t.benefici.map((x) => [x.titolo, x.testo])
      : BENEFICI;
  const partner = Array.isArray(t.partner) ? t.partner.filter((p) => p.nome || p.logo) : [];
  return (
    <div className="teams-page sc-page">
      <PageHero
        title={righe(t.hero_titolo, ["INSIEME.", "PER LO SPORT.", "PER FOIANO."])}
        sub={v("hero_sub", "Il tuo marchio al fianco della nostra passione.")}
        image="story"
        crumb="SPONSOR"
      />
      <section className="sc-intro teams-wrap">
        <div>
          <div className="teams-kicker">{v("intro_kicker", "DIVENTA PARTNER")}</div>
          <h2>
            {v("intro_titolo1", "La squadra si costruisce")}{" "}
            <em>{v("intro_titolo2", "anche fuori dal campo.")}</em>
          </h2>
        </div>
        <div>
          <p>
            {v("intro_testo", "Sostenere Foiano Pallavolo significa affiancare un progetto sportivo che dal 1976 unisce atleti, famiglie e territorio. Dalle prime squadre al Minivolley, ogni contributo aiuta a far crescere la nostra comunità.")}
          </p>
          <button
            className="button primary"
            onClick={() => openContact("Sponsorizzazione Foiano Pallavolo")}
          >
            {v("intro_pulsante", "Parliamo di partnership")} <ArrowRightIcon />
          </button>
        </div>
      </section>
      <section className="sc-benefits teams-wrap">
        <div className="teams-kicker">IL VALORE DI FARE SQUADRA</div>
        <h2>Una passione condivisa.</h2>
        <div className="sc-grid">
          {benefici.map(([O, h], i) => (
            <article key={O}>
              <span>0{i + 1}</span>
              <h3>{O}</h3>
              <p>{h}</p>
            </article>
          ))}
        </div>
      </section>
      <section className="sc-package">
        <div className="teams-wrap">
          <div className="teams-kicker">OPPORTUNITÀ DI COLLABORAZIONE</div>
          <h2>{v("pacchetto_titolo", "Vuoi diventare nostro sponsor? Contattaci!")}</h2>
          <p>
            {v("pacchetto_testo", "Raccontaci la tua attività: costruiamo insieme la collaborazione più adatta a te e alla squadra.")}
          </p>
          <div className="sc-package-note">
            <button
              className="text-link"
              onClick={() => openContact("Richiesta informazioni sponsor")}
            >
              Contattaci <ArrowUpRightIcon />
            </button>
          </div>
        </div>
      </section>
      <section className="sc-partners teams-wrap">
        <div className="teams-kicker">I PARTNER DEL CLUB</div>
        <h2>{v("partner_titolo", "Al nostro fianco, in campo.")}</h2>
        <p>{v("partner_testo", "Spazi dedicati ai marchi che sostengono Foiano Pallavolo.")}</p>
        <div className="sc-logos">
          {partner.length
            ? partner.map((p, index) => {
                const corpo = (
                  <>
                    {p.logo ? <img src={p.logo} alt={p.nome} loading="lazy" /> : <strong>{p.nome}</strong>}
                    {p.livello && <span>{p.livello}</span>}
                  </>
                );
                return p.link ? (
                  <a key={index} href={p.link} target="_blank" rel="noopener noreferrer">
                    {corpo}
                  </a>
                ) : (
                  <div key={index}>{corpo}</div>
                );
              })
            : SPAZI.map((item, index) => (
                <div key={index}>
                  <strong>{item}</strong>
                  <span>Spazio riservato al logo</span>
                </div>
              ))}
        </div>
      </section>
      <section className="teams-join on-red">
        <div className="teams-wrap">
          <div>
            <h2>{v("banner_titolo", "FACCIAMO SQUADRA.")}</h2>
            <p>{v("banner_testo", "Costruiamo insieme la collaborazione più adatta.")}</p>
          </div>
          <button
            className="button white"
            onClick={() => openContact("Sponsorizzazione Foiano Pallavolo")}
          >
            {v("banner_pulsante", "Diventa sponsor")} <ArrowRightIcon />
          </button>
        </div>
      </section>
    </div>
  );
}
