import { createRoot } from "react-dom/client";
import { StrictMode } from "react";
import { App } from "./App";
import "./styles/01-fondamenta.css";
import "./styles/02-home-ridisegnata.css";
import "./styles/03-header-footer.css";
import "./styles/04-squadre.css";
import "./styles/05-storia-club-news.css";
import "./styles/06-sponsor-contatti.css";
import "./styles/07-partite-risultati.css";
import "./styles/08-correzioni-finali.css";
import "./styles/09-galleria.css";
import "./styles/10-fipav.css";
import "./styles/11-rosa.css";
import "./styles/12-pagine-libere.css";

createRoot(document.getElementById("root")).render(
  <StrictMode>
    <App />
  </StrictMode>,
);

// Contatore di visite anonimo (senza cookie): vedi /api/visita.php. Non parte nelle anteprime né con "Do Not Track".
if (!/[?&]anteprima=1\b/.test(location.search) && navigator.doNotTrack !== "1" && navigator.sendBeacon) {
  try {
    navigator.sendBeacon("/api/visita.php", JSON.stringify({ p: location.pathname }));
  } catch {
    // il contatore è facoltativo
  }
}
