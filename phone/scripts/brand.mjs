// npm run brand: draws everything in the phone app that shows the product's mark, from the product's own brand/ folder:
// brand/mark.svg, brand/brand.json's accent (a preset or a #rrggbb) and brand/start.json. It writes into brand/ and the
// pictures only, never a platform file:
//   brand/brand.css              the default accent's tokens, and where the app grows in from as the curtain opens
//                                (brand/start.json's "opening": side, center, bottom or top); base.css imports it
//   brand/mark.ts                the <BrandMark> glyph
//   brand/splash.json            the start's curtain colors (config/mobile-splashscreen.php reads them)
//   public/icon.png              1024 × 1024, opaque: the mark on the accent, Android masks it into its own shape
//   public/splash.png            1280 × 1920: the phone's closed curtain (the tile and the mark on the curtain, light / dark),
//   public/splash-dark.png       what NativePHP shows if the start's animation is ever off
//   public/favicon.ico           the interface's tab in a browser
//   resources/animations/splash.lottie, splash-dark.lottie   the phone's start, one animation in three parts
//                                (entry, loop, exit) ending on that closed curtain (scripts/splash-lottie.mjs)
// It uses Playwright from the interface's packages (npm ci in ui/). The web app draws its own from its own brand/.
import { createRequire } from 'node:module'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import { dotLottie, hslToHex, markAnimation, splashAnimation } from './splash-lottie.mjs'

const PHONE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const ph = (...p) => path.join(PHONE, ...p)
const say = (file) => console.log(path.relative(PHONE, file))
const { chromium } = createRequire(ph('ui/package.json'))('@playwright/test')

// ---- the inputs: the mark, the name, the accent
const source = readFileSync(ph('brand/mark.svg'), 'utf8').trim()
if (!/^<svg[\s>]/.test(source) || !/viewBox="[^"]+"/.test(source)) throw new Error('brand/mark.svg must be one <svg> with a viewBox')
const name = JSON.parse(readFileSync(ph('ui/src/app/i18n/locales/en/shell.json'), 'utf8')).brand
const ACCENTS = ph('ui/src/components/app/accent-swatches')
const accentKey = JSON.parse(readFileSync(ph('brand/brand.json'), 'utf8')).accent
// the tokens come from accentCore.ts (plain TypeScript Node runs as it is), the derivation the API mirrors
const { deriveAccent, topShade } = await import(pathToFileURL(path.join(ACCENTS, 'accentCore.ts')).href)
const accent = deriveAccent(accentKey)
if (!accent) throw new Error(`brand/brand.json's accent "${accentKey}" is neither a preset nor a #rrggbb`)
const COLOR = `hsl(${accent.l})`

// ---- the default accent's tokens: what tokens.css paints before an organization's accent applies
const t = accent
const shade = { l: topShade(t.l, 'light'), d: topShade(t.d, 'dark') }
const TOKENS = `:root{ --primary:${t.l}; --primary-foreground:${t.lfg}; --ring:${t.l}; --curtain:${t.cl}; --curtain-fg:${t.clfg}; --top:${shade.l.top}; --top-light:${shade.l.light} }
@media (prefers-color-scheme: dark){ :root:not([data-theme="light"]){ --primary:${t.d}; --primary-foreground:${t.dfg}; --ring:${t.d}; --curtain:${t.cd}; --curtain-fg:${t.cdfg}; --top:${shade.d.top}; --top-light:${shade.d.light} } }
:root[data-theme="dark"]{ --primary:${t.d}; --primary-foreground:${t.dfg}; --ring:${t.d}; --curtain:${t.cd}; --curtain-fg:${t.cdfg}; --top:${shade.d.top}; --top-light:${shade.d.light} }`

// The mark as one element: a size, an ink and no background. `currentColor` is the ink.
const mark = (size, ink) => source.replace(/^<svg/, `<svg width="${size}" height="${size}" style="color:${ink}" aria-hidden="true"`)
const viewBox = /viewBox="([^"]+)"/.exec(source)[1]
const inner = source.replace(/^<svg[^>]*>/, '').replace(/<\/svg>$/, '')
const root = /^<svg([^>]*)>/.exec(source)[1].replace(/\s*viewBox="[^"]+"/, '').replace(/\s*xmlns="[^"]+"/, '')

// ---- the glyph the components draw
const glyph = `<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%" viewBox="${viewBox}"${root}>${inner}</svg>`
writeFileSync(ph('brand/mark.ts'), `// Written by npm run brand (scripts/brand.mjs) from brand/mark.svg: do not edit.\nexport const MARK_SVG = ${JSON.stringify(glyph)}\n`)
say(ph('brand/mark.ts'))

// ---- pictures
// The icon fills the canvas: Android's adaptive mask rounds it; NativePHP scales the foreground into the safe zone.
const icon = `<body style="margin:0;width:1024px;height:1024px;display:grid;place-items:center;background:${COLOR}">${mark(Math.round(1024 * 0.52), '#fff')}</body>`
// The phone's closed curtain as one still frame: the tile (the curtain's ink at 12%) and the mark, no ring and no words.
// Android fills the screen with the image and crops the sides, so its height is the phone's: 1920 px for a 20:9 phone,
// whose visible width is 864 px; SplashOpen's tile is 23.33% of the width (phone.css).
const TILE = Math.round(864 * (84 / 360))
const splash = ([bg, fg]) => `<body style="margin:0;width:1280px;height:1920px;display:grid;place-items:center;background:hsl(${bg})">
  <span style="display:grid;place-items:center;width:${TILE}px;height:${TILE}px;border-radius:${Math.round(TILE * (22 / 84))}px;background:hsl(${fg} / .12)">${mark(Math.round(TILE * (44 / 84)), `hsl(${fg})`)}</span></body>`
// the browser tab: the mark, white, on a rounded tile in the accent
const favicon = `<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="${COLOR}"/><svg x="10" y="10" width="44" height="44" viewBox="${viewBox}" style="color:#fff"${root}>${inner}</svg></svg>`

const browser = await chromium.launch()
const shoot = async (content, width, height, transparent = false) => {
  const page = await browser.newPage({ viewport: { width, height } })
  await page.setContent(content)
  await page.evaluate(() => document.fonts.ready)
  const png = await page.screenshot({ omitBackground: transparent })
  await page.close()
  return png
}
for (const [content, file] of [[icon, 'public/icon.png'], [splash([accent.cl, accent.clfg]), 'public/splash.png'], [splash([accent.cd, accent.cdfg]), 'public/splash-dark.png']]) {
  writeFileSync(ph(file), await shoot(content, file.endsWith('icon.png') ? 1024 : 1280, file.endsWith('icon.png') ? 1024 : 1920))
  say(ph(file))
}

// ---- the phone's start animation (light and dark), the mark drawn in the curtain's ink at four times its 44 units
const MARK_PX = 176
mkdirSync(ph('resources/animations'), { recursive: true }) // a product without the start animation has no folder yet
for (const [file, bg, fg] of [['splash.lottie', accent.cl, accent.clfg], ['splash-dark.lottie', accent.cd, accent.cdfg]]) {
  const markPng = (await shoot(`<body style="margin:0;width:${MARK_PX}px;height:${MARK_PX}px;display:grid;place-items:center;background:transparent">${mark(MARK_PX, `hsl(${fg})`)}</body>`, MARK_PX, MARK_PX, true)).toString('base64')
  // a line-icon mark plays its own parts; any other mark is the picture with a ring around it
  const own = markAnimation({ ink: fg, markSvg: source })
  writeFileSync(ph('resources/animations', file), dotLottie(own ?? splashAnimation({ ink: fg, markPng, markSize: MARK_PX })))
  console.log(`resources/animations/${file} (on ${hslToHex(bg)}; ${own ? 'the mark\'s own parts' : 'the mark with a ring'})`)
}

// ---- where the app grows in from as the curtain opens: the product's choice in brand/start.json
const OPENINGS = { side: '0% 50%', center: '50% 50%', bottom: '50% 100%', top: '50% 0%' }
const opening = existsSync(ph('brand/start.json')) ? JSON.parse(readFileSync(ph('brand/start.json'), 'utf8')).opening ?? 'side' : 'side'
if (!OPENINGS[opening]) throw new Error(`brand/start.json: "opening" is "${opening}"; it is one of ${Object.keys(OPENINGS).join(', ')}`)
writeFileSync(ph('brand/brand.css'), `/* Written by npm run brand (scripts/brand.mjs) from brand/brand.json's accent and brand/start.json: do not edit. The
   product's default accent, painted before an organization's accent applies (applyAccent overrides it), and where the
   app grows in from as the start's curtain opens. */
${TOKENS}
:root { --splash-open-at: ${OPENINGS[opening]}; }
`)
say(ph('brand/brand.css'))
console.log(`the curtain opens from the ${opening}`)
writeFileSync(ph('brand/splash.json'), JSON.stringify({ about: "Written by npm run brand (scripts/brand.mjs): the start's curtain colors (config/mobile-splashscreen.php reads them).", light: hslToHex(accent.cl), dark: hslToHex(accent.cd) }, null, 2) + '\n')
say(ph('brand/splash.json'))

// ---- the tab: one 64 px PNG inside an ICO container
const tab = await shoot(`<body style="margin:0">${favicon}</body>`, 64, 64)
const head = Buffer.alloc(22)
head.writeUInt16LE(0, 0); head.writeUInt16LE(1, 2); head.writeUInt16LE(1, 4)
head.writeUInt8(64, 6); head.writeUInt8(64, 7); head.writeUInt16LE(1, 10); head.writeUInt16LE(32, 12)
head.writeUInt32LE(tab.length, 14); head.writeUInt32LE(22, 18)
writeFileSync(ph('public/favicon.ico'), Buffer.concat([head, tab]))
say(ph('public/favicon.ico'))
await browser.close()
console.log(`${name}: ${accentKey} accent, mark from brand/mark.svg`)
