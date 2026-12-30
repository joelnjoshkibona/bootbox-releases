import { onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue'

/** The least a list is given: with less than this left on the screen, the page scrolls as well (px). */
const LEAST = 280
/** More than this under a list is content of its own, so the list is not the end of the page (px). */
const FOOT = 140

/**
 * How high a list may be to end at the foot of the screen, so that the rows scroll and the page does not (one scrollbar,
 * not two). Read from the page itself: what is above and under the list differs per page and changes with its filters.
 * Null where the list is not the end of a page (a dialog, a list above other cards): the stylesheet's height then holds.
 */
export function useFillScreen(root: Ref<HTMLElement | null>, on: () => boolean) {
  const height = ref<number | null>(null)
  function measure() {
    const el = root.value
    const page = el?.closest<HTMLElement>('[data-page-body]')
    const main = page?.closest<HTMLElement>('main')
    if (!el || !page || !main || !on()) return void (height.value = null)
    const [list, body] = [el.getBoundingClientRect(), page.getBoundingClientRect()]
    const pad = getComputedStyle(main)
    // from the page's own top, so a page that is still moving in is measured where it will stand
    const above = main.getBoundingClientRect().top + window.scrollY + parseFloat(pad.paddingTop) + (list.top - body.top)
    const under = body.bottom - list.bottom
    height.value = under > FOOT ? null : Math.max(LEAST, Math.floor(window.innerHeight - above - under - parseFloat(pad.paddingBottom)))
  }
  let ro: ResizeObserver | null = null
  onMounted(() => {
    measure()
    window.addEventListener('resize', measure)
    const page = root.value?.closest('[data-page-body]')
    if (typeof ResizeObserver === 'undefined' || !page) return
    ro = new ResizeObserver(measure)
    ro.observe(page)
  })
  onBeforeUnmount(() => {
    ro?.disconnect()
    window.removeEventListener('resize', measure)
  })
  watch(on, measure, { flush: 'post' })
  return height
}
