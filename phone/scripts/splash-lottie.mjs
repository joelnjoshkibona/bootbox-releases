// the phone's start as one Lottie animation in three named parts (markers entry, loop, exit), drawn from the
// product's mark and the default accent's curtain pair. npm run brand (scripts/brand.mjs) writes it as a dotLottie file
// (phone/resources/animations/splash.lottie, splash-dark.lottie); the splash plugin (phone/packages/splashscreen) plays
// entry once, loop while the app is not ready, then exit.
//
// A line-icon mark is drawn from its own paths (markAnimation, owner 2026-11-22): its first path (Bootbox's hexagon) draws
// itself and, while loading, rests dim with a light running round it; the rest (the power button) is faint until the
// app is ready, then is pressed, turns the full ink and springs back, and the animation ends there. Any other mark is a
// picture with a turning ring around it (splashAnimation).
//
// The scene is 360 × 360, drawn at the screen's width: one unit is one CSS pixel on a 360-wide phone. Its last frame is
// the phone's closed curtain as SplashOpen draws it (phone.css .splash-tile): a 84-unit tile, radius 22, the curtain's ink at
// 12%, and the 44-unit mark, centered, so the native start hands over to the web view's opening without a jump.
import { deflateRawSync } from 'node:zlib'
import { markPaths, pathToLottie } from './svgpath.mjs'

export const FPS = 60
export const PARTS = { entry: [0, 30], loop: [30, 90], exit: [90, 114] } // 0.5 s, 1 s, 0.4 s
const END = PARTS.exit[1]
const C = 180 // the center
const TILE = 84
const MARK = 44
const RING = 124 // a ring around the tile, as the web's boot curtain has

/** `217 91% 64%` (a curtain token) → [r, g, b] in 0..1. */
export function hslToRgb(hsl) {
  const m = /^(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)%\s+(\d+(?:\.\d+)?)%$/.exec(String(hsl).trim())
  if (!m) throw new Error(`not an "h s% l%" color: ${hsl}`)
  const [h, s, l] = [Number(m[1]) / 360, Number(m[2]) / 100, Number(m[3]) / 100]
  if (s === 0) return [l, l, l]
  const q = l < 0.5 ? l * (1 + s) : l + s - l * s
  const p = 2 * l - q
  const f = (t) => {
    t = (t + 1) % 1
    return t < 1 / 6 ? p + (q - p) * 6 * t : t < 1 / 2 ? q : t < 2 / 3 ? p + (q - p) * (2 / 3 - t) * 6 : p
  }
  return [f(h + 1 / 3), f(h), f(h - 1 / 3)]
}

/** `217 91% 64%` → `#5B9CF5`. */
export const hslToHex = (hsl) => '#' + hslToRgb(hsl).map((v) => Math.round(v * 255).toString(16).padStart(2, '0')).join('').toUpperCase()

const still = (k) => ({ a: 0, k })
const OUT = { o: { x: [0.2], y: [0.8] }, i: { x: [0.2], y: [1] } } // ease-out (the standard curve, for what arrives)
const IN = { o: { x: [0.4], y: [0] }, i: { x: [1], y: [1] } } // ease-in (the exit curve, for what leaves)
const LINEAR = { o: { x: [0], y: [0] }, i: { x: [1], y: [1] } }
/** Keyframes: [[frame, value, easing to the next]] (the last has no easing). */
const moving = (frames) => ({
  a: 1,
  k: frames.map(([t, s, ease], i) => ({ t, s: Array.isArray(s) ? s : [s], ...(i < frames.length - 1 ? ease ?? OUT : {}) })),
})
const transform = ({ o = still(100), s = still([100, 100, 100]) } = {}) => ({ o, r: still(0), p: still([C, C, 0]), a: still([0, 0, 0]), s })
const shapeLayer = (ind, nm, ks, shapes) => ({ ddd: 0, ind, ty: 4, nm, sr: 1, ks, ao: 0, shapes, ip: 0, op: END, st: 0, bm: 0 })
const group = (items) => ({ ty: 'gr', it: [...items, { ty: 'tr', p: still([0, 0]), a: still([0, 0]), s: still([100, 100]), r: still(0), o: still(100) }] })

export const MARK_PARTS = { entry: [0, 36], loop: [36, 96], exit: [96, 114] } // 0.6 s, 1 s, 0.3 s (the press and its spring: the app follows at once)

/**
 * A line-icon mark's own animation, or null when the mark cannot be drawn from its paths (markPaths). `markSvg` is
 * brand/mark.svg; `ink` the curtain's ink.
 */
export function markAnimation({ ink, markSvg }) {
  const parsed = markPaths(markSvg)
  if (!parsed) return null
  const end = MARK_PARTS.exit[1]
  const [, , vw, vh] = parsed.viewBox
  const unit = MARK / Math.max(vw, vh)
  const color = still([...hslToRgb(ink), 1])
  const [frame, ...inner] = parsed.paths.map((p) => ({ shapes: pathToLottie(p.d, p.translate).map((ks) => ({ ty: 'sh', ks: still(ks) })), width: p.width }))
  const layer = (ind, nm, shapes, o = still(100)) => ({ ddd: 0, ind, ty: 4, nm, sr: 1, ks: { o, r: still(0), p: still([0, 0, 0]), a: still([0, 0, 0]), s: still([100, 100, 100]) }, ao: 0, shapes, ip: 0, op: end, st: 0, bm: 0 })
  const tr = (p, a, s) => ({ ty: 'tr', p: still(p), a: still(a), s, r: still(0), o: still(100) })
  const stroke = (w, o) => ({ ty: 'st', c: color, o, w: still(w), lc: 2, lj: 2, ml: 4 })
  const scaled = (pct) => [unit * pct, unit * pct]
  // the mark's own place: its viewBox centered on the scene at 44 units (strokes scale with it, as the web's mark)
  const place = (s = still(scaled(100))) => tr([C, C], [parsed.viewBox[0] + vw / 2, parsed.viewBox[1] + vh / 2], s)
  // the tile, as the closed curtain draws it; it glows as the button is pressed
  const tile = layer(4, 'tile', [{ ty: 'gr', it: [
    { ty: 'rc', d: 1, s: still([TILE, TILE]), p: still([0, 0]), r: still(22) },
    { ty: 'fl', c: color, o: moving([[0, 12], [96, 12, IN], [101, 24], [112, 12]]), r: 1 },
    tr([C, C], [0, 0], moving([[0, [0, 0]], [20, [106, 106]], [30, [100, 100]], [96, [100, 100], IN], [100, [95, 95]], [107, [101, 101]], [112, [100, 100]]])),
  ] }])
  // entry: the frame draws itself; loop: dim, with a light running round it; exit: whole, in the full ink
  const drawn = layer(3, 'frame', [{ ty: 'gr', it: [
    ...frame.shapes,
    { ty: 'tm', s: still(0), e: moving([[6, 0], [32, 100]]), o: still(0), m: 1 },
    stroke(frame.width, moving([[0, 100], [36, 100], [44, 30], [96, 30, IN], [102, 100]])),
    place(),
  ] }])
  const light = layer(2, 'light', [{ ty: 'gr', it: [
    ...frame.shapes,
    { ty: 'tm', s: still(0), e: still(26), o: moving([[MARK_PARTS.loop[0], 0, LINEAR], [MARK_PARTS.loop[1], 360]]), m: 1 },
    stroke(frame.width, moving([[0, 0], [36, 0], [42, 100], [96, 100, IN], [100, 0]])),
    place(),
  ] }])
  // the button: faint until the app is ready; then pressed (down), lit (the full ink) and springing back
  const press = moving([[12, scaled(80)], [30, scaled(100)], [96, scaled(100), IN], [100, scaled(80)], [107, scaled(106)], [112, scaled(100)]])
  const lit = moving([[0, 0], [12, 0], [28, 35], [98, 35], [102, 100]])
  const button = layer(1, 'button', [{ ty: 'gr', it: [...inner.flatMap((b) => [...b.shapes, stroke(b.width, lit)]), place(press)] }])
  return {
    v: '5.7.4', fr: FPS, ip: 0, op: end, w: 360, h: 360, nm: 'splash', ddd: 0, assets: [],
    layers: [button, light, drawn, tile],
    markers: Object.entries(MARK_PARTS).map(([cm, [from, to]]) => ({ tm: from, cm, dr: to - from })),
  }
}

/**
 * The animation as Lottie JSON. `ink` is the curtain's ink (`--curtain-fg`), `markPng` the mark drawn in that ink on a
 * transparent square (any size; base64 PNG, drawn at 44 units).
 */
export function splashAnimation({ ink, markPng, markSize }) {
  const [r, g, b] = hslToRgb(ink)
  const color = still([r, g, b, 1])
  const tile = shapeLayer(
    3,
    'tile',
    transform({
      o: moving([[0, 0], [10, 100]]),
      s: moving([[0, [0, 0, 100]], [18, [106, 106, 100]], [26, [100, 100, 100]]]),
    }),
    [group([{ ty: 'rc', d: 1, s: still([TILE, TILE]), p: still([0, 0]), r: still(22) }, { ty: 'fl', c: color, o: still(12), r: 1 }])],
  )
  const ringOpacity = moving([[0, 0], [14, 0], [30, 100], [PARTS.exit[0], 100, IN], [108, 0]])
  const ringScale = moving([[0, [100, 100, 100]], [PARTS.exit[0], [100, 100, 100], IN], [108, [(TILE / RING) * 100, (TILE / RING) * 100, 100]]])
  const circle = { ty: 'el', d: 1, s: still([RING, RING]), p: still([0, 0]) }
  const stroke = (opacity) => ({ ty: 'st', c: color, o: still(opacity), w: still(3), lc: 2, lj: 2, ml: 4 })
  const track = shapeLayer(2, 'ring track', transform({ o: ringOpacity, s: ringScale }), [group([circle, stroke(18)])])
  // the arc turns at one speed through entry and loop (6° a frame): it is at 0° when loop starts and 360° when it ends,
  // so loop repeats without a seam
  const arc = shapeLayer(1, 'ring', transform({ o: ringOpacity, s: ringScale }), [
    group([
      circle,
      { ty: 'tm', s: still(0), e: still(28), o: moving([[0, -180, LINEAR], [PARTS.loop[1], 360, LINEAR], [END, 504]]), m: 1 },
      stroke(100),
    ]),
  ])
  const mark = {
    ddd: 0, ind: 0, ty: 2, nm: 'mark', refId: 'mark', sr: 1, ao: 0, ip: 0, op: END, st: 0, bm: 0,
    ks: { o: moving([[0, 0], [8, 0], [24, 100]]), r: still(0), p: still([C, C, 0]), a: still([markSize / 2, markSize / 2, 0]), s: moving([[8, [(MARK / markSize) * 80, (MARK / markSize) * 80, 100]], [26, [(MARK / markSize) * 100, (MARK / markSize) * 100, 100]]]) },
  }
  return {
    v: '5.7.4', fr: FPS, ip: 0, op: END, w: 360, h: 360, nm: 'splash', ddd: 0,
    assets: [{ id: 'mark', w: markSize, h: markSize, u: '', p: `data:image/png;base64,${markPng}`, e: 1 }],
    layers: [mark, arc, track, tile],
    markers: Object.entries(PARTS).map(([cm, [from, to]]) => ({ tm: from, cm, dr: to - from })),
  }
}

// ---- dotLottie v1: a zip of manifest.json and animations/main.json (iOS's lottie-spm reads v1 only)
const CRC = Array.from({ length: 256 }, (_, n) => {
  let c = n
  for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1
  return c >>> 0
})
const crc32 = (buf) => {
  let c = 0xffffffff
  for (const byte of buf) c = CRC[(c ^ byte) & 0xff] ^ (c >>> 8)
  return (c ^ 0xffffffff) >>> 0
}

/** The animation as a .lottie file (a zip, deflated). */
export function dotLottie(animation) {
  const files = [
    ['manifest.json', JSON.stringify({ version: '1.0', generator: 'Bootbox brand step (npm run brand)', author: '', animations: [{ id: 'main', speed: 1, loop: false, autoplay: true, direction: 1 }] })],
    ['animations/main.json', JSON.stringify(animation)],
  ]
  const parts = []
  const central = []
  let offset = 0
  for (const [name, text] of files) {
    const data = Buffer.from(text)
    const packed = deflateRawSync(data)
    const nameBuf = Buffer.from(name)
    const crc = crc32(data)
    const local = Buffer.alloc(30)
    local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(20, 4); local.writeUInt16LE(0, 6); local.writeUInt16LE(8, 8)
    local.writeUInt16LE(0, 10); local.writeUInt16LE(0x21, 12); local.writeUInt32LE(crc, 14)
    local.writeUInt32LE(packed.length, 18); local.writeUInt32LE(data.length, 22); local.writeUInt16LE(nameBuf.length, 26); local.writeUInt16LE(0, 28)
    const head = Buffer.alloc(46)
    head.writeUInt32LE(0x02014b50, 0); head.writeUInt16LE(20, 4); head.writeUInt16LE(20, 6); head.writeUInt16LE(0, 8); head.writeUInt16LE(8, 10)
    head.writeUInt16LE(0, 12); head.writeUInt16LE(0x21, 14); head.writeUInt32LE(crc, 16); head.writeUInt32LE(packed.length, 20)
    head.writeUInt32LE(data.length, 24); head.writeUInt16LE(nameBuf.length, 28); head.writeUInt32LE(offset, 42)
    parts.push(local, nameBuf, packed)
    central.push(head, nameBuf)
    offset += 30 + nameBuf.length + packed.length
  }
  const dir = Buffer.concat(central)
  const end = Buffer.alloc(22)
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(files.length, 8); end.writeUInt16LE(files.length, 10)
  end.writeUInt32LE(dir.length, 12); end.writeUInt32LE(offset, 16)
  return Buffer.concat([...parts, dir, end])
}
