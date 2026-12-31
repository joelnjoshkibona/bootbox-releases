// npm run brand: draws everything in the web app that shows the product's mark, from the product's own brand/ folder:
// brand/mark.svg and brand/brand.json's accent (a preset or a #rrggbb). It writes into brand/ only, and the favicon:
//   brand/brand.css      the default accent's tokens (base.css imports it after tokens.css)
//   brand/boot.json      the boot curtain's colors and loader (ring and mark, or the product's), which the build puts into
//                        index.html (vite.config.ts, brandBoot)
//   brand/mark.ts        the <BrandMark> glyph
//   brand/loader.ts      the product's own curtain loader, from brand/loader-page.svg and brand/loader-boot.svg when they
//                        exist (ring and mark when they do not)
//   public/favicon.svg   the browser tab
// No platform file is written, so a product takes Bootbox's later changes to them as they are. With the API beside the
// web app (../api, which serves this build), also its favicon (public/favicon.svg and .ico), and the API's brand/brand.json
// must name the same accent. The phone app draws its own from its own brand/ (npm run brand there).
import { createRequire } from 'node:module'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'

const WEB = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const w = (...p) => path.join(WEB, ...p)
const API = existsSync(w('../api/artisan')) ? w('../api') : null
const say = (file) => console.log(path.relative(WEB, file))

// ---- the inputs: the mark, the name, the accent
const source = readFileSync(w('brand/mark.svg'), 'utf8').trim()
if (!/^<svg[\s>]/.test(source) || !/viewBox="[^"]+"/.test(source)) throw new Error('brand/mark.svg must be one <svg> with a viewBox')
const name = JSON.parse(readFileSync(w('src/app/i18n/locales/en/shell.json'), 'utf8')).brand
const { accent: accentKey, mark_scale: markScale = 1 } = JSON.parse(readFileSync(w('brand/brand.json'), 'utf8'))
if (!(markScale >= 1 && markScale <= 1.5)) throw new Error(`brand/brand.json's mark_scale is ${markScale}: 1 to 1.5`)
if (API && existsSync(path.join(API, 'brand/brand.json'))) {
  const apiKey = JSON.parse(readFileSync(path.join(API, 'brand/brand.json'), 'utf8')).accent
  if (apiKey !== accentKey) throw new Error(`The default accent differs: "${accentKey}" in web/brand/brand.json, "${apiKey}" in api/brand/brand.json`)
}
// the tokens come from accentCore.ts (plain TypeScript Node runs as it is), the derivation the API mirrors
const { deriveAccent } = await import(pathToFileURL(w('src/components/app/accent-swatches/accentCore.ts')).href)
const accent = deriveAccent(accentKey)
if (!accent) throw new Error(`brand/brand.json's accent "${accentKey}" is neither a preset nor a #rrggbb`)
const COLOR = `hsl(${accent.l})`

// ---- the default accent's tokens: what tokens.css paints before an organization's accent applies, and the boot curtain
const t = accent
const TOKENS = `/* Written by npm run brand (scripts/brand.mjs) from brand/brand.json's accent: do not edit. The product's default
   accent, painted before an organization's accent applies (applyAccent overrides it). */
:root{ --primary:${t.l}; --primary-foreground:${t.lfg}; --ring:${t.l}; --curtain:${t.cl}; --curtain-fg:${t.clfg} }
@media (prefers-color-scheme: dark){ :root:not([data-theme="light"]){ --primary:${t.d}; --primary-foreground:${t.dfg}; --ring:${t.d}; --curtain:${t.cd}; --curtain-fg:${t.cdfg} } }
:root[data-theme="dark"]{ --primary:${t.d}; --primary-foreground:${t.dfg}; --ring:${t.d}; --curtain:${t.cd}; --curtain-fg:${t.cdfg} }
`
writeFileSync(w('brand/brand.css'), TOKENS)
const BOOT_STYLE = `#boot-curtain { --curtain: ${t.cl}; --curtain-fg: ${t.clfg} }
@media (prefers-color-scheme: dark) { :root:not([data-theme='light']) #boot-curtain { --curtain: ${t.cd}; --curtain-fg: ${t.cdfg} } }
:root[data-theme='dark'] #boot-curtain { --curtain: ${t.cd}; --curtain-fg: ${t.cdfg} }`

// The mark as one element: a size, an ink and no background. `currentColor` is the ink.
const mark = (size, ink) => source.replace(/^<svg/, `<svg width="${size}" height="${size}" style="color:${ink}" aria-hidden="true"`)
const viewBox = /viewBox="([^"]+)"/.exec(source)[1]
const inner = source.replace(/^<svg[^>]*>/, '').replace(/<\/svg>$/, '')
const root = /^<svg([^>]*)>/.exec(source)[1].replace(/\s*viewBox="[^"]+"/, '').replace(/\s*xmlns="[^"]+"/, '')

// ---- the glyph the components draw
const glyph = `<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%" viewBox="${viewBox}"${root}>${inner}</svg>`
writeFileSync(w('brand/mark.ts'), `// Written by npm run brand (scripts/brand.mjs) from brand/mark.svg: do not edit.\nexport const MARK_SVG = ${JSON.stringify(glyph)}\n`)

// ---- the favicon: the mark, white, on a rounded tile in the accent
const favicon = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="${COLOR}"/><svg x="10" y="10" width="44" height="44" viewBox="${viewBox}" style="color:#fff"${root}>${inner}</svg></svg>\n`
writeFileSync(w('public/favicon.svg'), favicon)

// ---- the boot curtain's logo (20 px, the curtain's ink)
const RING = `<div class="ring">
          <span class="spin"></span>
          <span class="logo"><!--brand:mark-->${mark(Math.round(20 * markScale), 'currentColor')}<!--/brand:mark--></span>
        </div>`

// ---- the product's own curtain loader (optional brand/loader-page.svg, brand/loader-boot.svg). One color: the
// curtain's ink (currentColor) and its opacities, cut-outs in var(--cut); motion as CSS inside the SVG; no script.
const optional = (file) => {
  if (!existsSync(w('brand', file))) return null
  const svg = readFileSync(w('brand', file), 'utf8').trim().replace(/\s*\n\s*/g, ' ')
  if (!/^<svg[\s>]/.test(svg) || !/viewBox="/.test(svg)) throw new Error(`brand/${file}: one <svg> with a viewBox`)
  if (/<script|<image|<foreignObject|\son[a-z]+=|href="http/i.test(svg)) throw new Error(`brand/${file}: no script, images or links`)
  if (/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i.test(svg.replace(/hsl\(var\([^)]*\)[^)]*\)/g, ''))) throw new Error(`brand/${file}: draw in currentColor and var(--cut) only`)
  return svg
}
// the sign-in's own drawings: the app reads them as they are (src/components/app/brand/drawings.ts), checked here
for (const file of ['wide-logo.svg', 'line-foot.svg', 'line-fill.svg']) optional(file)
const LOADER = { page: optional('loader-page.svg'), boot: optional('loader-boot.svg') }
writeFileSync(
  w('brand/loader.ts'),
  `// Written by npm run brand (scripts/brand.mjs) from brand/loader-page.svg and brand/loader-boot.svg: do not edit.\nexport const LOADER: { page: string | null; boot: string | null } = { page: ${JSON.stringify(LOADER.page)}, boot: ${JSON.stringify(LOADER.boot)} }\n`,
)
const bootLoader = LOADER.boot ?? LOADER.page
const sized = (svg, own, width) => svg.replace(/^<svg/, own ? `<svg width="${width}" aria-hidden="true"` : `<svg width="${width}" height="${width}" aria-hidden="true"`)
const bootBlock = bootLoader ? `<div class="p-loader">${sized(bootLoader, !!LOADER.boot, LOADER.boot ? 150 : 56)}</div>` : RING
const boot = { about: "Written by npm run brand (scripts/brand.mjs): the boot curtain's colors and loader, put into index.html by the build (vite.config.ts).", style: BOOT_STYLE, loader: bootBlock }
writeFileSync(w('brand/boot.json'), JSON.stringify(boot, null, 2) + '\n')
for (const f of ['brand/brand.css', 'brand/boot.json', 'brand/mark.ts', 'brand/loader.ts', 'public/favicon.svg']) say(w(f))

// ---- the API's favicon, when the API serves this build: the same tile, and favicon.ico, one 64 px PNG in an ICO container
// (what every browser and the platform's /favicon.ico request wants)
if (API) {
  writeFileSync(path.join(API, 'public/favicon.svg'), favicon)
  const { chromium } = createRequire(w('package.json'))('@playwright/test')
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 64, height: 64 } })
  await page.setContent(`<body style="margin:0">${favicon.replace('<svg ', '<svg width="64" height="64" ')}</body>`)
  const tab = await page.screenshot()
  await browser.close()
  const head = Buffer.alloc(22)
  head.writeUInt16LE(0, 0); head.writeUInt16LE(1, 2); head.writeUInt16LE(1, 4)
  head.writeUInt8(64, 6); head.writeUInt8(64, 7); head.writeUInt16LE(1, 10); head.writeUInt16LE(32, 12)
  head.writeUInt32LE(tab.length, 14); head.writeUInt32LE(22, 18)
  writeFileSync(path.join(API, 'public/favicon.ico'), Buffer.concat([head, tab]))
  say(path.join(API, 'public/favicon.svg'))
  say(path.join(API, 'public/favicon.ico'))
}
console.log(`${name}: ${accentKey} accent, mark from brand/mark.svg`)
