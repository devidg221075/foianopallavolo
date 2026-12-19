import {
  ArrowRightIcon,
  CaretDownIcon,
  ListIcon,
  XIcon,
} from "@phosphor-icons/react";
import { TeamMegaMenu } from "./TeamMenu";
import { ASSET_BASE } from "../config";
import { TEAMS } from "../data/teams";
import { currentTeamId, teamHref } from "../lib/routes";
import { isCurrent, useMenu } from "../lib/menu";

export function SiteHeader({
  mobileMenuOpen,
  openContact,
  scrolled,
  setMobileMenuOpen,
  setTeamsMenuOpen,
  teamsMenuOpen,
}) {
  const menu = useMenu();
  return (
    <header className={"site-header " + (scrolled ? "scrolled" : "")}>
      <a
        href="/"
        className="brand"
        aria-label="Foiano Pallavolo, torna alla home"
      >
        <img
          src={ASSET_BASE + "logo-ufficiale-fondo-rosso.png"}
          alt="Logo ufficiale Foiano Pallavolo"
        />
        <div className="brand-copy">
          <strong>FOIANO PALLAVOLO</strong>
          <span>DAL 1976</span>
        </div>
      </a>
      <nav aria-label="Menu principale" className="desktop-nav">
        {menu
          .filter((voce) => voce.intestazione)
          .map((voce) =>
            voce.id === "squadre" ? (
              <div
                key={voce.id}
                className="nav-with-menu"
                onMouseEnter={(event) => {
                  if (!event.target.closest(".mega-toggle")) {
                    setTeamsMenuOpen(true);
                  }
                }}
                onMouseLeave={() => setTeamsMenuOpen(false)}
                onBlur={(event) => {
                  if (!event.currentTarget.contains(event.relatedTarget)) {
                    setTeamsMenuOpen(false);
                  }
                }}
                onKeyDown={(event) => {
                  if (event.key === "Escape") {
                    event.preventDefault();
                    setTeamsMenuOpen(false);
                    event.currentTarget.querySelector(".mega-toggle")?.focus();
                  }
                  if (event.key === "ArrowDown") {
                    event.preventDefault();
                    setTeamsMenuOpen(true);
                    requestAnimationFrame(() => {
                      return document
                        .querySelector("#squadre-mega-menu a")
                        ?.focus();
                    });
                  }
                }}
              >
                <a
                  href={voce.url}
                  aria-current={isCurrent(voce) ? "page" : undefined}
                >
                  {voce.etichetta}
                </a>
                <button
                  className="mega-toggle"
                  aria-label={
                    teamsMenuOpen ? "Chiudi menu Squadre" : "Apri menu Squadre"
                  }
                  aria-expanded={teamsMenuOpen}
                  aria-controls="squadre-mega-menu"
                  onClick={() => setTeamsMenuOpen((open) => !open)}
                >
                  <CaretDownIcon size={14} />
                </button>
                {teamsMenuOpen && (
                  <TeamMegaMenu
                    teams={TEAMS}
                    teamHref={teamHref}
                    active={currentTeamId}
                    close={() => setTeamsMenuOpen(false)}
                  />
                )}
              </div>
            ) : (
              <a
                key={voce.id}
                href={voce.url}
                aria-current={isCurrent(voce) ? "page" : undefined}
              >
                {voce.etichetta}
              </a>
            ),
          )}
      </nav>
      <button
        className="button primary header-cta"
        onClick={() => openContact()}
      >
        Vieni a giocare <ArrowRightIcon size={20} />
      </button>
      <button
        className="menu-button"
        aria-label={mobileMenuOpen ? "Chiudi menu" : "Apri menu"}
        aria-expanded={mobileMenuOpen}
        onClick={() => setMobileMenuOpen((open) => !open)}
      >
        {mobileMenuOpen ? <XIcon /> : <ListIcon />}
      </button>
    </header>
  );
}
