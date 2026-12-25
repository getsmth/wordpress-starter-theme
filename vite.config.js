import { defineConfig } from 'vite';

// Builds the theme's SCSS + JS into assets/dist/ with a manifest that
// inc/enqueue.php reads for content-hashed cache busting. Per-block styles and
// view scripts are pulled in via import.meta.glob in src/main.js, so there is no
// per-block entry list here — drop a blocks/<slug>/style.scss or view.js and
// it's bundled automatically.
//
// A block that needs a heavy library (e.g. Three.js in a hero) should load it
// with a dynamic import() inside its view.js — Rollup then code-splits it into
// its own chunk that only downloads where that block renders.
export default defineConfig({
  // Relative base so built CSS url() references resolve against the stylesheet's
  // own location under /wp-content/themes/wp-starter/assets/dist/ on any install.
  base: './',
  publicDir: false,
  build: {
    outDir: 'assets/dist',
    emptyOutDir: true,
    manifest: true,
    sourcemap: true,
    // Pin the CSS transpile target so a future esbuild default bump can't
    // silently drop a vendor prefix that a supported browser still needs.
    cssTarget: ['chrome95', 'edge95', 'firefox95', 'safari14'],
    rollupOptions: {
      input: {
        main: 'src/main.js',
      },
    },
  },
});
