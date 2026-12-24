import type { RouteLocationRaw } from 'vue-router'

/** One breadcrumb step; the last one is the current record and is not a link. */
export interface Crumb {
  label: string
  to?: RouteLocationRaw
  /** Shown but not clickable (e.g. an ancestor outside the user's location scope). */
  disabled?: boolean
}

/** Status pill: a word plus a dot, never color alone. `cls`/`dot` are token classes (bg-c1/15, bg-c1…). */
export interface StatusPill {
  label: string
  cls?: string
  dot?: string
}

export interface DetailsTab {
  key: string
  label: string
  count?: number | null
}

/** One row of GET /{module}/{uuid}/activity, normalized. */
export interface ActivityEntry {
  icon?: string
  who: string
  what: string
  detail?: string
  when: string
}
