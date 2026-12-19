import { ArrowRightIcon } from "@phosphor-icons/react";
import { IS_PREVIEW } from "../lib/contenuti";
import { slugPaginaLibera, usePagine } from "../lib/pagine";

const paragrafi = (testo) =>
  String(testo || "")
    .split(/\n{2,}/)
    .map((p) => p.trim())
    .filter(Boolean)
    .map((p, i) => (
      <p key={i}>
        {p.split("\n").flatMap((riga, j) => (j ? [<br key={j} />, riga] : [riga]))}
      </p>
    ));

function youtubeId(url) {
  const m = String(url || "").match(
    /(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/,
  );
  return m ? m[1] : "";
}

const Pulsante = ({ testo, link, classe = "button primary" }) =>
  testo && link ? (
    <a className={classe} href={link}>
      {testo} <ArrowRightIcon />
    </a>
  ) : null;

function Blocco({ b }) {
  switch (b.tipo) {
    case "testo":
      return (
        <section className="fp-blocco fp-testo teams-wrap">
          {b.titolo && <h2>{b.titolo}</h2>}
          <div className="fp-corpo">{paragrafi(b.testo)}</div>
          <Pulsante testo={b.pulsante} link={b.link} />
        </section>
      );
    case "foto_testo":
      return (
        <section className={"fp-blocco fp-foto-testo teams-wrap" + (b.lato === "destra" ? " fp-destra" : "")}>
          {b.foto && <img src={b.foto} alt={b.titolo || ""} loading="lazy" />}
          <div>
            {b.titolo && <h2>{b.titolo}</h2>}
            <div className="fp-corpo">{paragrafi(b.testo)}</div>
            <Pulsante testo={b.pulsante} link={b.link} />
          </div>
        </section>
      );
    case "foto":
      return b.foto ? (
        <figure className="fp-blocco fp-foto teams-wrap">
          <img src={b.foto} alt={b.didascalia || ""} loading="lazy" />
          {b.didascalia && <figcaption>{b.didascalia}</figcaption>}
        </figure>
      ) : null;
    case "galleria":
      return (
        <section className="fp-blocco teams-wrap">
          {b.titolo && <h2>{b.titolo}</h2>}
          <div className="fp-galleria">
            {(b.voci || []).filter((v) => v.foto).map((v, i) => (
              <figure key={i}>
                <img src={v.foto} alt={v.titolo || ""} loading="lazy" />
                {v.titolo && <figcaption>{v.titolo}</figcaption>}
              </figure>
            ))}
          </div>
        </section>
      );
    case "schede":
      return (
        <section className="fp-blocco teams-wrap">
          {b.titolo && <h2>{b.titolo}</h2>}
          <div className="fp-schede">
            {(b.voci || []).map((v, i) => {
              const corpo = (
                <>
                  {v.foto && <img src={v.foto} alt="" loading="lazy" />}
                  <h3>{v.titolo}</h3>
                  <div className="fp-corpo">{paragrafi(v.testo)}</div>
                </>
              );
              return v.link ? (
                <a key={i} className="fp-scheda" href={v.link}>{corpo}</a>
              ) : (
                <article key={i} className="fp-scheda">{corpo}</article>
              );
            })}
          </div>
        </section>
      );
    case "video": {
      const id = youtubeId(b.video);
      return id ? (
        <section className="fp-blocco teams-wrap">
          {b.titolo && <h2>{b.titolo}</h2>}
          <div className="fp-video">
            <iframe
              src={"https://www.youtube-nocookie.com/embed/" + id}
              title={b.titolo || "Video"}
              loading="lazy"
              allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
              allowFullScreen
            />
          </div>
        </section>
      ) : null;
    }
    case "citazione":
      return (
        <blockquote className="fp-blocco fp-citazione teams-wrap">
          <p>{b.testo}</p>
          {b.didascalia && <cite>{b.didascalia}</cite>}
        </blockquote>
      );
    case "banda":
      return (
        <section className="teams-join on-red fp-banda">
          <div className="teams-wrap">
            <div>
              {b.titolo && <h2>{b.titolo}</h2>}
              {b.testo && <p>{b.testo}</p>}
            </div>
            <Pulsante testo={b.pulsante} link={b.link} classe="button white" />
          </div>
        </section>
      );
    case "elenco":
      return (
        <section className="fp-blocco teams-wrap">
          {b.titolo && <h2>{b.titolo}</h2>}
          <ul className="fp-punti">
            {(b.punti || []).filter(Boolean).map((p, i) => (
              <li key={i}>{p}</li>
            ))}
          </ul>
        </section>
      );
    default:
      return null;
  }
}

export function FreePage() {
  const pagine = usePagine();
  const pagina = (pagine || []).find((p) => p.slug === slugPaginaLibera && (p.pubblicata || IS_PREVIEW));
  if (pagine && !pagina) {
    document.title = "Pagina non trovata — Foiano Pallavolo";
    return (
      <div className="teams-page fp-vuota teams-wrap">
        <h1>Pagina non trovata.</h1>
        <p>Questa pagina non esiste più o non è ancora pubblicata.</p>
        <a className="button primary" href="/">
          Torna alla home <ArrowRightIcon />
        </a>
      </div>
    );
  }
  if (!pagina) return <div className="teams-page fp-vuota teams-wrap" aria-busy="true" />;
  if (IS_PREVIEW) document.title = "Anteprima · " + pagina.titolo;
  return (
    <div className="teams-page fp-pagina">
      <section className="teams-hero on-red">
        <img
          className="teams-hero-photo"
          src={pagina.foto_testata || "/assets/story.webp"}
          alt=""
          fetchPriority="high"
        />
        <div className="teams-hero-red" />
        <div className="teams-hero-copy">
          <div className="teams-breadcrumb">
            <a href="/">HOME</a>
            <span>/</span>
            {pagina.titolo.toUpperCase()}
          </div>
          <h1>
            <span>{pagina.titolo}</span>
          </h1>
          {pagina.sottotitolo && <p>{pagina.sottotitolo}</p>}
        </div>
      </section>
      {IS_PREVIEW && !pagina.pubblicata && (
        <p className="fp-bozza">ANTEPRIMA · questa pagina non è ancora pubblicata</p>
      )}
      {(pagina.blocchi || []).map((b, i) => (
        <Blocco key={i} b={b} />
      ))}
    </div>
  );
}
