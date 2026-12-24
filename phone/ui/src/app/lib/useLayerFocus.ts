import { nextTick, onBeforeUnmount, watch, type Ref, type WatchSource } from 'vue'

const STOPS = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

/**
 * The focus of a layer (a sheet, the menu, the search, the dialog). A screen reader's cursor follows the focus: left on
 * the page, it read on behind the layer and never said that one had opened.
 *
 * Opening moves the focus to the layer itself, so its name is read and the on-screen keyboard stays down, unless a
 * field inside already took it. Closing gives it back to what had it, unless another layer has taken it since.
 * `keepTab`, on the layer's keydown.tab, keeps a keyboard's Tab inside. The layer's element needs tabindex="-1".
 */
export function useLayerFocus(isOpen: WatchSource<boolean>, layer: Ref<HTMLElement | null>) {
  let before: HTMLElement | null = null
  let opened = false

  async function giveBack() {
    if (!opened) return
    opened = false
    const to = before
    before = null
    await nextTick()
    const now = document.activeElement
    if (to?.isConnected && (!now || now === document.body)) to.focus({ preventScroll: true })
  }

  watch(
    isOpen,
    async (open) => {
      if (!open) return giveBack()
      opened = true
      before = document.activeElement as HTMLElement | null
      await nextTick()
      if (opened && layer.value && !layer.value.contains(document.activeElement)) layer.value.focus({ preventScroll: true })
    },
    { immediate: true },
  )
  onBeforeUnmount(giveBack)

  /** Tab goes from the last control to the first, and back; between them the browser moves it. */
  function keepTab(e: KeyboardEvent) {
    const stops = [...(layer.value?.querySelectorAll<HTMLElement>(STOPS) ?? [])].filter((x) => x.checkVisibility?.() ?? true)
    const at = stops.indexOf(document.activeElement as HTMLElement)
    const edge = e.shiftKey ? at <= 0 : at === stops.length - 1
    if (!edge) return
    e.preventDefault()
    stops[e.shiftKey ? stops.length - 1 : 0]?.focus()
  }

  return { keepTab }
}
