import { featuredNews } from "./news";
import { useSezione } from "../lib/contenuti";

const ALL_HERO_SLIDES = [
  {
    k: "man",
    eyebrow: "Foiano Pallavolo · Dal 1976",
    lines: ["IL NOSTRO", "GIOCO.", "LA NOSTRA", "PASSIONE."],
    image: "immagini/giocatore-schiacciata",
    small: "squadra-serie-c",
    label: "Serie C maschile",
    cta: "Le nostre squadre",
    href: "/squadre.html",
  },
  {
    k: "woman",
    eyebrow: "Prima Divisione femminile",
    lines: ["LA NOSTRA", "FORZA.", "ESSERE", "SQUADRA."],
    image: "hero-woman",
    small: "women",
    label: "Prima Divisione femminile",
    cta: "Scopri il femminile",
    href: "/squadre.html",
  },
  {
    k: "young",
    eyebrow: "Minivolley · Settore giovanile",
    lines: ["PICCOLI", "PASSI.", "GRANDI", "EMOZIONI."],
    image: "hero-man",
    small: "youth",
    label: "Il futuro comincia qui",
    cta: "Vieni a giocare",
    href: "/#inizia",
  },
];

if (featuredNews) {
  ALL_HERO_SLIDES.push({
    k: "news",
    news: featuredNews,
    ...featuredNews.hero,
    label: featuredNews.title,
    href: "/dal-1976.html#" + featuredNews.id,
  });
}

// Slide mostrate oggi nella hero. Per ora c'è solo la foto di squadra della Serie C ("man").
// Quando ci saranno le foto di Prima Divisione femminile, giovanili e Minivolley, aggiungi qui
// i loro codici: "woman" (femminile), "young" (giovanili e Minivolley), "news" (notizia in evidenza).
// Con più di una slide tornano da soli frecce, pausa e scorrimento automatico.
const ENABLED_HERO_SLIDES = ["man"];

export const HERO_SLIDES = ALL_HERO_SLIDES.filter((slide) =>
  ENABLED_HERO_SLIDES.includes(slide.k),
);

// Slide scelte dal backoffice (Home · slider); senza modifiche restano quelle sopra.
export function useHeroSlides() {
  const home = useSezione("home");
  if (!home?.slides?.length) return HERO_SLIDES;
  const slides = home.slides
    .filter((slide) => slide.attiva && slide.foto)
    .map((slide, index) => ({
      k: slide.k || "man",
      id: "slide" + index,
      eyebrow: slide.eyebrow,
      lines: slide.righe.filter(Boolean).length ? slide.righe.filter(Boolean) : [""],
      image: slide.foto,
      small: slide.foto_piccola,
      label: slide.etichetta,
      cta: slide.pulsante,
      href: slide.link || "/squadre.html",
    }));
  return slides.length ? slides : HERO_SLIDES;
}
