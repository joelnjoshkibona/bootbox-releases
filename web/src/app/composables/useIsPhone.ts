import { onBeforeUnmount, ref } from 'vue'

/**
 * True below 640px, where every list is a card list. Follows the viewport, so rotating a tablet or resizing a
 * window switches layout without a reload. Not available (always false) where matchMedia does not exist.
 */
export function useIsPhone() {
  const mq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(max-width: 639px)') : null
  const isPhone = ref(!!mq?.matches)
  const onChange = (e: MediaQueryListEvent) => (isPhone.value = e.matches)
  mq?.addEventListener?.('change', onChange)
  onBeforeUnmount(() => mq?.removeEventListener?.('change', onChange))
  return isPhone
}
