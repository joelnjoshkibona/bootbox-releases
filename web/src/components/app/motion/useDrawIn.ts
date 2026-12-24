import { curtain } from '@/app/composables/useCurtain'
import { getCurrentInstance, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue'
import { reducedMotion } from '@/components/app/motion/motion'

/**
 * Data draws in: a ref that turns true the first time the element (default: the component's root) is in view.
 * Never behind the page curtain: it waits until the curtain starts to open. Two frames after that, so the empty state
 * paints first and the bars and numbers have somewhere to move from. Under reduced motion it is true at once.
 * Re-renders never set it back: data draws in once per mount, and again only when its value changes.
 */
export function useDrawIn(target?: Ref<Element | null | undefined>): Ref<boolean> {
  const seen = ref(reducedMotion())
  const inst = getCurrentInstance()
  let io: IntersectionObserver | null = null
  let stop: (() => void) | null = null
  const shown = () => curtain.state === 'idle' || curtain.state === 'opening'
  const go = () => {
    if (!shown()) {
      stop = watch(
        () => curtain.state,
        () => {
          if (!shown()) return
          stop?.()
          stop = null
          go()
        },
      )
      return
    }
    requestAnimationFrame(() => requestAnimationFrame(() => (seen.value = true)))
  }
  onMounted(() => {
    if (seen.value) return
    const el = target?.value ?? (inst?.proxy?.$el as Element | undefined)
    if (!el || el.nodeType !== 1 || typeof IntersectionObserver === 'undefined') return go()
    io = new IntersectionObserver(
      (es) => {
        if (!es.some((e) => e.isIntersecting)) return
        io?.disconnect()
        io = null
        go()
      },
      { threshold: 0.1 },
    )
    io.observe(el)
  })
  onBeforeUnmount(() => {
    io?.disconnect()
    stop?.()
  })
  return seen
}
