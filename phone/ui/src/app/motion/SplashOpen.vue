<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { MARK_SVG } from '@brand/mark'
import { APP_NAME } from '@/app/lib/thisPhone'
import { IS_APP } from '@/app/lib/native'
import { nativeSplashCovers, nativeSplashGone } from './nativeSplash'
import { splashParts } from './splashParts'

/**
 * The first web frame is the native splash (the closed curtain with the mark). As soon as the app
 * is ready the curtain opens in at most 520ms; it never holds a ready app. The app grows out of a circle from where
 * the product chose (--splash-open-at, from brand/start.json; brand/brand.css). Under reduced motion it fades
 * in 120ms. In the app it opens once the native splash is gone (nativeSplash.ts), so it is seen.
 *
 * While it waits it is the native splash's loop, never a still picture (the owner, 2026-11-23): the mark's frame dim with a
 * light running round it, its button faint; when the app is ready the button is pressed (full ink, a spring) and the app
 * grows in. Under the native splash it starts as that splash ends (pressed), and opens the moment it is gone.
 */
const props = defineProps<{ ready: boolean }>()
// the mark's parts from brand/mark.svg: the frame and the button (a one-shape mark is its own button)
const markParts = splashParts(MARK_SVG)
const pressed = ref(nativeSplashCovers(IS_APP))
const emit = defineEmits<{ opened: [] }>()
const { t } = useI18n()
const state = ref<'closed' | 'opening' | 'gone'>('closed')
// open when the circle reaches the corner farthest from its center (--splash-open-at: "x% y%")
const openTo = ref('150vmax')
function farthestCorner(): string {
  const at = getComputedStyle(document.documentElement).getPropertyValue('--splash-open-at').trim().split(/\s+/).map(parseFloat)
  const [w, h] = [window.innerWidth, window.innerHeight]
  const [x, y] = at.length === 2 && at.every(Number.isFinite) ? [(at[0] / 100) * w, (at[1] / 100) * h] : [0, h / 2]
  return `${Math.ceil(Math.max(Math.hypot(x, y), Math.hypot(w - x, y), Math.hypot(x, h - y), Math.hypot(w - x, h - y))) + 2}px`
}
const native = nativeSplashGone(IS_APP, document)

watch(
  () => props.ready,
  async (ready) => {
    if (!ready || state.value !== 'closed') return
    native.start()
    await native.gone
    if (state.value !== 'closed') return
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    if (!pressed.value) {
      pressed.value = true // the button pressed, then the app
      if (!reduced) await new Promise((r) => setTimeout(r, 260))
    }
    openTo.value = farthestCorner()
    state.value = 'opening'
    setTimeout(() => {
      state.value = 'gone'
      emit('opened')
    }, reduced ? 120 : 520)
  },
  { immediate: true },
)
</script>

<template>
  <div v-if="state !== 'gone'" :class="['splash-open', state === 'opening' && 'is-opening']" :style="{ '--open-to': openTo }" role="status" :aria-label="t('phone.motion.opening', { app: APP_NAME })">
    <!-- eslint-disable-next-line vue/no-v-html -- the mark is brand/mark.svg, written into the source at build time -->
    <span :class="['splash-tile', pressed ? 'is-pressed' : 'is-waiting']" data-testid="splash-tile"><span class="splash-mark" aria-hidden="true" v-html="markParts" /></span>
  </div>
</template>
