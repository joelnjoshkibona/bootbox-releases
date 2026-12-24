<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onAsked } from '@/app/lib/held'
import { useEscape } from '@/app/lib/useEscape'
import { useLayerFocus } from '@/app/lib/useLayerFocus'

/**
 * A bottom sheet (phone kit Sheet; it rides above the on-screen keyboard through `--kbd`, app/device/keyboard.ts): a handle, a title, Close, a scrolling body and an optional footer above the gesture
 * bar. Drawn in the shell's layer (over the tab bar). It answers Escape, which is what the phone's Back sends to the
 * open layer (lib/phoneBack.ts). It takes the focus while it is open, so a screen reader reads it and not the page behind.
 */
const props = defineProps<{ open: boolean; title: string; sub?: string; tall?: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
useEscape(() => props.open, () => emit('close'))
// a form in it whose save was sent for approval is done
let done: (() => void) | undefined
watch(
  () => props.open,
  (open) => {
    done?.()
    done = open ? onAsked('sheet', () => emit('close')) : undefined
  },
  { immediate: true },
)
onBeforeUnmount(() => done?.())
const sheet = ref<HTMLElement | null>(null)
const { keepTab } = useLayerFocus(() => props.open, sheet)
</script>

<template>
  <Teleport to="#phone-layers">
    <div v-if="open" class="pointer-events-auto absolute inset-0 z-[70]">
      <transition name="fade" appear><div class="absolute inset-0 bg-black/45" @click="$emit('close')"></div></transition>
      <transition name="sheet" appear>
        <section ref="sheet" role="dialog" aria-modal="true" data-state="open" :aria-label="title" tabindex="-1" :class="['absolute inset-x-0 flex flex-col rounded-t-xl bg-background shadow-2xl outline-none', tall ? 'top-10' : 'max-h-[min(86%,calc(100%-var(--kbd,0px)-12px))]']" style="bottom: var(--kbd, 0px)" @keydown.tab="keepTab">
          <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-muted-foreground/30"></div>
          <div class="flex shrink-0 items-center gap-2 px-5 pb-2 pt-3">
            <div class="min-w-0 flex-1"><h2 class="truncate text-base font-semibold">{{ title }}</h2><p v-if="sub" class="truncate text-xs text-muted-foreground">{{ sub }}</p></div>
            <button type="button" class="press grid h-8 w-8 place-items-center rounded-full bg-muted" :aria-label="t('phone.common.close')" @click="$emit('close')"><Icon name="X" :size="18" /></button>
          </div>
          <div class="scroll min-h-0 flex-1 overflow-y-auto"><slot /></div>
          <div v-if="$slots.footer" class="shrink-0 border-t px-4 pt-3" :style="{ paddingBottom: 'calc(12px + var(--sa-bottom))' }"><slot name="footer" /></div>
          <div v-else :style="{ height: 'var(--sa-bottom)' }" class="shrink-0"></div>
        </section>
      </transition>
    </div>
  </Teleport>
</template>
