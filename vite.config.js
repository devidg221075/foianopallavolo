import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

// Sito statico multi-pagina: ogni pagina è un file HTML che monta la stessa app React.
// La pagina da mostrare viene scelta da src/lib/routes.js in base all'URL.
const pages = [
  'index',
  'squadre',
  'serie-c-maschile',
  'prima-divisione-femminile',
  'giovanili-maschili',
  'giovanili-femminili',
  'minivolley',
  'dal-1976',
  'partite-risultati',
  'galleria',
  'il-club',
  'sponsor',
  'contatti',
  'pagina',
];

// Le pagine create dal backoffice (/nome.html) non possono conoscere i nomi con codice univoco dei file del sito:
// puntano a questi due file dal nome fisso, che a ogni build rimandano ai file aggiornati.
const avvioPagineLibere = () => ({
  name: 'avvio-pagine-libere',
  closeBundle() {
    const dist = resolve(import.meta.dirname, 'dist');
    const html = readFileSync(resolve(dist, 'pagina.html'), 'utf8');
    const js = html.match(/<script[^>]+src="([^"]+)"/)?.[1];
    const css = html.match(/<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"/)?.[1];
    if (!js || !css) throw new Error('pagina.html: script o stile non trovati');
    writeFileSync(resolve(dist, 'pagina-avvio.js'), `import "${js}";\n`);
    writeFileSync(resolve(dist, 'pagina-avvio.css'), `@import url("${css}");\n`);
  },
});

export default defineConfig({
  plugins: [react(), avvioPagineLibere()],
  build: {
    rollupOptions: {
      input: Object.fromEntries(pages.map((name) => [name, resolve(import.meta.dirname, `${name}.html`)])),
    },
  },
});
