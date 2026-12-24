import type { ListColumn } from '@/components/app/list-card/types'

/*
 * Priority columns, the layout maths of ListRows (prototype parts_listcard.js ListRows, reference
 * docs/platform/p40-priority-columns.html). Pure functions so they are tested without a browser.
 */
export const LR_GAP = 16
export const LR_PADX = 32
export const LR_CHEV = 16
/** The "⋯" that holds a tight row's actions when they cannot sit level with the title (a 32px tap target). */
export const LR_MENU = 32
/** Width the hero (and a folded status) keeps when the card is tight. */
const TIGHT_SIDE = 110
/** On a tight row the actions sit level with the title only while the identity keeps this much (icon tile + a readable name). */
const ACT_TOP_MIN_ID = 140
/** below this much beside the hero / status, the identity stacks them under the title. */
export const STACK_MIN_ID = 170

const minOf = (c: ListColumn) => c.min || (c.identity ? 200 : 100)
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v))

export interface FoldLayout<T = unknown> {
  /** Columns that keep their own grid cell, in declaration order. */
  liveCols: ListColumn<T>[]
  /** the columns that get a grid cell (liveCols, less the hero when the rows stack). */
  gridCols: ListColumn<T>[]
  /** every row puts its status and hero on a line under the title; no right-hand column. */
  stack: boolean
  /** Folded columns, lowest priority number first. */
  folded: ListColumn<T>[]
  /** The identity's own minimum and the hero cannot both be met: the title may wrap, actions take the chevron's place. */
  tight: boolean
  /** Row actions keep their own grid column (not tight). */
  actCol: boolean
  /** tight rows put their actions where the chevron was, level with the title, while the identity keeps 140px. */
  actTop: boolean
  /** Otherwise (2026-11-25, was a line of their own under the meta line): behind a "⋯" in the chevron's place. */
  actBelow: boolean
  hero?: ListColumn<T>
  /** A folded status column: a badge above the hero, or in its own right column. */
  statusF?: ListColumn<T>
  /** Folded badge columns: on the title line. */
  badgeF: ListColumn<T>[]
  /** Folded meta columns: on the meta line, then the "+N more" strip. */
  metaF: ListColumn<T>[]
  /** grid-template-columns for the header and every row. */
  tpl: string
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
  /** Text width at 12px (the meta measure); titles and heroes are 14px. */
  measure?: (text: string) => number
}

/** Folds columns for a card `w` px wide: the highest priority number goes first until everything fits. */
export function foldColumns<T>(w: number, cols: ListColumn<T>[], o: FoldOptions<T> = {}): FoldLayout<T> {
  const live = new Set(cols.map((c) => c.key))
  const idc = cols.find((c) => c.identity) ?? cols[0]
  const floor = Math.round(w * 0.4)
  const actW = o.actions ? (o.actionsWidth ?? 40) + LR_GAP : 0
  // a status that has folded with no hero beside it takes a right-hand column of its own: it counts too, or the row
  // grows wider than the card and its last action spills over the edge (2026-11-25 review)
  const statusCol = cols.find((c) => c.status)
  const heroCol = cols.find((c) => c.hero)
  const statusRight = () => (statusCol && !live.has(statusCol.key) && !(heroCol && live.has(heroCol.key)) ? minOf(statusCol) + LR_GAP : 0)
  const need = () => LR_PADX + LR_CHEV + LR_GAP + actW + statusRight() + cols.filter((c) => live.has(c.key)).reduce((s, c) => s + (c.identity ? Math.max(minOf(c), floor) : minOf(c)), 0) + (live.size - 1) * LR_GAP
  while (need() > w) {
    const cand = cols.filter((c) => live.has(c.key) && !c.identity && !c.hero && c !== idc).sort((a, b) => b.priority - a.priority)[0]
    if (!cand) break
    live.delete(cand.key)
  }
  const liveCols = cols.filter((c) => live.has(c.key))
  const folded = cols.filter((c) => !live.has(c.key)).sort((a, b) => a.priority - b.priority)
  const others = liveCols.filter((c) => c !== idc).reduce((s, c) => s + minOf(c), 0) + (liveCols.length - 1) * LR_GAP + LR_PADX + LR_CHEV + LR_GAP + actW + statusRight()
  const tight = w - others < minOf(idc)
  const actCol = !!o.actions && !tight
  const hero = liveCols.find((c) => c.hero)
  const statusF = folded.find((c) => c.status)
  const idTop = w - LR_PADX - (o.actionsWidth ?? 40) - LR_GAP * 2 - (hero || statusF ? TIGHT_SIDE : 0) // identity width if the actions sat level with the title
  const actTop = !!o.actions && tight && idTop >= ACT_TOP_MIN_ID
  const actBelow = !!o.actions && tight && !actTop
  // Every column has a fixed width: each row is its own grid, so a max-content column would size to each row's own
  // text and the cells would drift from the header and from each other (2026-11-25 review). A folded status and a
  // tight hero take the widest text on the page, measured once.
  const widest = (c: ListColumn<T>, scale: number, extra: number) =>
    o.rows?.length && o.measure ? Math.ceil(Math.max(0, ...o.rows.slice(0, 60).map((r) => o.measure!(str(c.text(r))) * scale)) + extra) : TIGHT_SIDE
  const tpl = liveCols.map((c) => (c === idc ? (tight ? 'minmax(0,1fr)' : `minmax(${Math.max(minOf(c), floor)}px,1fr)`) : c.hero && tight ? `${Math.min(TIGHT_SIDE, widest(c, (14 / 12) * 1.06, 2))}px` : `${minOf(c)}px`))
  if (statusF && !hero) tpl.push(`${Math.max(48, widest(statusF, 1, 30))}px`)
  if (actCol) tpl.push(`${o.actionsWidth ?? 40}px`) // fixed: rows with and without actions line up (each row is its own grid)
  tpl.push(actTop ? `${o.actionsWidth ?? 40}px` : actBelow ? `${LR_MENU}px` : `${LR_CHEV}px`)
  const heroW = hero ? (tight ? TIGHT_SIDE : minOf(hero)) : 0
  let identW = tight ? w - LR_PADX - (actTop ? (o.actionsWidth ?? 40) : LR_CHEV) - LR_GAP * 2 - (hero || statusF ? TIGHT_SIDE : 0) : w - (others - (hero ? minOf(hero) - heroW : 0))
  // on a tight card the hero (and a folded status) leave the right for a line under the title when the name would not fit
  let stack = tight && !!(hero || statusF) && identW < STACK_MIN_ID
  if (tight && !stack && (hero || statusF) && o.rows?.length && o.measure) {
    const m = o.measure
    const k = (14 / 12) * 1.06
    let nameW = 0
    let rightW = 0
    for (const r of o.rows.slice(0, 60)) {
      nameW = Math.max(nameW, m(str(idc.text(r))) * k)
      rightW = Math.max(rightW, statusF ? m(str(statusF.text(r))) + 30 : 0, hero ? m(str(hero.text(r))) * k : 0)
    }
    const room = w - LR_PADX - (actTop ? (o.actionsWidth ?? 40) : LR_CHEV) - LR_GAP * 2 - rightW - (o.icon ? 52 : 0)
    stack = room < nameW
  }
  let gridCols = liveCols
  let tplOut = tpl
  if (stack) {
    gridCols = liveCols.filter((c) => !c.hero)
    tplOut = gridCols.map((c) => (c === idc ? 'minmax(0,1fr)' : `${minOf(c)}px`))
    if (actCol) tplOut.push(`${o.actionsWidth ?? 40}px`)
    tplOut.push(actTop ? `${o.actionsWidth ?? 40}px` : actBelow ? `${LR_MENU}px` : `${LR_CHEV}px`)
    identW = w - LR_PADX - (actTop ? (o.actionsWidth ?? 40) : actBelow ? LR_MENU : LR_CHEV) - LR_GAP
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
    statusF,
    badgeF: folded.filter((c) => c.fold === 'badge' && !c.status),
    metaF: folded.filter((c) => c.fold !== 'badge' && !c.status), // 'more' ones go straight to the strip (metaLine)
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
 * first one joins an empty line whole, and a `wrap` column always joins whole; the line wraps.
 */
export function metaLine<T>(row: T, layout: Pick<FoldLayout<T>, 'metaF' | 'cap'>, base: string, measure: (text: string) => number): MetaLine<T> {
  const parts: string[] = base ? [base] : []
  const cols: (ListColumn<T> | null)[] = base ? [null] : []
  const rest: ListColumn<T>[] = []
  const more: ListColumn<T>[] = []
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
    if (c.wrap || (!rest.length && (!line || measure(next) <= layout.cap))) {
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
