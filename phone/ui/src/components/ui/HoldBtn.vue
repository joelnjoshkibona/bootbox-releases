<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { answer, ask as askFirst } from '@/app/lib/confirm'

/**
 * Press and hold: confirms a step that moves money or cannot be put back. The bar fills in 0.9 s, then `done` with a
 * short vibration. It is 48px high, since a finger stays on it. Anything else (a tap, letting go early, Enter or Space, a screen reader's activation) opens the
 * step's yes-or-no dialog (`ask`), so nobody has to hold; its action gives `done` too. Sliding off the button changes
 * nothing. When the words or `disabled` change meanwhile (an amount typed during the hold), the hold ends and the dialog
 * closes: what is confirmed is what the press began with. A step that can be put back takes Undo on its toast instead.
 *
 *   <HoldBtn :label="payLabel" :ask="{ title: payTitle, text: payText, action: payWord }" @done="pay" />
 */
const props = withDefaults(defineProps<{ label: string; ask: { title: string; text: string; action: string }; icon?: string; variant?: 'default' | 'destructive'; disabled?: boolean }>(), { icon: 'Fingerprint', variant: 'default', disabled: false })
const emit = defineEmits<{ done: [] }>()
const { t } = useI18n()
const HOLD_MS = 900
/** How long a press's own click may take to arrive. After a longer press a phone may send none. */
const CLICK_MS = 120

const holding = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let late: ReturnType<typeof setTimeout> | undefined
let skipClick = false
let asking = false

async function question() {
  clearTimeout(late)
  if (props.disabled) return
  asking = true
  const yes = await askFirst({ ...props.ask, tone: props.variant === 'destructive' ? 'destructive' : 'primary', cancel: t('phone.common.cancel') })
  asking = false
  if (yes) emit('done')
}
function start(e: PointerEvent) {
  if (props.disabled || e.button !== 0) return
  clearTimeout(late)
  skipClick = false
  holding.value = true
  timer = setTimeout(() => {
    stop()
    skipClick = true
    navigator.vibrate?.(20)
    emit('done')
  }, HOLD_MS)
}
/** Ends a hold that was still filling; false when there was none. */
function stop(): boolean {
  if (!timer) return false
  clearTimeout(timer)
  timer = undefined
  holding.value = false
  return true
}
/** Only this press's own click is skipped, never the next one. */
function skipOwnClick() {
  skipClick = true
  setTimeout(() => (skipClick = false), CLICK_MS)
}
function up(e: PointerEvent) {
  if (!stop()) {
    if (skipClick) skipOwnClick()
    return
  }
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect()
  const off = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom
  if (off) skipOwnClick()
  else late = setTimeout(question, CLICK_MS)
}
function cancel() {
  if (stop() || skipClick) skipOwnClick()
}
function click() {
  if (skipClick) skipClick = false
  else void question()
}
watch(
  () => JSON.stringify([props.label, props.ask, props.disabled]),
  () => {
    if (stop()) skipClick = true
    clearTimeout(late)
    if (asking) answer(false)
  },
)
onBeforeUnmount(() => {
  clearTimeout(timer)
  clearTimeout(late)
})
</script>

<template>
  <button
    type="button"
    :disabled="disabled"
    aria-haspopup="dialog"
    :class="['relative inline-flex h-12 w-full select-none items-center justify-center gap-2 overflow-hidden rounded-md px-4 text-sm font-medium shadow-sm disabled:pointer-events-none disabled:opacity-50', variant === 'destructive' ? 'bg-destructive text-destructive-foreground' : 'bg-primary text-primary-foreground']"
    style="touch-action: none; -webkit-touch-callout: none"
    data-testid="hold-btn"
    @pointerdown.prevent="start"
    @pointerup="up"
    @pointerleave="cancel"
    @pointercancel="cancel"
    @click="click"
    @contextmenu.prevent
  >
    <span class="hold-fill absolute inset-y-0 left-0 bg-black/25" :class="{ on: holding }" aria-hidden="true" />
    <Icon :name="icon" :size="16" class="relative" />
    <span class="relative">{{ label }}</span>
  </button>
</template>

<style scoped>
.hold-fill { width: 0; transition: width 150ms; }
.hold-fill.on { width: 100%; transition: width 900ms linear; }
</style>
