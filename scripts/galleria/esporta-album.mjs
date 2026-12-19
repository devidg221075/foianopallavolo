// Esporta gli album scritti nel codice (src/data/gallery.js) in public/admin/album-esistenti.json,
// il file che il backoffice usa per «Importa gli album già presenti sul sito».
// Uso:  node scripts/galleria/esporta-album.mjs
import { writeFileSync } from "node:fs";
import { ALBUMS, photoAlt } from "../../src/data/gallery.js";

const albums = ALBUMS.map((a) => ({
  id: a.id,
  title: a.title,
  category: a.category,
  type: a.category === "partite" ? "partita" : "album",
  date: a.date || "",
  matchDate: a.matchDate || "",
  year: a.year || "",
  home: a.home || "",
  away: a.away || "",
  competition: a.competition || "",
  team: a.team || "",
  description: a.description || "",
  cover: a.cover || a.photos[0]?.file || "",
  photos: a.photos.map((p, i) => ({ file: p.file, width: p.width, height: p.height, alt: photoAlt(a, p, i) })),
}));
writeFileSync(new URL("../../public/admin/album-esistenti.json", import.meta.url), JSON.stringify({ albums }, null, 1));
console.log(albums.length + " album esportati");
