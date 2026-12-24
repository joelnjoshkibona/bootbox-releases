import { computed, reactive, watchEffect } from 'vue'

/** What the shell has open on top of the page (prototype S.drawer, S.search): one place, so Back can close it. */
export const chrome = reactive({ drawer: false, search: false, searchQ: '' })

export function closeLayers(): boolean {
  if (chrome.search) return (chrome.search = false), true
  if (chrome.drawer) return (chrome.drawer = false), true
  return false
}

/**
 * The strips at the very top of the shell (no connection, a crash, an update). Only the first one visible reaches under the
 * status bar, so it pads by `--sa-top`; the ones below it pad by 8px; and while any strip shows, the header below them no
 * longer adds the status bar's room (`--hdr-top` is 0), or a blank band would sit between the strip and the header.
 * A strip calls `useTopStrip(order, visible)` and pads with the result.
 */
const strips = reactive<Record<number, boolean>>({})

export function useTopStrip(order: number, visible: () => boolean) {
  watchEffect(() => {
    strips[order] = visible()
  })
  const first = computed(() => Math.min(...Object.entries(strips).filter(([, v]) => v).map(([k]) => Number(k)), Infinity))
  return computed(() => (first.value === order ? 'calc(8px + var(--sa-top))' : '8px'))
}

/** The room the header keeps for the status bar: all of it, unless a strip above already reaches under it. */
export const headerTop = computed(() => (Object.values(strips).some(Boolean) ? '0px' : 'var(--sa-top)'))
