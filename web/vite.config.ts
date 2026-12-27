import { existsSync, readFileSync } from 'node:fs'
import { fileURLToPath, URL } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig, type Plugin } from 'vite'
import { legalCommentsAtEnd } from './build/legalComments.ts'
import { lucideIcons } from './build/lucideIcons.ts'

const HERE = fileURLToPath(new URL('.', import.meta.url))
// the Design page reads the repository's kit.json, when there is one, to link to the kit at that version
const KIT_JSON = ['../kit.json'].filter((p) => existsSync(fileURLToPath(new URL(p, import.meta.url))))

/**
 * The web bundle. The rule is the platform's "One web bundle, versioned", inherited with the platform layer and never
 * re-recorded in Bootbox's decision log, narrowed so that heavy, rarely used code loads on demand:
 *
 * - The app's code is one assets/app.js and one assets/app.css, loaded once at start, so moving between pages never
 *   waits for a page's code (on a slow network a lazy page made users click twice). Route-level chunks stay ruled out:
 *   every module goes into the `app` chunk below, including the pages the router imports with import().
 * - Load on demand, with no visual change: the rich-text editor (Tiptap + ProseMirror, ~370 KB) is
 *   assets/editor-<hash>.js, loaded by RichText (and fetched when the app is idle); each Lucide icon that only data
 *   names (the icon a menu or another record stores) is assets/icons/<name>-<hash>.js, loaded when first shown
 *   (build/lucideIcons.ts). Icons the code names stay in app.js. Highcharts (~1 MB with its exporting and
 *   accessibility modules) is assets/charts-<hash>.js, loaded only when a report page draws its chart.
 * - app.js and app.css keep fixed names; index.html links them with ?v=<build time>, so a deploy's new ?v reaches every
 *   browser without a hard refresh (Laravel's catch-all route returns public/index.html, spa.blade.php). The on-demand
 *   chunks import app.js with the same ?v, or the browser would run a second copy of the app. That import is written
 *   into the chunk after its content hash is made, so the hash alone does not change with the build: a chunk's file name
 *   carries the build time too (`-<build>`), or an edge cache (Cloudflare) would keep serving the last build's chunk under
 *   the same name, which loads that build's app.js beside the new one (the page loaded twice).
 */
const BUILD = Date.now().toString()
const WEB = fileURLToPath(new URL('.', import.meta.url))
const icons = lucideIcons(WEB)
const EDITOR =
  /[\\/]node_modules[\\/](@tiptap|prosemirror-[^\\/]+|linkifyjs|orderedmap|rope-sequence|w3c-keyname)[\\/]|[\\/]src[\\/]components[\\/]app[\\/]rich-text[\\/]editor\.ts$/
const CHARTS = /[\\/]node_modules[\\/]highcharts[\\/]/
const ICON_FILE = /[\\/]lucide-vue-next[\\/]dist[\\/]esm[\\/]icons[\\/][^\\/]+\.js$/

function versionedBundle(version = BUILD): Plugin {
  return {
    name: 'bootbox-versioned-bundle',
    apply: 'build',
    transformIndexHtml: {
      order: 'post',
      handler(html, ctx) {
        html = html.replace(/(\/assets\/app\.(?:js|css))(?=["'])/g, `$1?v=${version}`)
        // app.js's own static imports (the bundler's small runtime file, with Vite 8) start loading beside it, not after it
        const entry = Object.values(ctx.bundle ?? {}).find((c) => c.type === 'chunk' && c.isEntry && c.fileName === 'assets/app.js')
        const preload = entry?.type === 'chunk' ? entry.imports.map((f) => `<link rel="modulepreload" crossorigin href="/${f}">`).join('\n    ') : ''
        return preload ? html.replace(/(\s*)(<script\b[^>]*\/assets\/app\.js)/, `$1${preload}$1$2`) : html
      },
    },
    generateBundle(_, bundle) {
      for (const chunk of Object.values(bundle)) {
        if (chunk.type === 'chunk' && !chunk.isEntry) chunk.code = chunk.code.replace(/(["'])((?:\.\.?\/)+)app\.js\1/g, `$1$2app.js?v=${version}$1`)
      }
    },
  }
}

/** The product's boot curtain (brand/boot.json, written by npm run brand) into index.html, which the product never edits. */
function brandBoot(): Plugin {
  return {
    name: 'bootbox-brand-boot',
    // before Vite's own handling of the page: its inline style is processed after, with the placeholder already filled
    transformIndexHtml: {
      order: 'pre',
      handler(html) {
        const boot = JSON.parse(readFileSync(fileURLToPath(new URL('./brand/boot.json', import.meta.url)), 'utf8')) as { style: string; loader: string }
        return html
          .replace(/\/\* brand:style[^*]*\*\//, () => boot.style)
          .replace(/<!--brand:loader[^>]*-->/, () => boot.loader)
      },
    },
  }
}

export default defineConfig({
  // two dev servers at once (the two halves of the end-to-end tests) each keep their own pre-bundled packages
  cacheDir: process.env.E2E_VITE_CACHE_DIR || undefined,
  plugins: [vue(), brandBoot(), icons, versionedBundle(), legalCommentsAtEnd()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)), '@brand': fileURLToPath(new URL('./brand', import.meta.url)) },
    dedupe: ['vue', 'vue-router', 'pinia', 'vue-i18n'],
  },
  build: {
    cssCodeSplit: false,
    // No automatic <link rel=modulepreload>: the on-demand chunks only import app.js, which is already running (as
    // app.js?v=…). The one preload index.html has is for app.js's own imports (versionedBundle above).
    modulePreload: false,
    // app.js is large by design (one bundle); keep the warning for something far bigger.
    chunkSizeWarningLimit: 5000,
    rolldownOptions: {
      output: {
        entryFileNames: 'assets/app.js',
        chunkFileNames: (chunk) =>
          chunk.name === 'editor' || chunk.name === 'charts' ? `assets/${chunk.name}-[hash]-${BUILD}.js` : chunk.facadeModuleId && ICON_FILE.test(chunk.facadeModuleId) ? `assets/icons/[name]-[hash]-${BUILD}.js` : `assets/[name]-[hash]-${BUILD}.js`,
        // Every module is in app, except the editor, the charts and the icons only data names. With groups, the
        // bundler (Rolldown, Vite 8) puts its own small runtime in a file of its own, rolldown-runtime-<hash>-<build>.js,
        // which app.js imports; index.html preloads it, so it loads beside app.js.
        codeSplitting: {
          groups: [
            {
              name(id: string) {
                if (EDITOR.test(id)) return 'editor'
                if (CHARTS.test(id)) return 'charts'
                if (ICON_FILE.test(id) && !icons.icons().staticFiles.has(id)) return null
                return 'app'
              },
            },
          ],
        },
        // legal comments are kept, then moved to the end of each file once each (build/legalComments.ts)
        comments: { legal: true },
        assetFileNames: (asset) => (asset.names?.some((n) => n.endsWith('.css')) ? 'assets/app.css' : 'assets/[name]-[hash][extname]'),
      },
    },
  },
  // in dev every icon comes from the one pre-bundled lucide-vue-next (build/lucideIcons.ts); only the build splits them.
  optimizeDeps: { include: ['lucide-vue-next'] },
  // The Design page reads ../kit.json at build time, when it is there.
  // What the API writes during an end-to-end run (tests/e2e/.run*: its databases, uploads, logs) is not the app's code: a
  // tsconfig.json or a page among it would reload the browser in the middle of a test.
  server: { port: 5173, fs: { allow: [HERE, ...KIT_JSON] }, watch: { ignored: ['**/tests/e2e/.run*/**'] } },
  test: {
    environment: 'jsdom',
    include: ['tests/unit/**/*.spec.ts', 'src/modules/*/tests/**/*.spec.ts'], // the shell's own, then each module's
    // four workers: as fast as one per core here (each worker loads its own jsdom and Vue), at a fifth of the memory
    maxWorkers: 4,
  },
} as import('vite').UserConfig)
