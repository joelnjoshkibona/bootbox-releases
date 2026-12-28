import type { ListColumn } from '@/components/app/list-card/types'

/*
 * Priority columns, the layout maths of ListRows (prototype parts_listcard.js ListRows, reference
 * docs/platform/p40-priority-columns.html). Pure functions so they are tested without a browser.
 */
export const LR_GAP = 16
export const LR_PADX = 32
/** The "⋮" that holds a tight row's actions when they cannot sit level with the title (a 32px tap target). */
export const LR_MENU = 32
/** A card narrower than this is a phone's: every list with a hero has the same row there, the number under the title. */
export const LR_PHONE = 480
/** Width a folded status with no hero keeps beside the title until its widest pill is measured. */
const TIGHT_SIDE = 110
/** Beside the meta line, a hero up to this wide stays on one line. */
const HERO_SIDE = 150
/** A column grows to its longest text (or header), up to this, when the identity has width to spare. */
export const LR_WIDEST = 300
/** Cell text and heroes are 14px, measured with the 12px meta measure. */
const CELL = (14 / 12) * 1.06
/** A title is drawn at 16px; a mono one at 13px, whose letters are wider than the measure's, so it counts as 14. */
const titleScale = (c: ListColumn) => ((c.mono ? 14 : 16) / 12) * 1.04
/** On a tight row the actions sit level with the title only while the identity keeps this much (icon tile + a readable name). */
const ACT_TOP_MIN_ID = 140
/** Below this much beside a folded status, the row puts it under the title. */
export const STACK_MIN_ID = 170

const declaredMin = (c: ListColumn) => c.min || (c.identity ? 200 : 100)
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v))

export interface FoldLayout<T = unknown> {
  /** Columns that keep their own grid cell, in declaration order. */
  liveCols: ListColumn<T>[]
  /** the columns that get a grid cell (liveCols, less the hero when the rows stack). */
  gridCols: ListColumn<T>[]
  /** every row puts its status and hero under the title; no right-hand column. */
  stack: boolean
  /** Folded columns, lowest priority number first. */
  folded: ListColumn<T>[]
  /** The identity's own minimum and the hero cannot both be met: the title may wrap, actions sit at its right. */
  tight: boolean
  /** Row actions keep their own grid column (not tight). */
  actCol: boolean
  /** tight rows put their actions level with the title, at the right, while the identity keeps 140px. */
  actTop: boolean
  /** Otherwise: behind a "⋮" at the right. */
  actBelow: boolean
  hero?: ListColumn<T>
  /**
   * On a tight card the hero sits under the title at the right edge: beside the status, or (`share`) beside the meta line
   * when the list has none, where it takes `width`. `reach`: how far the lines under the title go beyond the title's own
   * cell, under the actions, so the numbers line up at the card's edge.
   */
  under: { on: boolean; share: boolean; width: number; reach: number }
  /** A folded status column: a badge above the hero, or in its own right column. */
  statusF?: ListColumn<T>
  /** Folded badge columns: on the title line. */
  badgeF: ListColumn<T>[]
  /** Folded meta columns: on the meta line, then the "+N more" strip. */
  metaF: ListColumn<T>[]
  /** grid-template-columns for the header and every row. */
  tpl: string
  /** Extra width (px) each column gets beyond its `min`, from what the identity can spare. */
  grow: Record<string, number>
  /** Width (px) the meta line may fill: two lines of the identity cell, less the "+N more" chip. */
  cap: number
}

export interface FoldOptions<T> {
  actions?: boolean
  actionsWidth?: number
  /** the rows on the page, so the widest title is measured against the widest status / hero. */
  rows?: T[]
  /** A row icon tile takes 52px of the identity. */
  icon?: boolean
  /** Text width at 12px (the meta measure); cells and heroes are 14px, titles 16px. */
  measure?: (text: string) => number
}

/**
 * Folds columns for a card `w` px wide: the highest priority number goes first until everything fits. Nothing is cut:
 * measured once per page of rows (the first 60), the identity keeps the smaller of half of the card and its longest
 * name, and what it can spare goes to the columns whose longest text or header is wider than their `min`, up to
 * LR_WIDEST each, in proportion when there is not enough for all. Every column has a fixed width, so every row lines up
 * with the header.
 */
export function foldColumns<T>(w: number, cols: ListColumn<T>[], o: FoldOptions<T> = {}): FoldLayout<T> {
  const live = new Set(cols.map((c) => c.key))
  const idc = cols.find((c) => c.identity) ?? cols[0]
  const m = o.measure
  const rows = m ? (o.rows ?? []).slice(0, 60) : []
  const widest = (c: ListColumn<T>, scale: number, extra: number) => Math.ceil(Math.max(0, ...rows.map((r) => m!(str(c.text(r))) * scale)) + extra)
  // a number is never broken over two lines, where it reads as another amount: a hero or a right-aligned column is at least
  // its longest unbroken text on the page (a currency before it may wrap at its space), and that counts when columns fold
  const unbroken = (c: ListColumn<T>) => (c.hero || c.right ? Math.min(LR_WIDEST, Math.ceil(Math.max(0, ...rows.flatMap((r) => str(c.text(r)).split(/\s+/).map((t) => m!(t) * CELL))) + 4)) : 0)
  const mins = new Map(cols.map((c) => [c, Math.max(declaredMin(c), c.identity ? 0 : unbroken(c))]))
  const minOf = (c: ListColumn<T>) => mins.get(c)!
  // the identity keeps up to half of the card, or only its longest name (or its header) with the icon tile and a tree's
  // indent when that is less: its `min` still decides folding, but what it can give away is measured
  const named = rows.length ? Math.ceil(Math.max(m!(idc.label) + 20, ...rows.map((r) => m!(str(idc.text(r))) * titleScale(idc) + (idc.indent ? idc.indent(r) : 0))) + 8 + (o.icon ? 52 : 0)) : Infinity
  const floor = Math.min(Math.round(w * 0.5), named)
  const actW = o.actions ? (o.actionsWidth ?? 40) + LR_GAP : 0
  // a status that has folded with no hero beside it takes a right-hand column of its own, the widest pill on the page:
  // it counts too, or the row grows wider than the card and its last action spills over the edge (2026-11-25 review)
  const statusCol = cols.find((c) => c.status)
  const heroCol = cols.find((c) => c.hero)
  const statusW = (c: ListColumn<T>) => (rows.length ? Math.max(48, widest(c, 1, 30)) : TIGHT_SIDE)
  const statusRight = () => (statusCol && !live.has(statusCol.key) && !(heroCol && live.has(heroCol.key)) ? statusW(statusCol) + LR_GAP : 0)
  const need = () => LR_PADX + actW + statusRight() + cols.filter((c) => live.has(c.key)).reduce((s, c) => s + (c.identity ? Math.max(minOf(c), floor) : minOf(c)), 0) + (live.size - 1) * LR_GAP
  // on a phone every list with a hero looks the same, whether or not its titles would fit beside the number
  const phoneHero = w < LR_PHONE && !!heroCol
  while (need() > w || phoneHero) {
    const cand = cols.filter((c) => live.has(c.key) && !c.identity && !c.hero && c !== idc).sort((a, b) => b.priority - a.priority)[0]
    if (!cand) break
    live.delete(cand.key)
  }
  const liveCols = cols.filter((c) => live.has(c.key))
  const folded = cols.filter((c) => !live.has(c.key)).sort((a, b) => a.priority - b.priority)
  const others = liveCols.filter((c) => c !== idc).reduce((s, c) => s + minOf(c), 0) + (liveCols.length - 1) * LR_GAP + LR_PADX + actW + statusRight()
  const tight = phoneHero || w - others < minOf(idc)
  const actCol = !!o.actions && !tight
  const hero = liveCols.find((c) => c.hero)
  const statusF = folded.find((c) => c.status)
  const actionsW = o.actionsWidth ?? 40
  const idTop = w - LR_PADX - actionsW - LR_GAP - (statusF && !hero ? LR_GAP + TIGHT_SIDE : 0) // identity width if the actions sat level with the title
  let actTop = !!o.actions && tight && idTop >= ACT_TOP_MIN_ID
  let actBelow = !!o.actions && tight && !actTop
  // what the identity can spare goes to the columns whose longest text (or header) is wider than their min, each up to
  // LR_WIDEST, in proportion when there is not enough for all; what still does not fit wraps, never cut
  const grow: Record<string, number> = {}
  if (!tight && rows.length) {
    const wants = liveCols.filter((c) => c !== idc).map((c) => ({ c, more: Math.max(0, Math.min(LR_WIDEST, Math.max(widest(c, CELL, c.status || c.fold === 'badge' ? 30 : 4), m!(c.label) + 20)) - minOf(c)) }))
    const all = wants.reduce((s, x) => s + x.more, 0)
    const spare = Math.max(0, w - others - floor)
    for (const x of wants) grow[x.c.key] = all ? Math.floor(x.more * Math.min(1, spare / all)) : 0
  }
  const grown = Object.values(grow).reduce((s, x) => s + x, 0)
  const idMin = Math.max(0, Math.min(Math.max(minOf(idc), floor), w - others - grown))
  // Every column has a fixed width: each row is its own grid, so a max-content column would size to each row's own
  // text and the cells would drift from the header and from each other (2026-11-25 review). A folded status takes
  // the widest pill on the page, measured once.
  const tpl = liveCols.map((c) => (c === idc ? (tight ? 'minmax(0,1fr)' : `minmax(${Math.round(idMin)}px,1fr)`) : `${minOf(c) + (grow[c.key] ?? 0)}px`))
  if (statusF && !hero) tpl.push(`${statusW(statusF)}px`)
  if (actCol) tpl.push(`${actionsW}px`) // fixed: rows with and without actions line up (each row is its own grid)
  if (actTop || actBelow) tpl.push(`${actTop ? actionsW : LR_MENU}px`)
  // what a tight row's actions (or their "⋮") take beside the title
  const beside = () => (actTop ? actionsW + LR_GAP : actBelow ? LR_MENU + LR_GAP : 0)
  // the meta line's cap: two lines of the identity cell as it is, less what it gave away
  let identW = tight ? w - LR_PADX - beside() - (statusF ? LR_GAP + TIGHT_SIDE : 0) : w - others - grown
  // the hero leaves the right for the lines under the title, so the name keeps the width and the numbers line up
  const under = { on: tight && !!hero, share: tight && !!hero && !statusF, width: 0, reach: 0 }
  // so does a folded status with no hero, when the title keeps too little beside it, when the actions then fit level with
  // the title, or when the longest title does not fit beside the widest pill
  const actFits = !!o.actions && w - LR_PADX - actionsW - LR_GAP >= ACT_TOP_MIN_ID
  let stack = under.on || (tight && !!statusF && (identW < STACK_MIN_ID || (actBelow && actFits)))
  if (tight && !stack && statusF && rows.length) stack = w - LR_PADX - beside() - LR_GAP - widest(statusF, 1, 30) - (o.icon ? 52 : 0) < widest(idc, titleScale(idc), 0)
  let gridCols = liveCols
  let tplOut = tpl
  if (stack) {
    if (actFits) {
      actTop = true
      actBelow = false
    }
    gridCols = liveCols.filter((c) => !c.hero)
    tplOut = gridCols.map((c) => (c === idc ? 'minmax(0,1fr)' : `${minOf(c)}px`))
    if (actTop || actBelow) tplOut.push(`${actTop ? actionsW : LR_MENU}px`)
    identW = w - LR_PADX - beside()
    if (under.share) {
      under.width = rows.length ? Math.min(HERO_SIDE, widest(hero!, CELL, 6)) : HERO_SIDE
      identW -= under.width + LR_GAP
    }
    if (under.on) {
      under.reach = beside()
      identW += under.reach
    }
  }
  return {
    liveCols,
    gridCols,
    stack,
    folded,
    tight,
    actCol,
    actTop,
    actBelow,
    hero,
    under,
    statusF,
    badgeF: folded.filter((c) => c.fold === 'badge' && !c.status),
    metaF: folded.filter((c) => c.fold !== 'badge' && !c.status), // 'more' ones go straight to the strip (metaLine)
    grow: stack ? {} : grow,
    tpl: tplOut.join(' '),
    cap: Math.max(80, (identW - 52) * 2 - 76),
  }
}

export interface MetaLine<T = unknown> {
  /** Texts on the meta line: the base meta, then folded meta columns while they fit on two lines. */
  parts: string[]
  /** The column of each part (null for the base meta): a `foldSlot` column draws its slot there. */
  cols: (ListColumn<T> | null)[]
  /** Folded meta columns behind the "+N more" chip. */
  rest: ListColumn<T>[]
}

/** A column's text where it folds (title line, meta line): `foldText`, else `text`. */
export function foldedText<T>(c: ListColumn<T>, row: T): string {
  return str(c.foldText ? c.foldText(row) : c.text(row))
}

/**
 * Greedy meta fill: folded meta columns join the line in priority order while two lines (`cap` px) hold them. The
 * first one joins an empty line whole, and a `wrap` column joins whole wherever it falls in priority; the line wraps.
 */
export function metaLine<T>(row: T, layout: Pick<FoldLayout<T>, 'metaF' | 'cap'> & Partial<Pick<FoldLayout<T>, 'hero' | 'under'>>, base: string, measure: (text: string) => number): MetaLine<T> {
  const parts: string[] = base ? [base] : []
  const cols: (ListColumn<T> | null)[] = base ? [null] : []
  const rest: ListColumn<T>[] = []
  const more: ListColumn<T>[] = []
  // beside the meta line a hero narrower than the widest leaves its own row the room: one very large number costs no other row
  const { hero, under } = layout
  const cap = layout.cap + (under?.share && hero ? 2 * Math.max(0, under.width - measure(str(hero.text(row))) * CELL - 6) : 0)
  let line = base
  for (const c of layout.metaF) {
    const v = foldedText(c, row)
    if (v === '') continue
    const t = c.metaLabel && !c.foldText ? `${c.short ?? c.label} ${v}` : v
    if (c.fold === 'more') {
      more.push(c) // never bare on the meta line: in "+N more", beside its label
      continue
    }
    const next = line ? `${line} · ${t}` : t
    if (c.wrap || (!rest.length && (!line || measure(next) <= cap))) {
      parts.push(t)
      cols.push(c)
      line = next
    } else rest.push(c)
  }
  return { parts, cols, rest: [...rest, ...more] }
}

let ctx: CanvasRenderingContext2D | null | undefined
/** Width of a meta-line text at 12px Geist (canvas); a character estimate where there is no canvas (tests). */
export function measureMeta(text: string): number {
  if (ctx === undefined) {
    ctx = null
    try {
      if (typeof document !== 'undefined' && !/jsdom/i.test(navigator.userAgent)) {
        ctx = document.createElement('canvas').getContext('2d')
        if (ctx) ctx.font = '12px Geist, ui-sans-serif, system-ui, sans-serif'
      }
    } catch {
      ctx = null
    }
  }
  return ctx ? ctx.measureText(text).width : text.length * 6.3
}
