// a mark's stroked paths (brand/mark.svg) as Lottie shapes, so the start can animate the mark's own parts
// (scripts/splash-lottie.mjs). Path commands M L H V C A Z, absolute or relative; arcs become cubic curves.
const NUM = /-?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/gi
function tokens(d) {
  const out = []
  for (const m of d.matchAll(/([MmLlHhVvCcSsQqAaZz])([^MmLlHhVvCcSsQqAaZz]*)/g)) {
    const nums = m[2].match(NUM)?.map(Number) ?? []
    out.push([m[1], nums])
  }
  return out
}
function arcToCubics(x1, y1, rx, ry, phi, fa, fs, x2, y2) {
  // SVG F.6.5: endpoint to center, then ≤ 90° pieces
  const rad = (phi * Math.PI) / 180, cos = Math.cos(rad), sin = Math.sin(rad)
  const dx = (x1 - x2) / 2, dy = (y1 - y2) / 2
  const x1p = cos * dx + sin * dy, y1p = -sin * dx + cos * dy
  rx = Math.abs(rx); ry = Math.abs(ry)
  const lam = (x1p * x1p) / (rx * rx) + (y1p * y1p) / (ry * ry)
  if (lam > 1) { rx *= Math.sqrt(lam); ry *= Math.sqrt(lam) }
  const sign = fa === fs ? -1 : 1
  const num = rx * rx * ry * ry - rx * rx * y1p * y1p - ry * ry * x1p * x1p
  const co = sign * Math.sqrt(Math.max(0, num / (rx * rx * y1p * y1p + ry * ry * x1p * x1p)))
  const cxp = (co * rx * y1p) / ry, cyp = (-co * ry * x1p) / rx
  const cx = cos * cxp - sin * cyp + (x1 + x2) / 2, cy = sin * cxp + cos * cyp + (y1 + y2) / 2
  const ang = (ux, uy, vx, vy) => { const a = Math.atan2(ux * vy - uy * vx, ux * vx + uy * vy); return a }
  let t1 = ang(1, 0, (x1p - cxp) / rx, (y1p - cyp) / ry)
  let dt = ang((x1p - cxp) / rx, (y1p - cyp) / ry, (-x1p - cxp) / rx, (-y1p - cyp) / ry)
  if (!fs && dt > 0) dt -= 2 * Math.PI
  if (fs && dt < 0) dt += 2 * Math.PI
  const n = Math.ceil(Math.abs(dt) / (Math.PI / 2) - 1e-9) || 1
  const step = dt / n, k = (4 / 3) * Math.tan(step / 4)
  const pt = (t) => [cx + rx * Math.cos(t) * cos - ry * Math.sin(t) * sin, cy + rx * Math.cos(t) * sin + ry * Math.sin(t) * cos]
  const der = (t) => [-rx * Math.sin(t) * cos - ry * Math.cos(t) * sin, -rx * Math.sin(t) * sin + ry * Math.cos(t) * cos]
  const out = []
  for (let j = 0; j < n; j++) {
    const a = t1 + j * step, b = a + step
    const [px, py] = pt(a), [qx, qy] = pt(b), [dax, day] = der(a), [dbx, dby] = der(b)
    out.push([[px + k * dax, py + k * day], [qx - k * dbx, qy - k * dby], [qx, qy]])
  }
  return out
}
/** Subpaths as lists of segments: [start, c1, c2, end] (lines have c1 = start, c2 = end). */
export function pathToLottie(d, [tx, ty] = [0, 0]) {
  const subs = []
  let cur = null, x = 0, y = 0, sx = 0, sy = 0, closed = false
  const add = (c1, c2, e) => { cur.segs.push([c1, c2, e]); [x, y] = e }
  for (const [cmd, n] of tokens(d)) {
    const rel = cmd === cmd.toLowerCase() && cmd !== 'z' && cmd !== 'Z'
    const C = cmd.toUpperCase()
    if (C === 'M') {
      for (let k = 0; k < n.length; k += 2) {
        const nx = (rel ? x : 0) + n[k], ny = (rel ? y : 0) + n[k + 1]
        if (k === 0) { cur = { start: [nx, ny], segs: [], closed: false }; subs.push(cur); x = sx = nx; y = sy = ny }
        else add([x, y], [nx, ny], [nx, ny])
      }
    } else if (C === 'L') for (let k = 0; k < n.length; k += 2) { const e = [(rel ? x : 0) + n[k], (rel ? y : 0) + n[k + 1]]; add([x, y], e, e) }
    else if (C === 'H') for (const v of n) { const e = [(rel ? x : 0) + v, y]; add([x, y], e, e) }
    else if (C === 'V') for (const v of n) { const e = [x, (rel ? y : 0) + v]; add([x, y], e, e) }
    else if (C === 'C') for (let k = 0; k < n.length; k += 6) { const o = rel ? [x, y] : [0, 0]; add([o[0] + n[k], o[1] + n[k + 1]], [o[0] + n[k + 2], o[1] + n[k + 3]], [o[0] + n[k + 4], o[1] + n[k + 5]]) }
    else if (C === 'A') for (let k = 0; k < n.length; k += 7) { const ex = (rel ? x : 0) + n[k + 5], ey = (rel ? y : 0) + n[k + 6]; for (const [c1, c2, e] of arcToCubics(x, y, n[k], n[k + 1], n[k + 2], n[k + 3], n[k + 4], ex, ey)) add(c1, c2, e) }
    else if (C === 'Z') { if (Math.hypot(x - sx, y - sy) > 1e-6) add([x, y], [sx, sy], [sx, sy]); cur.closed = true; x = sx; y = sy }
    else throw new Error(`path command ${cmd} is not supported`)
  }
  return subs.map((s) => {
    const v = [s.start], i = [[0, 0]], o = []
    for (const [c1, c2, e] of s.segs) { const p = v[v.length - 1]; o.push([c1[0] - p[0], c1[1] - p[1]]); v.push(e); i.push([c2[0] - e[0], c2[1] - e[1]]) }
    o.push([0, 0])
    if (s.closed && v.length > 1) { const last = v.length - 1; if (Math.hypot(v[last][0] - v[0][0], v[last][1] - v[0][1]) < 1e-6) { i[0] = i[last]; v.pop(); i.pop(); o.pop() } }
    const T = (p) => [p[0] + tx, p[1] + ty]
    return { c: s.closed, v: v.map(T), i, o }
  })
}
/**
 * The mark's stroked paths: [{ d, width, translate }], or null when the mark is not a line icon this can animate (one
 * color, fill="none", only <path> elements, at most a translate on each).
 */
export function markPaths(svg) {
  const root = /<svg[^>]*>/.exec(svg)?.[0] ?? ''
  if (!/fill="none"/.test(root) || !/viewBox="/.test(root)) return null
  const elements = [...svg.matchAll(/<([a-zA-Z]+)\b/g)].map((m) => m[1]).filter((t) => t !== 'svg')
  if (elements.length < 2 || elements.some((t) => t !== 'path')) return null
  if ([...svg.matchAll(/transform="([^"]+)"/g)].some((m) => !/^translate\([-\d.]+[ ,]+[-\d.]+\)$/.test(m[1]))) return null
  return strokedPaths(svg, root)
}

function strokedPaths(svg, root) {
  const w0 = Number(/stroke-width="([\d.]+)"/.exec(root)?.[1] ?? 2)
  const vb = /viewBox="([\d.\s-]+)"/.exec(root)[1].split(/\s+/).map(Number)
  const paths = [...svg.matchAll(/<path\b([^>]*)\/?>/g)].map(([, a]) => ({
    d: /\sd="([^"]+)"/.exec(a)[1],
    width: Number(/stroke-width="([\d.]+)"/.exec(a)?.[1] ?? w0),
    translate: (/transform="translate\(([-\d.]+)[ ,]+([-\d.]+)\)"/.exec(a) ?? [0, 0, 0]).slice(1).map(Number),
  }))
  return { viewBox: vb, paths }
}
