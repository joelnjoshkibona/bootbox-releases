<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import { useEscape } from '@/app/lib/useEscape'
import { closeDone, doneState, type DoneAction } from './done'

/**
 * after a write that matters, a full screen in place of the toast: a ring and a tick draw (420ms), then what was
 * done, the record's number, what happens next, the facts and the next actions. Back, Close or an action closes it.
 */
const { t } = useI18n()
const d = computed(() => doneState.open)
useEscape(() => !!doneState.open, closeDone)
function act(a?: DoneAction) {
  closeDone()
  a?.[1]()
}
</script>

<template>
  <transition name="fade">
    <div v-if="d" class="absolute inset-0 z-[85] flex flex-col bg-background" role="status" :aria-label="t('phone.motion.done.label')" :style="{ paddingTop: 'var(--sa-top)', paddingBottom: 'var(--sa-bottom)' }">
      <div class="flex shrink-0 justify-end px-2 pt-2"><button type="button" class="press grid h-12 w-12 place-items-center rounded-full" :aria-label="t('phone.motion.done.close')" @click="closeDone"><Icon name="X" :size="22" /></button></div>
      <div class="scroll flex min-h-0 flex-1 flex-col items-center overflow-y-auto px-6 text-center">
        <svg class="done-check mt-6 text-success" width="96" height="96" viewBox="0 0 96 96" aria-hidden="true">
          <circle class="ring" cx="48" cy="48" r="44" fill="none" stroke="currentColor" stroke-width="5" />
          <path class="tick" d="M30 49 l12 12 l24 -26" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <h2 class="done-word mt-5 text-2xl font-bold tracking-tight">{{ d.title }}</h2>
        <p v-if="d.ref" class="done-word mt-1 font-mono text-sm font-semibold text-muted-foreground">{{ d.ref }}</p>
        <p v-if="d.text" class="done-word mt-3 max-w-[300px] text-sm text-muted-foreground">{{ d.text }}</p>
        <dl v-if="d.facts?.length" class="done-word mt-6 w-full overflow-hidden rounded-xl border bg-card text-left">
          <div v-for="f in d.facts" :key="f[0]" class="flex justify-between gap-3 border-t px-4 py-3 text-sm first:border-t-0"><dt class="text-muted-foreground">{{ f[0] }}</dt><dd class="font-semibold tabular-nums">{{ f[1] }}</dd></div>
        </dl>
      </div>
      <div class="grid shrink-0 gap-2 px-4 pb-4 pt-2">
        <Btn v-if="d.primary" full @click="act(d.primary)">{{ d.primary[0] }}</Btn>
        <Btn v-if="d.secondary" full v="outline" @click="act(d.secondary)">{{ d.secondary[0] }}</Btn>
        <Btn v-if="!d.primary && !d.secondary" full @click="closeDone">{{ t('phone.motion.done.close') }}</Btn>
      </div>
    </div>
  </transition>
</template>
