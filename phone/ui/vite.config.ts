import { fileURLToPath, URL } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { legalCommentsAtEnd } from './build/legalComments.ts'
import { openSourceLicenses } from './build/licenses.ts'
import { phoneIcons } from './build/phoneIcons.ts'

/**
 * The phone app's interface: all its own code under `@` (src/{app,components,modules}), the API client
 * and the native bridge included; it shares no code with the web app. It builds into ../public/spa, which the app's server serves
 * (routes/web.php); the base is /spa/.
 */
const HERE = fileURLToPath(new URL('.', import.meta.url))

export default defineConfig(({ command }) => ({
  // the app's server serves the build under /spa/; the dev server and the tests serve from /
  base: command === 'build' ? '/spa/' : '/',
  plugins: [vue(), phoneIcons(HERE.replace(/\/$/, '')), legalCommentsAtEnd(), openSourceLicenses(HERE.replace(/\/$/, ''))],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)), '@vendor': fileURLToPath(new URL('../vendor', import.meta.url)), '@brand': fileURLToPath(new URL('../brand', import.meta.url)) },
    dedupe: ['vue', 'vue-router', 'pinia', 'vue-i18n'],
  },
  build: {
    outDir: fileURLToPath(new URL('../public/spa', import.meta.url)),
    emptyOutDir: true,
    // a release keeps its source maps on the developer's machine (scripts/build-web.sh moves them out of the app)
    sourcemap: process.env.SOURCE_MAPS ? 'hidden' : false,
    cssCodeSplit: false,
    modulePreload: false,
    chunkSizeWarningLimit: 5000,
    rolldownOptions: { output: { comments: { legal: true }, entryFileNames: 'assets/app.js', chunkFileNames: 'assets/[name]-[hash].js', assetFileNames: (a) => (a.names?.some((n) => n.endsWith('.css')) ? 'assets/app.css' : 'assets/[name]-[hash][extname]') } },
  },
  // E2E_LOCAL_URL: the phone's own Laravel in the on-the-phone and sync end-to-end runs (in the app it serves this page)
  server: { port: 5174, fs: { allow: [HERE, '../vendor', '../brand'] }, proxy: process.env.E2E_LOCAL_URL ? { '/api/local': process.env.E2E_LOCAL_URL } : undefined },
  // four workers: as fast as one per core (each loads its own jsdom and Vue), at a fifth of the memory
  test: { environment: 'jsdom', include: ['tests/unit/**/*.spec.ts'], maxWorkers: 4 },
}) as import('vite').UserConfig)
