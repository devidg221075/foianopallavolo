import { ArrowRightIcon, ArrowUpRightIcon } from "@phosphor-icons/react";
import { Eyebrow } from "./Eyebrow";
import { useMenu } from "../lib/menu";
import { MobileTeamLinks } from "./TeamMenu";
import { TEAMS } from "../data/teams";
import { currentTeamId, teamHref } from "../lib/routes";

export function MobileMenu({ openContact, setMobileMenuOpen }) {
  const menu = useMenu();
  return (
    <nav className="mobile-menu" aria-label="Menu mobile">
      <Eyebrow>Foiano Pallavolo</Eyebrow>
      {menu
        .filter((voce) => voce.intestazione)
        .map((voce, index) =>
          voce.id === "squadre" ? (
            <div key={voce.id} className="mobile-squadre-entry">
              <a href={voce.url} onClick={() => setMobileMenuOpen(false)}>
                <small>{String(index + 1).padStart(2, "0")}</small>
                {voce.etichetta}
                <ArrowUpRightIcon />
              </a>
              <MobileTeamLinks
                teams={TEAMS}
                teamHref={teamHref}
                active={currentTeamId}
              />
            </div>
          ) : (
            <a
              key={voce.id}
              href={voce.url}
              onClick={() => setMobileMenuOpen(false)}
            >
              <small>{String(index + 1).padStart(2, "0")}</small>
              {voce.etichetta}
              <ArrowUpRightIcon />
            </a>
          ),
        )}
      <button
        className="button primary"
        onClick={() => {
          setMobileMenuOpen(false);
          openContact();
        }}
      >
        Vieni a giocare <ArrowRightIcon />
      </button>
      <span className="mobile-menu-bottom">
        Una passione che continua. Dal 1976.
      </span>
    </nav>
  );
}
