<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { chrome } from '@/app/lib/chrome'
import { useEscape } from '@/app/lib/useEscape'
import { useLayerFocus } from '@/app/lib/useLayerFocus'

/** Full-screen search (the magnifier on every list). The results come with the screens that have something to search. */
const { t } = useI18n()
useEscape(() => chrome.search, () => (chrome.search = false))
const view = ref<HTMLElement | null>(null)
const { keepTab } = useLayerFocus(() => chrome.search, view)
</script>

<template>
  <Teleport to="#phone-layers">
    <div v-if="chrome.search" ref="view" tabindex="-1" class="pointer-events-auto absolute inset-0 z-[65] flex flex-col bg-background outline-none" role="search" :aria-label="t('phone.search.label')" @keydown.tab="keepTab">
      <div class="flex shrink-0 items-center gap-2 border-b px-2" :style="{ paddingTop: 'var(--sa-top)', height: 'calc(56px + var(--sa-top))' }">
        <button type="button" class="press grid h-9 w-9 place-items-center rounded-full" :aria-label="t('phone.search.close')" @click="chrome.search = false"><Icon name="ChevronLeft" :size="24" /></button>
        <input v-model="chrome.searchQ" type="search" :placeholder="t('phone.search.placeholder')" :aria-label="t('phone.search.label')" class="h-9 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground" />
      </div>
      <div class="scroll min-h-0 flex-1 overflow-y-auto px-4 py-3"><slot /></div>
    </div>
  </Teleport>
</template>
