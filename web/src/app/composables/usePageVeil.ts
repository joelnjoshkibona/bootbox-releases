import { reactive } from 'vue'

/**
 * Moving between two pages of the app: the page being left stays in view, under a half transparent veil when the next one
 * is not there at once, and the next one rises in. Nothing is held up by it: the page loads from the click.
 */
export const VEIL_AFTER_MS = 120

export const pageVeil = reactive<{ on: boolean; /** i18n key of the page being opened. */ label: string; /** Counts the pages that arrived. */ arrived: number }>({ on: false, label: '', arrived: 0 })

let timer: ReturnType<typeof setTimeout> | undefined

export function leavePage(label = ''): void {
  clearTimeout(timer)
  pageVeil.label = label
  if (!pageVeil.on) timer = setTimeout(() => (pageVeil.on = true), VEIL_AFTER_MS)
}

/** `moved` false: the page did not change after all. */
export function arriveAtPage(moved = true): void {
  clearTimeout(timer)
  pageVeil.on = false
  if (moved) pageVeil.arrived++
}
