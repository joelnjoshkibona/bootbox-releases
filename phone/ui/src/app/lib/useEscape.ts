import { onBeforeUnmount, watch, type WatchSource } from 'vue'

/**
 * Closes a layer on Escape while it is open. The phone's Back sends Escape to the open layer (lib/phoneBack.ts),
 * and a keyboard's Escape (the tests, a desktop browser) does the same, whatever has the focus.
 *
 * Only the top layer closes: layers opened over one another (the file viewer over a form) close one at a
 * time, newest first. Every layer listening at once closed the form under the viewer with one Back, and what was typed.
 */
const open: (() => void)[] = []
const onKey = (e: KeyboardEvent) => {
  if (e.key === 'Escape' && open.length) open[open.length - 1]()
}

export function useEscape(isOpen: WatchSource<boolean>, close: () => void) {
  const layer = () => close()
  const drop = () => {
    const i = open.indexOf(layer)
    if (i >= 0) open.splice(i, 1)
    if (!open.length) document.removeEventListener('keydown', onKey)
  }
  watch(
    isOpen,
    (v) => {
      drop()
      if (!v) return
      if (!open.length) document.addEventListener('keydown', onKey)
      open.push(layer)
    },
    { immediate: true },
  )
  onBeforeUnmount(drop)
}
