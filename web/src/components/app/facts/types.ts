import type { StatusPill } from '@/components/app/module-page/types'

/** A record another field points at, shown as its link. */
export interface FactLink {
  module: string
  value: { id: number | string; uuid?: string | null; label: string }
}

/** How many quarters of the card's grid a field takes (25, 50, 75, 100%). */
export type Span = 1 | 2 | 3 | 4

/**
 * One field of an Overview card: its label and value (side by side, or the label on top on a narrow card) — text, a related record's link, a status
 * pill, a file, or the record's picture. An empty optional field is left out; a required one shows "–".
 */
export interface Fact {
  /** The kind's icon: no longer drawn beside the label (a faint label, no icon), kept for the callers. */
  icon: string
  label: string
  value?: string | number | null
  required?: boolean
  link?: FactLink | null
  pill?: StatusPill | null
  /** A file in the media library (its uuid), shown as a thumbnail that previews. */
  media?: string | null
  /** The record's picture (its first image column): a tile, or a dashed "No picture yet"; always shown. */
  picture?: boolean
  /** Monospaced (a code or reference). */
  mono?: boolean
  /** Tabular figures (an amount). */
  num?: boolean
  /** Long text: wraps, keeps its line breaks. */
  long?: boolean
  /** Quarters of the grid it takes; by default long text 4, a link 2, anything else 1. */
  span?: Span
}

/** One Overview card: a section of related fields (Details, Amounts, Links, Dates, Notes, Timeline, or the module's own). */
export interface FactSection {
  key: string
  title: string
  facts: Fact[]
}

export const isEmptyFact = (f: Fact): boolean => !f.picture && !f.link && !f.pill && !f.media && (f.value == null || f.value === '')
/** The facts to show: an empty optional one is left out, so the card shows only what is known. */
export const shownFacts = (facts: Fact[]): Fact[] => facts.filter((f) => f.required || !isEmptyFact(f))
/** The sections to show: one with nothing to show is left out. */
export const shownSections = (sections: FactSection[]): FactSection[] =>
  sections.map((s) => ({ ...s, facts: shownFacts(s.facts) })).filter((s) => s.facts.length > 0)

/** A field's quarters (the spec's 25–100%): its own span, else long text 4, a link 2, anything else 1. */
export const spanOf = (f: Fact): Span => f.span ?? (f.long ? 4 : f.link ? 2 : 1)
/**
 * On the Overview a wide card holds two label-left rows side by side, so a field of 1–2
 * quarters takes half a row and one of 3–4 the full row; long text and the record's picture always take a full row, the
 * label on top. (Forms keep the quarter grid.)
 */
export const isFullRow = (f: Fact): boolean => !!f.long || !!f.picture || spanOf(f) >= 3

/**
 * A page of near-empty full-width cards reads as scattered. When the sections other than the
 * Timeline hold six fields or fewer between them (about two rows of quarters), they become one card (titled `merged`).
 */
export function compactSections(sections: FactSection[], merged: string): FactSection[] {
  const small = sections.filter((s) => s.key !== 'timeline')
  if (small.length < 2 || small.reduce((n, s) => n + s.facts.length, 0) > 6) return sections
  const first = sections.indexOf(small[0])
  const one: FactSection = { key: 'details', title: merged, facts: small.flatMap((s) => s.facts) }
  return [...sections.slice(0, first).filter((s) => !small.includes(s)), one, ...sections.slice(first).filter((s) => !small.includes(s))]
}
