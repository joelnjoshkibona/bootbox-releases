<script setup lang="ts">
import { answer, confirmState } from '@/app/lib/confirm'
import Btn from './Btn.vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEscape } from '@/app/lib/useEscape'
import { useLayerFocus } from '@/app/lib/useLayerFocus'

/** The one dialog (phone kit Confirm), driven by ask() in lib/confirm.ts. */
const { t } = useI18n()
useEscape(() => confirmState.open, () => answer(false))

/* It takes the focus, so a screen reader reads it, keeps Tab inside, and gives it back when it closes. */
const dialog = ref<HTMLElement | null>(null)
const { keepTab } = useLayerFocus(() => confirmState.open, dialog)
</script>

<template>
  <Teleport to="#phone-layers">
    <div v-if="confirmState.open && confirmState.options" class="pointer-events-auto absolute inset-0 z-[80] grid place-items-center bg-black/50 px-6" @click.self="answer(false)">
      <transition name="pop" appear>
        <div ref="dialog" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text" data-state="open" tabindex="-1" class="w-full rounded-xl bg-background p-5 shadow-2xl outline-none" @keydown.tab="keepTab">
          <h2 id="confirm-title" class="text-base font-semibold">{{ confirmState.options.title }}</h2>
          <p id="confirm-text" class="mt-1.5 text-sm text-muted-foreground">{{ confirmState.options.text }}</p>
          <div class="mt-5 grid gap-2" :class="confirmState.options.cancel === false ? 'grid-cols-1' : 'grid-cols-2'">
            <Btn v-if="confirmState.options.cancel !== false" v="outline" @click="answer(false)">{{ confirmState.options.cancel || t('phone.common.keepIt') }}</Btn>
            <Btn :v="confirmState.options.tone === 'destructive' ? 'destructive' : 'primary'" @click="answer(true)">{{ confirmState.options.action }}</Btn>
          </div>
        </div>
      </transition>
    </div>
  </Teleport>
</template>
