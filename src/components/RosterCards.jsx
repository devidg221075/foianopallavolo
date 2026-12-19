import { ROSTERS } from "../data/roster";
import { useSezione } from "../lib/contenuti";

// "La rosa": gli atleti della prima squadra (solo Serie C maschile e Prima Divisione femminile).
// Di base le figurine già pronte; dal backoffice si possono cambiare, aggiungere atleti con foto semplice e indicare lo staff.
export function RosterCards({ team }) {
  const base = ROSTERS[team.id];
  const t = useSezione("squadra_" + team.id) || {};
  if (!base) return null;
  const salvati = Array.isArray(t.atleti) && t.atleti.length ? t.atleti : null;
  const atleti = salvati
    ? salvati.filter((a) => a.foto || a.nome)
    : base.players.map(([file, nome]) => ({
        nome,
        foto: "/assets/rosa/" + base.folder + "/" + file + ".webp",
        figurina: true,
      }));
  const staff = Array.isArray(t.staff) ? t.staff.filter((p) => p.nome) : [];
  return (
    <section
      className="roster teams-wrap"
      id="rosa"
      aria-labelledby="rosa-title"
    >
      <div className="teams-heading" data-reveal>
        <div className="teams-kicker">LA ROSA · {team.short.toUpperCase()}</div>
        <h2 id="rosa-title">{t.rosa_titolo || base.title}</h2>
        <p>{team.name}: tutti i volti di chi scende in campo per Foiano.</p>
      </div>
      <ul className="roster-grid">
        {atleti.map((a, index) => (
          <li
            className={"roster-card" + (a.figurina ? "" : " roster-semplice")}
            key={(a.foto || a.nome) + index}
            style={{ "--i": index % 5 }}
          >
            {a.foto && (
              <img
                src={a.foto}
                alt={a.figurina ? a.nome + ", " + team.name : ""}
                width="720"
                height="720"
                loading="lazy"
              />
            )}
            {a.numero && !a.figurina && <span className="roster-num">{a.numero}</span>}
            {!a.figurina && (
              <span className="roster-nome">
                <strong>{a.nome}</strong>
                {a.ruolo && <small>{a.ruolo}</small>}
              </span>
            )}
            <span className="roster-tag">{team.short}</span>
          </li>
        ))}
      </ul>
      {staff.length > 0 && (
        <div className="roster-staff">
          <div className="teams-kicker">ALLENATORI E STAFF</div>
          <ul>
            {staff.map((p, index) => (
              <li key={p.nome + index}>
                {p.foto && <img src={p.foto} alt="" loading="lazy" width="120" height="120" />}
                <strong>{p.nome}</strong>
                {p.ruolo && <span>{p.ruolo}</span>}
              </li>
            ))}
          </ul>
        </div>
      )}
    </section>
  );
}
